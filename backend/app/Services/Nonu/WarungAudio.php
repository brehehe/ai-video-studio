<?php

namespace App\Services\Nonu;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class WarungAudio
{
    private const FILES = ['gerobak.wav', 'warung.wav', 'denting.wav'];

    public const INFO = [
        'gerobak.wav' => ['role' => 'music', 'label' => 'BGM komedi akustik/quirky tanpa vokal', 'level_db' => -20,
            'note' => 'Ditempatkan -20 dB di bawah RMS dialog; ducking mengikuti dialog.'],
        'warung.wav' => ['role' => 'ambience', 'label' => 'Ambience warung/gerobak bakso sore ringan', 'level_db' => -24,
            'note' => 'Ditempatkan -24 dB di bawah RMS dialog.'],
        'denting.wav' => ['role' => 'sfx', 'label' => 'SFX denting sendok/mangkuk untuk punchline', 'level_db' => null,
            'note' => 'Cue tipis pada "Oh... nyicip." dan "Pak, tiga!".'],
    ];

    private static function library(int $owner): string
    {
        return NonuStorage::abs("nonu/sound-library/$owner/warung");
    }

    /** @return array<string,mixed> */
    public static function manifest(int $owner): array
    {
        $files = [];
        foreach (self::FILES as $file) {
            $path = self::library($owner).'/'.$file;
            if (is_file($path)) {
                $files[$file] = self::INFO[$file] + ['bytes' => filesize($path)];
            }
        }

        return [
            'title' => 'Audio Warung Sore', 'royalty_free' => true,
            'license' => 'Aset audio orisinal studio NONU; bebas royalti untuk dipakai ulang di proyek studio ini.',
            'files' => $files,
        ];
    }

    /** Tulis arsip ZIP berisi ketiga aset + manifest/README untuk diunduh atau diarsipkan. */
    public static function archive(int $owner, string $target, bool $withDocs = true): void
    {
        if (! self::available($owner)) {
            throw new RuntimeException('Paket audio Warung Sore belum tersedia.');
        }
        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat arsip audio.');
        }
        foreach (self::FILES as $file) {
            if (! $zip->addFile(self::library($owner).'/'.$file, 'assets/'.$file)) {
                $zip->close();
                throw new RuntimeException('Gagal menambahkan aset audio ke arsip.');
            }
        }
        if ($withDocs) {
            $manifest = self::manifest($owner);
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $lines = [$manifest['title'], str_repeat('=', strlen($manifest['title'])), 'Lisensi: '.$manifest['license'], ''];
            foreach ($manifest['files'] as $file => $meta) {
                $lines[] = "- assets/$file: {$meta['label']} (".($meta['level_db'] !== null ? "{$meta['level_db']} dB" : 'SFX').') — '.$meta['note'];
            }
            $zip->addFromString('README-AUDIO-WARUNG.txt', implode("\n", $lines)."\n");
        }
        if (! $zip->close()) {
            throw new RuntimeException('Gagal menyimpan arsip audio.');
        }
    }

    public static function available(int $owner): bool
    {
        foreach (self::FILES as $file) {
            if (! is_file(self::library($owner).'/'.$file)) {
                return false;
            }
        }

        return true;
    }

    public static function stage(int $owner, string $work): void
    {
        if (! self::available($owner)) {
            throw new RuntimeException('Paket audio Warung Sore belum tersedia.');
        }
        File::ensureDirectoryExists($work.'/assets', 0700);
        foreach (self::FILES as $file) {
            $path = $work.'/assets/'.$file;
            if (! File::copy(self::library($owner).'/'.$file, $path)) {
                throw new RuntimeException('Gagal menyiapkan audio Warung Sore.');
            }
        }
        self::archive($owner, $work.'/warung.zip', false);
    }
}
