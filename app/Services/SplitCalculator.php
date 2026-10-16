<?php

namespace App\Services;

use InvalidArgumentException;

final class SplitCalculator
{
    /**
     * Split equally, assigning leftover sen to the current house admin.
     * If the admin is not among the responsible members and leftover sen exists,
     * the admin is added as a participant for that leftover only.
     *
     * @param  list<int>  $responsibleUserIds
     * @return array<int, int> user id => amount in sen
     */
    public function equal(int $totalSen, array $responsibleUserIds, int $adminUserId): array
    {
        $responsibleUserIds = array_values(array_unique($responsibleUserIds));

        if ($totalSen < 1) {
            throw new InvalidArgumentException('Expense amount must be at least 1 sen.');
        }

        if ($responsibleUserIds === []) {
            throw new InvalidArgumentException('Select at least one responsible housemate.');
        }

        $count = count($responsibleUserIds);
        $base = intdiv($totalSen, $count);
        $remainder = $totalSen - ($base * $count);

        $shares = [];

        foreach ($responsibleUserIds as $userId) {
            $shares[$userId] = $base;
        }

        if ($remainder > 0) {
            $shares[$adminUserId] = ($shares[$adminUserId] ?? 0) + $remainder;
        }

        return $shares;
    }

    /**
     * @param  array<int, int>  $customShares  user id => amount in sen
     * @return array<int, int>
     */
    public function custom(int $totalSen, array $customShares): array
    {
        $customShares = array_filter(
            $customShares,
            fn (int $amount): bool => $amount > 0,
        );

        if ($customShares === []) {
            throw new InvalidArgumentException('Assign at least one custom amount.');
        }

        if (array_sum($customShares) !== $totalSen) {
            throw new InvalidArgumentException('The sum of individual amounts must equal the expense total.');
        }

        return $customShares;
    }

    /**
     * Split by percentage, flooring each share in sen, then assigning leftover sen to the admin.
     *
     * @param  array<int, string>  $percentages  user id => percentage string (e.g. "40.5")
     * @return array<int, int> user id => amount in sen
     */
    public function percentage(int $totalSen, array $percentages, int $adminUserId): array
    {
        if ($totalSen < 1) {
            throw new InvalidArgumentException('Expense amount must be at least 1 sen.');
        }

        $basisPoints = $this->percentagesToBasisPoints($percentages);

        if ($basisPoints === []) {
            throw new InvalidArgumentException('Assign at least one percentage.');
        }

        if (array_sum($basisPoints) !== 10000) {
            throw new InvalidArgumentException('The sum of these percentages must equal exactly 100.');
        }

        $shares = [];

        foreach ($basisPoints as $userId => $points) {
            $shares[$userId] = intdiv($points * $totalSen, 10000);
        }

        $remainder = $totalSen - array_sum($shares);

        if ($remainder > 0) {
            $shares[$adminUserId] = ($shares[$adminUserId] ?? 0) + $remainder;
        }

        return $shares;
    }

    /**
     * Convert percentage strings to integer hundredths of a percent (100.00% = 10000).
     *
     * @param  array<int|string, string|int|float|null>  $percentages
     * @return array<int, int>
     */
    public function percentagesToBasisPoints(array $percentages): array
    {
        $basisPoints = [];

        foreach ($percentages as $userId => $percentage) {
            if ($percentage === null || $percentage === '') {
                continue;
            }

            $points = $this->toBasisPoints((string) $percentage);

            if ($points <= 0) {
                continue;
            }

            $basisPoints[(int) $userId] = $points;
        }

        return $basisPoints;
    }

    /**
     * floor((percentage / 100) * totalSen) using integer hundredths of a percent.
     */
    public function floorShare(int $basisPoints, int $totalSen): int
    {
        return intdiv($basisPoints * $totalSen, 10000);
    }

    private function toBasisPoints(string $percentage): int
    {
        $percentage = trim($percentage);

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $percentage)) {
            throw new InvalidArgumentException('Percentages must be numbers with up to two decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $percentage), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
