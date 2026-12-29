<?php

namespace App\Services\Kriukarta;

class Pronunciation
{
    private const DIGITS = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];

    public static function apply(string $text): string
    {
        $out = preg_replace_callback('/Rp\s*([0-9][0-9.]*)(?:,-)?/iu', function (array $m): string {
            $digits = str_replace('.', '', $m[1]);
            if ($digits === '' || strlen($digits) > 15) {
                return $m[0];
            }

            return self::rupiah((int) $digits);
        }, $text) ?? $text;

        $replacements = [
            '/\bPak\s+RT\b/u' => 'Pak er te',
            '/\bIbu\s+RT\b/u' => 'Ibu er te',
            '/\bRT\b/u' => 'er te',
            '/\bRW\b/u' => 'er we',
            '/\bNo\.\s*/u' => 'nomor ',
            '/\b\d{3,}\b/u' => null,
        ];
        foreach ($replacements as $pattern => $replacement) {
            if ($replacement === null) {
                $out = preg_replace_callback($pattern, fn ($m) => self::spellDigits($m[0]), $out) ?? $out;
            } else {
                $out = preg_replace($pattern, $replacement, $out) ?? $out;
            }
        }

        $out = preg_replace('/\s+/u', ' ', $out) ?? $out;

        return trim($out);
    }

    public static function rupiah(int $n): string
    {
        return self::spell($n).' rupiah';
    }

    public static function spell(int $n): string
    {
        if ($n < 0) {
            return 'minus '.self::spell(-$n);
        }
        if ($n < 10) {
            return self::DIGITS[$n];
        }
        if ($n === 10) {
            return 'sepuluh';
        }
        if ($n === 11) {
            return 'sebelas';
        }
        if ($n < 20) {
            return self::spell($n - 10).' belas';
        }
        if ($n < 100) {
            $tens = intdiv($n, 10);
            $rest = $n % 10;

            return self::DIGITS[$tens].' puluh'.($rest ? ' '.self::spell($rest) : '');
        }
        if ($n < 1000) {
            $hundreds = intdiv($n, 100);
            $rest = $n % 100;
            $prefix = $hundreds === 1 ? 'seratus' : self::DIGITS[$hundreds].' ratus';

            return $prefix.($rest ? ' '.self::spell($rest) : '');
        }
        if ($n < 2000) {
            return 'seribu'.($n > 1000 ? ' '.self::spell($n - 1000) : '');
        }
        $units = [1000000000000 => 'triliun', 1000000000 => 'miliar', 1000000 => 'juta', 1000 => 'ribu'];
        foreach ($units as $unit => $name) {
            if ($n >= $unit) {
                $count = intdiv($n, $unit);
                $rest = $n % $unit;

                return self::spell($count).' '.$name.($rest ? ' '.self::spell($rest) : '');
            }
        }

        return (string) $n;
    }

    private static function spellDigits(string $digits): string
    {
        $words = [];
        foreach (str_split($digits) as $d) {
            $words[] = self::DIGITS[(int) $d] ?? $d;
        }

        return implode(' ', $words);
    }
}
