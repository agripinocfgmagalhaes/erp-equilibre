<?php

namespace App\Support;

/** Conversor monetario tolerante: aceita "215000", "215000.00", "215.000", "215.000,00", "215000,00", "R$ 215.000,00". Idempotente. */
class Dinheiro
{
    public static function parse(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return round((float) $v, 2);
        }
        $s = preg_replace('/[^\d,.\-]/', '', (string) $v);
        if ($s === '' || $s === '-') {
            return null;
        }
        if (str_contains($s, ',')) {
            $s = str_replace(',', '.', str_replace('.', '', $s));
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s); // so separador de milhar: 215.000
        }

        return round((float) $s, 2);
    }

    public static function formatar(mixed $v): ?string
    {
        $n = static::parse($v);

        return $n === null ? null : number_format($n, 2, ',', '.');
    }
}
