<?php

namespace App\Enums;

enum PaymentProvider: string
{
    case MANUAL = 'manual';
    case PAYMONGO = 'paymongo';
}
