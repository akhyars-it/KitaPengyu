<?php

namespace App\Enums;

enum DepositStatus: string
{
    case Held = 'held';
    case Refunded = 'refunded';
    case Forfeited = 'forfeited';
}
