<?php

namespace App\Models;

use App\Enums\PaymentRecordStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'booking_id', 'provider', 'method', 'status', 'amount', 'currency',
        'reference', 'external_reference', 'provider_session_id', 'provider_payment_id', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentRecordStatus::class,
            'amount' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function paidRefundTotal(): string
    {
        return (string) $this->refunds()->where('status', 'succeeded')->sum('amount');
    }
}
