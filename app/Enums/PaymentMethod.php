<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case CASH = 'cash';
    case GCASH = 'gcash';
    case BANK_TRANSFER = 'bank_transfer';
    case CARD = 'card';
    case QRPH = 'qrph';
}
