<?php

namespace App\Services\Animation;

use Illuminate\Support\Facades\Storage;

class AnimationStorage
{
    public static function disk(): string
    {
        return (string) config('animation.disk', 'local');
    }

    public static function jobRel(string $projectId, string $jobId): string
    {
        return 'animation/' . $projectId . '/' . $jobId;
    }

    public static function jobAbs(string $projectId, string $jobId): string
    {
        $rel = self::jobRel($projectId, $jobId);
        $root = rtrim((string) config('filesystems.disks.' . self::disk() . '.root'), '/');
        if ($root === '') {
            $root = storage_path('app/private');
        }

        return $root . '/' . $rel;
    }

    public static function cacheRel(string $projectId): string
    {
        return 'animation/' . $projectId . '/cache';
    }

    public static function cacheAbs(string $projectId): string
    {
        $root = rtrim((string) config('filesystems.disks.' . self::disk() . '.root'), '/');

        return ($root === '' ? storage_path('app/private') : $root) . '/' . self::cacheRel($projectId);
    }

    public static function toolsDir(): string
    {
        return (string) config('animation.tools_dir', base_path('tools/v61'));
    }

    public static function ensureDir(string $abs): void
    {
        if (! is_dir($abs)) {
            @mkdir($abs, 0775, true);
        }
    }

    public static function removeTree(string $abs): void
    {
        if (! is_dir($abs)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($abs, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($abs);
    }
}
