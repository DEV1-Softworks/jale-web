<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Trade;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    use HasFactory, Notifiable;

    public const SLUG_MAX_LENGTH = 40;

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
