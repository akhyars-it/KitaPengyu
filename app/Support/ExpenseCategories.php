<?php

namespace App\Support;

final class ExpenseCategories
{
    /**
     * @return array<string, list<string>>
     */
    public const GROUPS = [
        'Fixed Expenses' => [
            'House Rent',
            'WiFi / Internet',
        ],
        'Utilities' => [
            'Electricity',
            'Water',
            'Gas',
        ],
        'Maintenance' => [
            'Aircond Maintenance',
            'Plumbing',
            'Repairs',
            'Cleaning',
        ],
        'Household' => [
            'Household Items',
            'Cleaning Supplies',
            'Kitchen Supplies',
        ],
        'Other' => [
            'Indah Water',
            'Miscellaneous',
            'Other',
        ],
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_values(array_merge(...array_values(self::GROUPS)));
    }
}
