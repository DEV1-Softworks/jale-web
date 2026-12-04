<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Phone;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request for a quote left on a worker's public page.
 */
#[Fillable(['name', 'phone', 'message', 'privacy_accepted_at'])]
final class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory, HasUlids;

    /**
     * The ULID is the public identifier; the numeric id never leaves the
     * database.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'privacy_accepted_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function maskedPhone(): string
    {
        return Phone::mask($this->phone);
    }
}
