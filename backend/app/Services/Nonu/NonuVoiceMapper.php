<?php

namespace App\Services\Nonu;

use App\Services\Animation\AnimationCatalog;

class NonuVoiceMapper
{
    /** @return array<string,array> */
    public static function voices(): array
    {
        $out = [];
        foreach ((AnimationCatalog::raw()['voices'] ?? []) as $v) {
            $out[$v['key']] = $v;
        }

        return $out;
    }

    public static function isVoice(?string $key): bool
    {
        return $key !== null && isset(self::voices()[$key]);
    }

    public static function narratorVoice(?string $requested): string
    {
        if (self::isVoice($requested)) {
            return (string) $requested;
        }
        $cfg = (string) config('animation.voice.narrator', 'M2');

        return self::isVoice($cfg) ? $cfg : 'M2';
    }

    public static function detectGender(?string $name, ?string $description = null, ?string $explicit = null): string
    {
        $raw = strtolower(trim((string) $explicit));
        if (in_array($raw, ['p', 'f', 'perempuan', 'wanita', 'female', 'cewek'], true)) {
            return 'perempuan';
        }
        if (in_array($raw, ['l', 'm', 'laki-laki', 'lakilaki', 'pria', 'male', 'cowok'], true)) {
            return 'laki-laki';
        }
        $text = ' ' . strtolower(trim((string) $name . ' ' . (string) $description)) . ' ';
        $femaleWords = ['ibu', 'bu ', ' bibi', 'nenek', 'wanita', 'perempuan', 'cewek', 'gadis', 'sari', 'ani', 'rina', 'dewi', 'putri', 'ayu', 'siti', 'nur', 'maya', 'lisa', 'tante', 'mba', 'kakak perempuan', 'guru perempuan', 'penjual perempuan', 'bidan', 'perawat'];
        foreach ($femaleWords as $w) {
            if (str_contains($text, $w)) {
                return 'perempuan';
            }
        }
        return 'laki-laki';
    }

    /**
     * Pemetaan otomatis suara berdasarkan usia & gender.
     * @return array{voice:string,pitch:float,speed:float,gender:string,reason:string}
     */
    public static function map(?int $age, ?string $gender, ?string $name = null, ?string $description = null, ?string $explicitVoice = null): array
    {
        $g = self::detectGender($name, $description, $gender);
        $a = $age !== null && $age > 0 ? $age : 30;
        $female = $g === 'perempuan';
        if ($female) {
            if ($a < 15) {
                $voice = 'F4'; $pitch = 1.10; $speed = 1.05; $reason = 'anak perempuan (cepat, ceria)';
            } elseif ($a <= 30) {
                $voice = 'F2'; $pitch = 1.02; $speed = 1.02; $reason = 'perempuan dewasa muda (ramah)';
            } elseif ($a <= 50) {
                $voice = 'F1'; $pitch = 0.99; $speed = 0.98; $reason = 'perempuan dewasa (lembut)';
            } else {
                $voice = 'F5'; $pitch = 0.94; $speed = 0.93; $reason = 'perempuan senior (tenang)';
            }
        } else {
            if ($a < 15) {
                $voice = 'M5'; $pitch = 1.10; $speed = 1.05; $reason = 'anak laki-laki (cepat)';
            } elseif ($a <= 30) {
                $voice = 'M4'; $pitch = 1.01; $speed = 1.02; $reason = 'pria dewasa muda (ceria)';
            } elseif ($a <= 50) {
                $voice = 'M3'; $pitch = 0.98; $speed = 0.98; $reason = 'pria dewasa (ramah)';
            } else {
                $voice = 'M1'; $pitch = 0.90; $speed = 0.92; $reason = 'pria senior (berat, hangat, datar)';
            }
        }
        if (self::isVoice($explicitVoice)) {
            $voice = (string) $explicitVoice;
            $reason = 'pilihan manual pengguna';
        }

        return ['voice' => $voice, 'pitch' => $pitch, 'speed' => $speed, 'gender' => $g, 'age_used' => $a, 'reason' => $reason];
    }
}
