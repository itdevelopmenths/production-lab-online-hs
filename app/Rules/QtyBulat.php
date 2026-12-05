<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Qty stok tidak boleh berdesimal. "100.00" tetap diterima. */
class QtyBulat implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_numeric($value) && fmod((float) $value, 1) !== 0.0) {
            $fail('Qty harus bilangan bulat, tanpa angka di belakang koma.');
        }
    }
}
