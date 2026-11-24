<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    /**
     * Largest amount accepted from users: RM1,000,000.00.
     */
    public const MAX_SEN = 100_000_000;

    public static function toSen(string $amount): int
    {
        $amount = trim($amount);

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException('Amount must be a positive ringgit value with up to two decimal places.');
        }

        [$ringgit, $sen] = array_pad(explode('.', $amount), 2, '0');

        return ((int) $ringgit * 100) + (int) str_pad($sen, 2, '0');
    }

    public static function fromSen(int $sen): string
    {
        return number_format($sen / 100, 2, '.', '');
    }

    public static function format(int $sen): string
    {
        return 'RM'.number_format($sen / 100, 2);
    }
}
