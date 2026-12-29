<?php

namespace App\Services\Kriukarta;

use Illuminate\Validation\ValidationException;
use Normalizer;

class ScriptInput
{
    /** @return array{judul:string,narasi:string} */
    public static function validate(mixed $data): array
    {
        if (! is_array($data)) {
            throw ValidationException::withMessages(['input' => 'Format masukan tidak valid.']);
        }
        $keys = array_keys($data);
        sort($keys);
        if ($keys !== ['judul', 'narasi']) {
            throw ValidationException::withMessages(['input' => 'Masukan harus berisi tepat dua kolom: judul dan narasi.']);
        }
        $judul = $data['judul'];
        $narasi = $data['narasi'];
        $errors = [];
        if (! is_string($judul) || trim($judul) === '') {
            $errors['judul'] = 'Judul wajib diisi.';
        } elseif (mb_strlen(trim($judul)) > 100) {
            $errors['judul'] = 'Judul maksimal 100 karakter.';
        } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', $judul)) {
            $errors['judul'] = 'Judul mengandung karakter kontrol yang tidak valid.';
        }
        if (! is_string($narasi) || trim($narasi) === '') {
            $errors['narasi'] = 'Narasi cerita wajib diisi.';
        } elseif (mb_strlen(trim($narasi)) > 6000) {
            $errors['narasi'] = 'Narasi maksimal 6.000 karakter.';
        } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', $narasi)) {
            $errors['narasi'] = 'Narasi mengandung karakter kontrol yang tidak valid.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $judul = self::nfc(trim($judul));
        $narasi = self::nfc(trim($narasi));

        return ['judul' => $judul, 'narasi' => $narasi];
    }

    public static function nfc(string $value): string
    {
        if (class_exists(Normalizer::class)) {
            $n = Normalizer::normalize($value, Normalizer::FORM_C);
            if (is_string($n)) {
                return $n;
            }
        }

        return $value;
    }
}
