# Pixelforge Studio

An image generation app on top of the Pixelforge API. You write a prompt, see what it will cost before you submit, and pay the actual cost plus 25% once it finishes. Failed generations are free.

Laravel 13, Inertia v3 with Vue 3 and TypeScript, Postgres, Redis with Horizon.

Live app: <https://pixelforge-studio-production-bzkh6x.laravel.cloud/>. To try it, register any account and use Buy credits in the header. No payment is taken.

## What it does

- The Generate page shows a live price while you type: "Up to $0.4674" (what will be reserved), "As low as", a token breakdown, and your balance before and after. If you can't cover the maximum, Generate is disabled and the page says why.
- History lists every generation with its estimate and what it actually cost. It updates on its own while anything is still running and tells you when each one finishes.
- Every account has a balance, topped up with a fake Buy credits button ($5, $10, $25).
- The admin report, for operators, shows credit spend, provider cost and profit for each UTC day and user, with day and grand totals. Next to it, the same days from Pixelforge's `GET /v1/usage` are compared with my own records: count, every token type and the exact 9-place cost, flagged per day if anything differs.

Admin access goes to accounts flagged with `php artisan admin:create <email>` (it creates the account with a random password printed once, or promotes an existing one) or listed in `ADMIN_EMAILS`. Reviewer credentials are sent with the submission, not stored here.

## How the money works

This is the part I care most about getting right.

### Integer nanodollars

Pixelforge reports money to 9 decimal places, so every amount is stored as a whole number of nanodollars in a `bigint`. One token at $5.00 per million is 5,000 nanodollars. My totals equal Pixelforge's digit for digit, and there is no float anywhere: rates are parsed from their decimal strings, and money reaches the browser as strings that are formatted with `BigInt`.

### Markup once, on the total

`charge = ceil(provider_cost × 1.25)`, applied once per generation. One rounding point means every report is a sum of stored integers and always reconciles. With today's rates the `ceil` never actually rounds, because every per-token rate is a multiple of 4 nanodollars.

### Reserve the worst case, charge the real cost

The estimate's maximum is exact for images and output tokens, and widened for the parts that vary (prompt tokens are within 15% of characters ÷ 4; reasoning has a range per quality). On submit I reserve that maximum. When the generation succeeds, the reserve comes back and the actual charge is taken, in one transaction. When it fails, the whole reserve comes back. The real charge can never exceed what was reserved.

### An append-only ledger

Every movement (purchase, hold, release, charge) is a row in `ledger_entries`, and `users.balance_nano` moves by the same amount in the same transaction. `php artisan ledger:verify` checks that each balance equals the sum of its rows. A database trigger rejects updates and deletes on the ledger.

The same credit can't be spent twice. The affordability check is a single statement, `UPDATE users SET balance = balance - hold WHERE id = ? AND balance >= hold`. If two submissions race, Postgres makes the second wait and re-checks the condition against the new balance. A test runs six real parallel submissions against a balance that covers two, and exactly two get through.

### Billed at the generation's own rates

Pixelforge fixes rates when it accepts a generation. I store those rates on the generation and settle with them, never with the cached price list.

## How it stays correct when things go wrong

### One function changes a generation

The create response, webhooks and polling all call `ApplyProviderSnapshot`. It locks the row, only moves the status forward (queued, processing, finished), never touches a finished generation, and settles money in the same transaction. A late, repeated or out-of-order update changes nothing.

Four separate checks stop a double charge:

1. a unique webhook event id
2. a "processed" flag checked under the event's row lock
3. a "finished" check under the generation's row lock
4. a unique `(generation_id, type)` on the ledger, so a second charge is refused by the database even if 1 to 3 had a bug

### Retries can't create a second generation

Every submit sends my own generation UUID as the `Idempotency-Key`, so retrying after a timeout gets the original back. I also send the UUID in `metadata`, so a webhook that arrives before my POST returns still finds its row.

### Failing a generation only on a definite answer

Rate limits wait for `Retry-After`. An overloaded Pixelforge is retried with backoff (2, 5, 15, 30, 60 seconds) and given up after six tries. A blocked prompt, an invalid request or a used-up daily quota fails straight away, for free. A timeout or an unexplained 5xx is never marked failed, because Pixelforge may have created the generation. It is retried with the same key instead.

### Webhooks

Every request is checked against the raw body (HMAC-SHA256 with the signing secret, constant-time compare, 5-minute window against replays). Forged requests get a 401 and a log line but are never stored, so nobody can fill the database through a public URL. Signed events are stored once by event id and processed in a queued job, so Pixelforge always gets its 2xx well inside 10 seconds. `ping` and unknown types are acknowledged and ignored.

### When webhooks never arrive

A sweeper runs every minute:

- it polls generations we haven't heard about for a minute
- it re-submits stuck ones with the same key
- it fails anything Pixelforge never confirmed within an hour, returning the reserve

Each run is capped so it leaves most of the request budget for new submissions.

### Matching Pixelforge's usage report

