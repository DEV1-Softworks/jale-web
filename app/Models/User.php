<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\Trade;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * A worker. Clients never get an account.
 */
#[Fillable(['name', 'email', 'password', 'phone', 'trade', 'zone', 'slug', 'bio'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUlids, Notifiable;

    public const SLUG_MAX_LENGTH = 40;

    /**
     * The ULID is the worker's public identifier: their Pey tenant id and
     * the last segment of their webhook URL. The numeric id stays the key.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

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
            'trade' => Trade::class,
        ];
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * The charges of this worker's quotes.
     *
     * @return HasManyThrough<Payment, Quote, $this>
     */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Quote::class);
    }

    /**
     * Charges Pey confirmed (paid, or paid with another amount) since the
     * worker last opened their quote: the number on the menu.
     */
    public function newPaymentCount(): int
    {
        // Quotes have a status too: the columns are named in full.
        return $this->payments()
            ->whereIn('payments.status', [PaymentStatus::Paid, PaymentStatus::AmountMismatch])
            ->whereNull('payments.seen_at')
            ->count();
    }

    /**
     * The worker's own Pey account, once they connect it.
     *
     * @return HasOne<PeyConnection, $this>
     */
    public function peyConnection(): HasOne
    {
        return $this->hasOne(PeyConnection::class);
    }

    /**
     * Whether charges can be created for this worker: they connected a Pey
     * account and Pey still accepts its key.
     */
    public function canCharge(): bool
    {
        return $this->peyConnection?->isUsable() ?? false;
    }

    /**
     * Where Pey sends this worker's webhooks. The worker pastes it in the
     * Pey portal.
     */
    public function peyWebhookUrl(): string
    {
        return route('pey.tenant-webhooks', ['tenant' => $this->ulid]);
    }

    /**
     * A worker is onboarded once they have a trade, a zone, a phone and the
     * slug of their public page.
     */
    public function isOnboarded(): bool
    {
        return $this->slug !== null
            && $this->trade !== null
            && $this->zone !== null
            && $this->phone !== null;
    }

    /**
     * A free slug built from a name: "juan-perez", then "juan-perez-2".
     */
    public static function suggestSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), self::SLUG_MAX_LENGTH - 6, '');
        $base = strlen($base) >= 3 ? trim($base, '-') : 'trabajador';

        $slug = $base;

        for ($suffix = 2; self::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    /**
     * The verification email is queued, so registering never waits for, or
     * fails with, the mail server.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }
}
