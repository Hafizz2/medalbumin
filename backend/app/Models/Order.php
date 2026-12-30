<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One purchase on the website, paid by manual transfer and checked by an admin.
 * awaiting_payment → pending_review → approved, or → rejected → (resubmit) pending_review.
 */
class Order extends Model
{
    public const AWAITING = 'awaiting_payment';
    public const PENDING = 'pending_review';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const STATUSES = [
        self::AWAITING => 'Awaiting payment',
        self::PENDING => 'Pending review',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
    ];

    /** No 0/O/1/I/L, so a code read over the phone is never ambiguous. */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:2',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    public static function newCode(): string
    {
        do {
            $code = 'MA-';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    /** Trim, drop inner spaces and upper-case, so "ft 12 3" and "FT123" are the same number. */
    public static function normalizeTransaction(?string $number): ?string
    {
        $n = Str::upper(preg_replace('/\s+/u', '', trim((string) $number)));

        return $n === '' ? null : $n;
    }

    public static function txKey(int $methodId, string $number): string
    {
        return $methodId.'|'.$number;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::AWAITING, self::REJECTED], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function log(string $action, ?User $actor = null, ?string $note = null, array $meta = []): void
    {
        $this->events()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'note' => $note ? mb_substr($note, 0, 500) : null,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
