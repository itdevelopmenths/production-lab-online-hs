<?php

namespace App\Support;

/** Mata uang PO impor. Satu-satunya sumber simbol untuk PHP, Blade, dan JavaScript. */
enum MataUang: string
{
    case USD = 'USD';
    case EUR = 'EUR';

    public function simbol(): string
    {
        return match ($this) {
            self::USD => '$',
            self::EUR => '€',
        };
    }

    public function format(float $nilai): string
    {
        return $this->simbol().number_format($nilai, 2);
    }

    /** @return array<string, string> kode => simbol */
    public static function peta(): array
    {
        return array_column(array_map(fn (self $m) => [$m->value, $m->simbol()], self::cases()), 1, 0);
    }
}
