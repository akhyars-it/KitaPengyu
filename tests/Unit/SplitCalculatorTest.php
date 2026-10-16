<?php

namespace Tests\Unit;

use App\Services\SplitCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SplitCalculatorTest extends TestCase
{
    public function test_equal_split_assigns_leftover_sen_to_admin_on_the_bill(): void
    {
        $shares = (new SplitCalculator)->equal(10000, [1, 2, 3], 1);

        $this->assertSame([
            1 => 3334,
            2 => 3333,
            3 => 3333,
        ], $shares);
        $this->assertSame(10000, array_sum($shares));
    }

    public function test_equal_split_adds_admin_for_leftover_when_they_are_not_responsible(): void
    {
        $shares = (new SplitCalculator)->equal(10000, [2, 3, 4], 1);

        $this->assertSame([
            2 => 3333,
            3 => 3333,
            4 => 3333,
            1 => 1,
        ], $shares);
        $this->assertSame(10000, array_sum($shares));
    }

    public function test_equal_split_does_not_add_admin_when_there_is_no_remainder(): void
    {
        $shares = (new SplitCalculator)->equal(10000, [2, 3, 4, 5], 1);

        $this->assertSame([
            2 => 2500,
            3 => 2500,
            4 => 2500,
            5 => 2500,
        ], $shares);
    }

    public function test_custom_split_must_equal_the_expense_total(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SplitCalculator)->custom(10000, [
            1 => 3000,
            2 => 3000,
            3 => 3000,
        ]);
    }

    public function test_custom_split_accepts_exact_totals(): void
    {
        $shares = (new SplitCalculator)->custom(10000, [
            1 => 4000,
            2 => 3000,
            3 => 2000,
            4 => 1000,
        ]);

        $this->assertSame(10000, array_sum($shares));
    }

    public function test_percentage_split_floors_each_share_in_sen(): void
    {
        $shares = (new SplitCalculator)->percentage(10000, [
            1 => '40.5',
            2 => '30',
            3 => '29.5',
        ], 1);

        $this->assertSame([
            1 => 4050,
            2 => 3000,
            3 => 2950,
        ], $shares);
        $this->assertSame(10000, array_sum($shares));
    }

    public function test_percentage_split_assigns_leftover_sen_to_admin_on_the_bill(): void
    {
        $shares = (new SplitCalculator)->percentage(10001, [
            1 => '50',
            2 => '50',
        ], 1);

        $this->assertSame([
            1 => 5001,
            2 => 5000,
        ], $shares);
        $this->assertSame(10001, array_sum($shares));
    }

    public function test_percentage_split_adds_admin_for_leftover_when_they_are_not_responsible(): void
    {
        $shares = (new SplitCalculator)->percentage(10001, [
            2 => '50',
            3 => '50',
        ], 1);

        $this->assertSame([
            2 => 5000,
            3 => 5000,
            1 => 1,
        ], $shares);
        $this->assertSame(10001, array_sum($shares));
    }

    public function test_percentage_split_rejects_totals_that_are_not_exactly_100(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The sum of these percentages must equal exactly 100.');

        (new SplitCalculator)->percentage(10000, [
            1 => '90',
        ], 1);
    }
}
