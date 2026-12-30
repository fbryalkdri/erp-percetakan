<?php

namespace App\Models;

use App\Casts\CalendarDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = ['order_id', 'request_token', 'amount', 'type', 'payment_date', 'notes', 'proof_path'];

    protected function casts(): array
    {
        return ['payment_date' => CalendarDate::class, 'amount' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function getSignedAmountAttribute(): int
    {
        return $this->type === 'Refund' ? -$this->amount : $this->amount;
    }

    /** @param Builder<Payment>|HasMany<Payment, Order> $query */
    public static function netTotal(Builder|HasMany $query): int
    {
        return (int) (clone $query)->where('type', '!=', 'Refund')->sum('amount')
            - (int) (clone $query)->where('type', 'Refund')->sum('amount');
    }
}
