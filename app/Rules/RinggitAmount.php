<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A ringgit amount with up to two decimals, no larger than Money::MAX_SEN.
 * The cap keeps every amount well inside the unsigned integer sen columns.
 */
class RinggitAmount implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_int($value)) {
            $fail('Enter a valid ringgit amount with up to two decimal places.');

            return;
        }

        $value = trim((string) $value);

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            $fail('Enter a valid ringgit amount with up to two decimal places.');

            return;
        }

        // Compare digits before converting, so huge input cannot overflow.
        $ringgit = ltrim(explode('.', $value)[0], '0');

        if (strlen($ringgit) > 9 || Money::toSen($value) > Money::MAX_SEN) {
            $fail('Amounts cannot be more than '.Money::format(Money::MAX_SEN).'.');
        }
    }
}
