<?php

namespace App\Services;

use App\Models\House;
use Illuminate\Support\Str;

final class HouseCodeGenerator
{
    public function unique(): string
    {
        do {
            $code = Str::password(10, symbols: false);
        } while (House::query()->where('house_code', $code)->exists());

        return $code;
    }
}
