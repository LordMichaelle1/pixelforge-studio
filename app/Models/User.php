<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int $balance_nano available credit in nanodollars, holds already deducted
 * @property bool $is_admin
 * @property Carbon|null $anonymised_at set when the owner deleted the account; the row stays for the money history
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
// Billing fields stay out of the serialized user; the balance is shared separately, as a string.
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'balance_nano', 'is_admin'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'balance_nano' => 'integer',
            'is_admin' => 'boolean',
            'anonymised_at' => 'datetime',
        ];
    }

    /**
     * Operators: flagged in the database (php artisan admin:create) or listed in ADMIN_EMAILS.
     */
    public function isAdmin(): bool
    {
        return $this->is_admin || in_array($this->email, (array) config('pixelforge.admin_emails'), true);
    }

    /**
     * The balance as stored right now. Every ledger write moves it in SQL, so a User loaded earlier
     * in the request (the authenticated one, say) may hold an older value.
     */
    public function currentBalanceNano(): int
    {
        return (int) static::query()->whereKey($this->getKey())->value('balance_nano');
    }

    /**
     * @return HasMany<Generation, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
