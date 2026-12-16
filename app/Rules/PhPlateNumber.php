<?php

/*
 * FILE PURPOSE
 * File   : app/Rules/PhPlateNumber.php
 * Feature: Validation
 * Purpose: Validation rule for Philippine LTO plate numbers (see App\Support\PlateNumber).
 */

namespace App\Rules;

use App\Support\PlateNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PhPlateNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PlateNumber::isValid($value)) {
            $fail(__('Enter an LTO plate number: 3 letters and 4 numbers (e.g. ABC 1234), or 3 letters and 3 numbers for older plates (e.g. ABC 123).'));
        }
    }
}
