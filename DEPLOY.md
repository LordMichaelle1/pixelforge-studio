# Deploying to Laravel Cloud

The app needs five things in production: the web app, Postgres, Redis, a Horizon worker and the scheduler.

## 1. Pixelforge

Create a separate API key for production in the Pixelforge dashboard. Never reuse the local key: each key has its own webhook URL, signing secret and usage report, and `GET /v1/usage` can only match this app's numbers if nothing else uses the key.

Limits are per account, not per key (60 requests a minute, 3 running generations, 500 a day), so local testing uses up production's allowance.

## 2. Create the app

1. New application from the GitHub repository, `main` branch, PHP 8.4 or newer.
2. Attach a Postgres database (Serverless Postgres works) and a Laravel Valkey cache (Redis compatible; Cloud lists it under caches, not as "KV Store"). Cloud injects the `DB_*` and `REDIS_*` variables.
3. Set these environment variables:

    | Variable                    | Value                                             |
    | --------------------------- | ------------------------------------------------- |
    | `APP_NAME`                  | `Pixelforge Studio`                               |
    | `APP_ENV` / `APP_DEBUG`     | `production` / `false`                            |
    | `APP_URL`                   | the app's https URL                               |
    | `QUEUE_CONNECTION`          | `redis`                                           |
    | `CACHE_STORE`               | `redis`                                           |
    | `TRUSTED_PROXIES`           | `*` (Cloud terminates TLS in front of the app)    |
    | `PIXELFORGE_API_KEY`        | the production key                                |
    | `PIXELFORGE_WEBHOOK_SECRET` | the production key's `whsec_` secret              |
    | `PIXELFORGE_MARKUP_BPS`     | `2500`                                            |
    | `ADMIN_EMAILS`              | comma-separated emails allowed to open `/horizon` |

4. Build commands:

    ```bash
    composer install --no-dev --optimize-autoloader
    npm ci
    npm run build
    ```

5. Deploy commands:

    ```bash
    php artisan migrate --force
    ```

    Leave out `php artisan optimize`. Cloud handles caching on deploy and flags that command as not following best practice.

    Every migration is additive. Never run `migrate:fresh` against production (the app also refuses destructive database commands when `APP_ENV=production`).

6. Background processes, all in the app cluster's settings:
    - a custom background process running `php artisan horizon` (it covers the `webhooks`, `provider` and `default` queues). Separate worker clusters need the Growth plan; on Starter the process runs alongside the web app.
    - the Scheduler toggle turned on (`generations:sync-stale` every minute, `webhooks:retry-unprocessed` every 5 minutes)

    Each deploy starts new instances, so the worker loads new code without `horizon:terminate`.

    If scale to zero is on, the app sleeps after a few idle minutes. Incoming requests and webhooks wake it, and so does the scheduler while its toggle is on, which keeps the app awake for most of the day. Check Current spend a day after deploying and decide whether that trade is worth it.

## 3. Connect the webhook

1. Run `php artisan pixelforge:doctor` from the Cloud console. It checks the key, the secret and connectivity (read only) and prints the webhook URL.
2. Set that URL (`https://<your-domain>/webhooks/pixelforge`) on the production key in the Pixelforge dashboard.
3. Press "Send test event". It should be answered with a 2xx and stored as `ignored`.

## 4. Check it end to end

1. `/up` returns 200.
2. Register an account and buy $5 of credits. On the Generate page, a 400-character prompt with two reference URLs at High, 1536x1024 should show "Up to $0.4674" (the docs worked example, plus 25%).
3. Submit one generation with each test keyword and check the result:

    | Prompt contains | Expected                                                                        |
    | --------------- | ------------------------------------------------------------------------------- |
    | `[succeed]`     | Ready, charged the actual cost, the rest of the reserve back                    |
    | `[fail]`        | Failed, "You were not charged", balance fully restored                          |
    | `[blocked]`     | Failed straight away with Pixelforge's reason, not charged                      |
    | `[overloaded]`  | Retried with backoff, then failed as overloaded after six attempts, not charged |
    | `[slow]`        | Stays Generating for 60 to 90 seconds, then Ready                               |
    | `[duplicate]`   | Ready and charged exactly once, even though every event arrives twice           |

4. Resend an old event from the Pixelforge dashboard. It should get a 2xx, and neither the generation nor the balance should change.
5. `php artisan ledger:verify` reports every balance matching its ledger.
6. Open `/admin/report` (see below) and check the comparison panel says every day matches Pixelforge, or run `php artisan pixelforge:reconcile-usage`.
7. Leave these generations in place for the reviewers to compare against Pixelforge's records.

## 5. Reviewer access

Run `php artisan admin:create reviewer@example.com` (any address you choose) from the Cloud console. It prints a random password once. Send that login with the application, never in the repository: the README and the app are both public.
