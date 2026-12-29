<?php

namespace App\Services\Animation;

use App\Models\AnimationAsset;
use App\Models\AnimationVoice;
use Illuminate\Support\Str;

class AnimationCatalog
{
    private static ?array $cache = null;

    public static function raw(): array
    {
        if (self::$cache === null) {
            $path = base_path('tools/v61/catalog.json');
            self::$cache = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        }

        return self::$cache;
    }

    public static function sync(): void
    {
        $cat = self::raw();
        $rows = [];
        foreach (['styles' => 'style', 'sets' => 'set', 'actors' => 'actor', 'props' => 'prop', 'motions' => 'motion', 'cameras' => 'camera', 'sfx' => 'sfx'] as $key => $kind) {
            foreach (($cat[$key] ?? []) as $id => $item) {
                $rows[] = [$kind . ':' . $id, $kind, $id, is_string($item) ? $item : ($item['label'] ?? $id), $item['label_en'] ?? null, is_array($item) ? $item : ['text' => $item]];
            }
        }
        foreach ($rows as [$assetKey, $kind, $id, $label, $labelEn, $manifest]) {
            AnimationAsset::query()->updateOrCreate(
                ['asset_key' => $assetKey, 'version' => 'v001'],
                ['kind' => $kind, 'label' => $label, 'label_en' => $labelEn, 'manifest' => $manifest, 'status' => 'ready']
            );
        }
        foreach (($cat['voices'] ?? []) as $v) {
            AnimationVoice::query()->updateOrCreate(
                ['voice_key' => $v['key']],
                ['engine' => $v['engine'], 'model' => $v['model'], 'label' => $v['label'], 'language' => 'id',
                 'gender' => $v['gender'] ?? null, 'ready' => true, 'meta' => $v]
            );
        }
    }

    /** Katalog publik untuk UI (tanpa prompt internal). */
    public static function publicCatalog(): array
    {
        $cat = self::raw();

        return [
            'version' => $cat['version'] ?? '6.1',
            'style' => $cat['style'] ?? 'kampung_3d',
            'sets' => collect($cat['sets'] ?? [])->map(fn ($s, $id) => ['id' => $id, 'label' => $s['label'], 'lights' => $s['lights']])->values(),
            'actors' => collect($cat['actors'] ?? [])->map(fn ($a, $id) => [
                'id' => $id, 'label' => $a['label'], 'rig' => $a['rig'], 'shirt' => $a['shirt'], 'pants' => $a['pants'],
                'hair' => $a['hair'], 'hat' => $a['hat'] ?? null, 'face' => $a['face'] ?? null, 'apron' => $a['apron'] ?? null,
                'voice' => $a['voice'], 'pitch' => $a['pitch'] ?? 1.0, 'speed' => $a['speed'] ?? 1.0,
            ])->values(),
            'props' => collect($cat['props'] ?? [])->map(fn ($p, $id) => ['id' => $id, 'label' => $p['label'], 'surface' => $p['surface']])->values(),
            'motions' => collect($cat['motions'] ?? [])->map(fn ($m, $id) => ['id' => $id, 'label' => $m['label'], 'target' => (bool) $m['target']])->values(),
            'cameras' => collect($cat['cameras'] ?? [])->map(fn ($c, $id) => ['id' => $id, 'label' => $c['label']])->values(),
            'sfx' => collect($cat['sfx'] ?? [])->map(fn ($s, $id) => ['id' => $id, 'label' => $s['label']])->values(),
            'voices' => collect($cat['voices'] ?? [])->map(fn ($v) => ['key' => $v['key'], 'label' => $v['label'], 'engine' => $v['engine'], 'gender' => $v['gender'] ?? null])->values(),
            'narrator' => $cat['narrator'] ?? ['id' => 'narrator', 'label' => 'Narator', 'voice' => 'M2'],
        ];
    }
}
