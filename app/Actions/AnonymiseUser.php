<?php

namespace App\Actions;

use App\Accounts\GenerationsStillRunning;
use App\Accounts\WebhookPayloadRedactor;
use App\Enums\GenerationStatus;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Closes an account without deleting the money history.
 *
 * Ledger entries and generations can't be deleted (the ledger is append-only and the profit report and the
 * reconciliation with GET /v1/usage need every billed generation), so the user row stays and everything
 * that identifies the person is removed: name, email, password, 2FA, passkeys, sessions, prompts,
 * reference images, image links, and the copies of those inside stored webhook payloads.
 *
 * Any credit left on the account stays on the row and is forfeited. Credits here are not real money;
 * a real product would refund unspent purchased credit.
 */
final readonly class AnonymiseUser
{
    /**
     * @throws GenerationsStillRunning while money is still held for an unfinished generation
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Taken before anything else, so a generation can't be created (its insert needs a key share on
            // this row) or held between the running check and the anonymisation.
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->anonymised_at !== null) {
                return;
            }

            $running = $locked->generations()->whereIn('status', GenerationStatus::unfinished())->count();

            if ($running > 0) {
                throw new GenerationsStillRunning($running);
            }

            $email = $locked->email;

            $locked->forceFill([
                'name' => 'Deleted user',
                // Unique per row, and .invalid is a reserved TLD, so it can never receive mail or be signed up again.
                'email' => "deleted-user-{$locked->id}@anonymised.invalid",
                'email_verified_at' => null,
                'password' => Str::random(64),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => null,
                'is_admin' => false,
                'anonymised_at' => now(),
            ])->save();

            $locked->passkeys()->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            $locked->generations()->update([
                'prompt' => '',
                'reference_images' => '[]',
                'image_url' => null,
                'image_url_expires_at' => null,
            ]);

            WebhookEvent::query()
                ->whereIn('provider_generation_id', $locked->generations()->whereNotNull('provider_id')->select('provider_id'))
                ->lazyById()
                ->each(function (WebhookEvent $event): void {
                    $event->forceFill(['payload' => WebhookPayloadRedactor::redact($event->payload)])->save();
                });

            $user->setRawAttributes($locked->getAttributes(), sync: true);
        });
    }
}
