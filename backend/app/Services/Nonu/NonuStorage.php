<?php

namespace App\Services\Nonu;

use App\Services\Animation\AnimationStorage;

class NonuStorage
{
    public static function disk(): string
    {
        return AnimationStorage::disk();
    }

    public static function rootAbs(): string
    {
        $root = rtrim((string) config('filesystems.disks.' . self::disk() . '.root'), '/');

        return $root !== '' ? $root : storage_path('app/private');
    }

    public static function projectRel(string $projectId): string
    {
        return 'nonu/' . $projectId;
    }

    public static function projectAbs(string $projectId): string
    {
        return self::rootAbs() . '/' . self::projectRel($projectId);
    }

    public static function workRel(string $projectId): string
    {
        return self::projectRel($projectId) . '/work';
    }

    public static function workAbs(string $projectId): string
    {
        return self::rootAbs() . '/' . self::workRel($projectId);
    }

    public static function abs(string $rel): string
    {
        return self::rootAbs() . '/' . ltrim($rel, '/');
    }

    public static function ensureDir(string $abs): void
    {
        if (! is_dir($abs)) {
            @mkdir($abs, 0775, true);
        }
    }
}
