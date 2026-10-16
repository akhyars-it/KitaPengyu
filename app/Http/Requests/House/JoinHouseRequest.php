<?php

namespace App\Http\Requests\House;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JoinHouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->activeMembership === null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'house_code' => ['required', 'string', 'max:16'],
        ];
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'house_code' => 'Too many join attempts. Please try again in '.$seconds.' seconds.',
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate('house-join|'.$this->user()->id.'|'.$this->ip());
    }
}