Pixelforge bills a generation on the UTC day it completed, so each succeeded generation stores `billed_on` from the provider's `completed_at`, plus its four token counts and the exact provider cost. Grouping by `billed_on` reproduces Pixelforge's daily rows, and `php artisan pixelforge:reconcile-usage` does the same check from the command line, exiting non-zero on any difference. A mismatch is shown, never auto-corrected: the likely cause (a generation Pixelforge completed after I had given up on it) needs a person to look.

## Decisions and trade-offs

- Charges are exact and only rounded for display. Rounding each charge up to a cent would turn a $0.0141 image into $0.02, which is a 77% markup on Pixelforge's cost instead of 25%. Display rounds costs up and balances down, and the exact value is in a tooltip.
- The headline price is "up to" the maximum rather than a midpoint. The docs give ranges, not a distribution, so the worst case is the only number I can stand behind, and it is also what gets reserved.
- Live updates use polling rather than WebSockets. A 2-second Inertia poll, active only while something is running, is indistinguishable from push for 5 to 30 second jobs and needs no extra infrastructure. To upgrade later, broadcast after commit and reload on the event.
- There is no `CHECK (balance >= 0)`. Holds are refused when they don't fit. If Pixelforge ever billed above the documented maximum, I'd rather record the true cost and raise a critical alert than leave settlement stuck.
- A generation Pixelforge never confirms is failed after an hour. If Pixelforge created it but every confirmation was lost, the user gets the reserve back. If success shows up later, I keep the failure, log critical, and absorb that cost rather than charge for something the user was told failed.
- New users start at $0 and use Buy credits.
- Email verification is off. The credits are fake, so a verified address protects nothing here, and anyone trying the app can register and generate straight away. With real payments I'd turn it back on (one Fortify feature and the `verified` middleware) and send mail through a provider.
- Deleting an account anonymises it instead of removing the row. The ledger is append-only, and the admin report and the match against GET /v1/usage need every billed generation, so the user row has to stay. Everything that identifies the person goes: name, email, password, 2FA, passkeys, sessions, prompts, reference images, image links, and the copies of those inside stored webhook payloads. Late webhook redeliveries are blanked the same way when they arrive. Deleting is refused while a generation is still running, because money is still held for it. Leftover credit is forfeited. With real money I'd refund unspent purchased credit first. Pixelforge keeps its own copy of the prompts, and its API has no way to delete them.

## Running it locally

Requirements: PHP 8.4+ (CI runs 8.5), Node 22+ (CI runs 24), Docker for Postgres and Redis. The browser tests also need Chromium: `npx playwright install chromium`.

```bash
cp .env.example .env
docker compose up -d          # Postgres on 5434, Redis on 6380
composer install && npm install
php artisan key:generate
php artisan migrate --seed    # test@example.com / password
composer dev                  # server, Horizon, scheduler, Vite and logs
```

Add your local Pixelforge key and signing secret to `.env` (`PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`), then run `php artisan pixelforge:doctor` to check the setup. Pixelforge can't reach `localhost`, so locally the every-minute sweeper finishes generations. For real webhooks, expose the app with a tunnel and register `https://<tunnel>/webhooks/pixelforge` on the local key.

Use one Pixelforge key per environment. Each key has its own webhook URL, secret and usage report.

## Tests

```bash
composer ci:check   # formatting, lint, vue-tsc, Pint, Larastan level 7, Pest
```

Around 400 Pest tests on real Postgres (CHECK constraints, row locks and the append-only trigger are part of the design, so SQLite would prove less). No test can reach the real Pixelforge API.

- The docs examples are reproduced to the nanodollar.
- Parallel tests fork real processes for racing submissions, duplicate webhooks, and a webhook racing the poller.
- An end-to-end test buys credits, prices, submits, lets the queued job reach a faked Pixelforge, delivers a signed webhook, and checks that History and the balance show exactly the charge.
- Three browser tests (Pest with Playwright) drive the real pages in Chromium: the price appears before submitting and an unaffordable generation is blocked with the reason; a submitted generation turns Ready on History by itself, with the actual charge and the new balance; a rejected prompt shows Pixelforge's reason and charges nothing.

## Where things live

| Area       | Files                                                                                                                                          |
| ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Money      | `app/Money/{Usd, Rates}.php`, `app/Pricing/{CostCalculator, CostEstimator}.php`                                                                |
| Ledger     | `app/Billing/Ledger.php`, `app/Actions/{CreateGeneration, PurchaseCredits, FailGeneration}.php`                                                |
| Pixelforge | `app/Pixelforge/PixelforgeClient.php`, `app/Pixelforge/Data/*`, `app/Jobs/SubmitGeneration.php`                                                |
| Updates    | `app/Actions/ApplyProviderSnapshot.php`, `app/Jobs/{ProcessWebhookEvent, SyncGeneration}.php`, `app/Console/Commands/SyncStaleGenerations.php` |
| Webhooks   | `app/Pixelforge/Signature.php`, `app/Http/Middleware/VerifyPixelforgeSignature.php`, `app/Http/Controllers/Webhooks/`                          |
| Pages      | `resources/js/pages/generations/`, `resources/js/composables/`, `resources/js/services/`                                                       |

Deployment steps are in [DEPLOY.md](DEPLOY.md).
