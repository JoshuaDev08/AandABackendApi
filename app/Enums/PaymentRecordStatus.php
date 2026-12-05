<?php

namespace App\Enums;

enum PaymentRecordStatus: string
{
    case PENDING = 'pending';
    case PROOF_SUBMITTED = 'proof_submitted';
    case PROCESSING = 'processing';
    case PAID = 'paid';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
}
