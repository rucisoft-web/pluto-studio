<?php

namespace App\Services;

/**
 * Pemeriksa rumus simulasi: hanya angka, nama variabel, + - * / ^ dan kurung.
 * Paket .pluto memuat rumus deklaratif ini, bukan kode JavaScript.
 */
class Formula
{
    public static function valid(string $expr, array $vars): bool
    {
        $expr = trim($expr);
        if ($expr === '' || strlen($expr) > 200) {
            return false;
        }
        if (! preg_match('/^[A-Za-z0-9_\s.+\-*\/^()]+$/', $expr)) {
            return false;
        }
        preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', $expr, $m);
        foreach ($m[0] as $name) {
            if (! in_array($name, $vars, true)) {
                return false;
            }
        }
        $depth = 0;
        foreach (str_split($expr) as $ch) {
            $depth += $ch === '(' ? 1 : ($ch === ')' ? -1 : 0);
            if ($depth < 0) {
                return false;
            }
        }
        return $depth === 0;
    }
}
