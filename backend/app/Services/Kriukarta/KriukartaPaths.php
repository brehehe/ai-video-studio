<?php

namespace App\Services\Kriukarta;

use RuntimeException;

class KriukartaPaths
{
    public static function assetRoot(): string
    {
        $root = rtrim((string) config('kriukarta.asset_root'), '/');
        if (! is_file($root.'/manifest.json')) {
            throw new RuntimeException('ASSET_ROOT_MISSING');
        }

        return $root;
    }

    public static function assetPath(string $relative): string
    {
        $root = self::assetRoot();
        $real = realpath($root.'/'.ltrim($relative, '/'));
        if ($real === false || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('ASSET_PATH_INVALID');
        }

        return $real;
    }

    public static function privateRoot(): string
    {
        $root = rtrim((string) config('kriukarta.private_root'), '/');
        self::ensureDir($root);

        return $root;
    }

    public static function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('DIR_CREATE_FAILED');
        }
    }

    public static function revisionDir(string $teamId, string $projectId, string $revisionId): string
    {
        $dir = self::privateRoot().'/teams/'.$teamId.'/projects/'.$projectId.'/revisions/'.$revisionId;
        self::ensureDir($dir);

        return $dir;
    }

    public static function workDir(string $teamId, string $projectId, string $revisionId): string
    {
        $dir = self::revisionDir($teamId, $projectId, $revisionId).'/work';
        self::ensureDir($dir);

        return $dir;
    }

    public static function artifactDir(string $teamId, string $projectId, string $revisionId): string
    {
        $dir = self::revisionDir($teamId, $projectId, $revisionId).'/artifacts';
        self::ensureDir($dir);

        return $dir;
    }

    public static function cacheDir(string $suffix = ''): string
    {
        $dir = self::privateRoot().'/cache'.($suffix !== '' ? '/'.trim($suffix, '/') : '');
        self::ensureDir($dir);

        return $dir;
    }

    public static function artifactsRoot(): string
    {
        $dir = self::privateRoot().'/artifacts';
        self::ensureDir($dir);

        return $dir;
    }

    public static function absolutePrivate(string $relative): string
    {
        $root = self::privateRoot();
        $path = str_starts_with($relative, '/') ? $relative : $root.'/'.ltrim($relative, '/');
        $dir = realpath(dirname($path)) ?: dirname($path);
        if (! str_starts_with($dir, $root) && $dir !== $root) {
            throw new RuntimeException('PRIVATE_PATH_INVALID');
        }

        return $path;
    }
}
