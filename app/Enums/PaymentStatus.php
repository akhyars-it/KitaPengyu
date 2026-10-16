<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case PendingVerification = 'pending_verification';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::PendingVerification => 'Pending Verification',
            self::Paid => 'Paid',
        };
    }

    public function isOutstanding(): bool
    {
        return $this !== self::Paid;
    }
}
