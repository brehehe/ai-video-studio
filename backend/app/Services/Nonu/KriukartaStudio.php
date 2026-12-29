<?php

namespace App\Services\Nonu;

use App\Models\Character;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Registry aset & karakter Kriukarta: impor 15 tokoh, latar 2D vektor, pemetaan suara,
 * dan komposer adegan (latar + potongan tokoh transparan) untuk pipeline NONU Studio.
 */
class KriukartaStudio
{
    private const GENDERS = [
        'KR01' => 'laki-laki', 'KR02' => 'perempuan', 'KR03' => 'perempuan', 'KR04' => 'laki-laki',
        'KR05' => 'laki-laki', 'KR06' => 'laki-laki', 'KR07' => 'perempuan', 'KR08' => 'laki-laki',
        'KR09' => 'perempuan', 'KR10' => 'laki-laki', 'KR11' => 'perempuan', 'KR12' => 'laki-laki',
        'KR13' => 'perempuan', 'KR14' => 'laki-laki', 'KR15' => 'perempuan',
    ];

    /** @return array<string,mixed> */
    public function source(): array
    {
        $path = rtrim((string) config('kriukarta.source'), '/').'/Data/Kriukarta.json';
        if (! is_file($path)) {
            throw new RuntimeException('Data Kriukarta tidak ditemukan di '.$path);
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    /** @return array<int,array<string,mixed>> */
    public function catalog(): array
    {
        $data = $this->source();
        $voices = (array) config('kriukarta.voices', []);
        $rows = [];
        foreach (($data['karakter'] ?? []) as $i => $c) {
            $code = (string) ($c['id'] ?? sprintf('KR%02d', $i + 1));
            $voice = (array) ($voices[$code] ?? []);
            $rows[] = [
                'code' => $code,
                'order' => $i + 1,
                'name' => (string) ($c['nama'] ?? ''),
                'real_name' => (string) ($c['nama_asli'] ?? ($c['nama'] ?? '')),
                'nickname' => (string) ($c['panggilan'] ?? ''),
                'age' => isset($c['usia_tahun']) ? (int) $c['usia_tahun'] : null,
                'gender' => self::GENDERS[$code] ?? 'laki-laki',
                'group' => (string) ($c['kelompok'] ?? ''),
                'role' => (string) ($c['peran'] ?? ''),
                'traits' => (string) ($c['watak'] ?? ''),
                'look' => (string) ($c['ciri_visual'] ?? ''),
                'gesture' => (string) ($c['gestur'] ?? ''),
                'voice_desc' => (string) ($c['suara'] ?? ''),
                'example' => (string) ($c['contoh'] ?? ''),
                'colors' => array_values((array) ($c['warna_acuan'] ?? [])),
                'source_asset' => rtrim((string) config('kriukarta.source'), '/').'/'.ltrim((string) ($c['aset'] ?? ''), '/'),
                'asset' => 'nonu/kriukarta/chars/'.basename((string) ($c['aset'] ?? $code.'.png')),
                'voice' => $this->voiceProfile($code, $voice),
            ];
        }

        return $rows;
    }

    /** @return array<string,mixed> */
    private function voiceProfile(string $code, array $voice): array
    {
        if (($voice['type'] ?? 'tts') === 'sfx') {
            return ['type' => 'sfx', 'provider' => 'studio', 'sounds' => array_values((array) ($voice['sounds'] ?? ['kring', 'meong'])), 'local_voice' => null];
        }

        return [
            'type' => 'tts',
            'provider' => 'elevenlabs',
            'model_id' => 'eleven_multilingual_v2',
            'language_code' => 'id',
            'voice_id' => $voice['eleven'] ?? null,
            'voice_name' => $voice['name'] ?? null,
            'settings' => [
                'stability' => (float) ($voice['stability'] ?? 0.50),
                'similarity_boost' => 0.75,
                'style' => 0.0,
                'speed' => (float) ($voice['speed'] ?? 1.0),
                'use_speaker_boost' => true,
            ],
            'local_voice' => $voice['local'] ?? null,
        ];
    }

    public function owner(): ?User
    {
        return User::query()->where('email', config('kriukarta.owner_email'))->first() ?? User::query()->orderBy('id')->first();
    }

    /** Impor/segarkan 15 tokoh + latar ke storage & database. @return array{characters:int,backgrounds:int} */
    public function install(): array
    {
        $owner = $this->owner();
        if (! $owner) {
            throw new RuntimeException('Belum ada pengguna pemilik untuk memasang Kriukarta.');
        }
        $charsDir = NonuStorage::abs(config('kriukarta.storage').'/chars');
        NonuStorage::ensureDir($charsDir);
        $existing = Character::query()->where('user_id', $owner->id)->where('is_saved', true)->get()
            ->keyBy(fn (Character $c) => (string) ($c->appearance['kriukarta']['code'] ?? ''));
        $count = 0;
        foreach ($this->catalog() as $row) {
            if (! is_file($row['source_asset'])) {
                continue;
            }
            $dest = NonuStorage::abs($row['asset']);
            if (! is_file($dest) || filesize($dest) !== filesize($row['source_asset'])) {
                NonuStorage::ensureDir(dirname($dest));
                copy($row['source_asset'], $dest);
            }
            $aliases = array_values(array_unique(array_filter([
                $row['code'], $row['nickname'], $row['real_name'],
                $row['real_name'] !== $row['name'] ? $row['name'] : null,
                preg_replace('/^Bu\s+/u', 'Ibu ', $row['name']),
            ])));
            $appearance = [
                'locked' => true,
                'visual_style' => (string) config('kriukarta.style'),
                'shirt' => ltrim((string) ($row['colors'][0] ?? 'F6C445'), '#'),
                'pants' => ltrim((string) ($row['colors'][2] ?? '2C3E5E'), '#'),
                'skin' => 'F3C89B',
                'colors' => $row['colors'],
                'readiness' => 'reference',
                'kriukarta' => [
                    'code' => $row['code'], 'order' => $row['order'], 'group' => $row['group'], 'role' => $row['role'],
                    'traits' => $row['traits'], 'look' => $row['look'], 'gesture' => $row['gesture'],
                    'voice_desc' => $row['voice_desc'], 'example' => $row['example'], 'nickname' => $row['nickname'],
                ],
                'voice_profile' => $row['voice'],
            ];
            $fields = [
                'user_id' => $owner->id,
                'name' => $row['name'],
                'age' => $row['age'],
                'gender' => $row['gender'],
                'style_type' => '2d_cartoon',
                'is_saved' => true,
                'asset_path' => $row['asset'],
                'voice_profile_id' => $row['voice']['local_voice'],
                'description' => mb_substr(trim($row['role'].'. '.$row['traits']), 0, 500),
                'aliases' => $aliases,
                'appearance' => $appearance,
                'prompt_dna' => $row['name'].' · Kriukarta 2D cartoon, '.$row['look'],
            ];
            $char = $existing->get($row['code']);
            if ($char) {
                $char->update($fields);
            } else {
                Character::query()->create($fields);
            }
            $count++;
        }
        $this->ensureBackgrounds();
        Cache::forget('kriukarta:catalog');
        Cache::forget('kriukarta:chars:'.$owner->id);

        return ['characters' => $count, 'backgrounds' => count($this->backgroundPaths())];
    }

    /** @return array<string,string> slug => absolute PNG path */
    public function backgroundPaths(): array
    {
        $dir = NonuStorage::abs(config('kriukarta.storage').'/bg');
        $out = [];
        foreach ((array) config('kriukarta.backgrounds', []) as $slug => $def) {
            $out[$slug] = $dir.'/'.$slug.'.png';
        }

        return $out;
    }

    /** Rasterisasi latar SVG → PNG 1920×1080 (ffmpeg librsvg, CPU, deterministik). */
    public function ensureBackgrounds(): void
    {
        $dir = NonuStorage::abs(config('kriukarta.storage').'/bg');
        NonuStorage::ensureDir($dir);
        foreach ((array) config('kriukarta.backgrounds', []) as $slug => $def) {
            $out = $dir.'/'.$slug.'.png';
            $svg = (string) ($def['svg'] ?? '');
            if (is_file($out) && is_file($svg) && filemtime($out) >= filemtime($svg) && filesize($out) > 5000) {
                continue;
            }
            if (! is_file($svg)) {
                throw new RuntimeException('Latar Kriukarta tidak ditemukan: '.$slug);
            }
            $process = new Process([
                (string) config('animation.ffmpeg', '/usr/bin/ffmpeg'), '-v', 'error', '-y',
                '-i', $svg, '-frames:v', '1', '-vf', 'scale=1920:1080', $out,
            ]);
            $process->setTimeout(120);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($out)) {
                throw new RuntimeException('Gagal merasterisasi latar '.$slug.': '.mb_substr(trim($process->getErrorOutput()), 0, 200));
            }
        }
    }

    public function backgroundRelative(string $slug): string
    {
        if (! array_key_exists($slug, (array) config('kriukarta.backgrounds', []))) {
            $slug = 'warung';
        }

        return config('kriukarta.storage').'/bg/'.$slug.'.png';
    }

    public function backgroundAbs(string $slug): string
    {
        $abs = NonuStorage::abs($this->backgroundRelative($slug));
        if (! is_file($abs)) {
            $this->ensureBackgrounds();
        }

        return $abs;
    }

    /** @return Collection<int,Character> */
    public function characters(User $user): Collection
    {
        return Character::query()->where('user_id', $user->id)->where('is_saved', true)->get()
            ->filter(fn (Character $c) => ! empty($c->appearance['kriukarta']['code']))
            ->sortBy(fn (Character $c) => (int) ($c->appearance['kriukarta']['order'] ?? 99))
            ->values();
    }

    /** @return array<string,Character> */
    public function charactersByCode(User $user): array
    {
        $out = [];
        foreach ($this->characters($user) as $c) {
            $out[(string) $c->appearance['kriukarta']['code']] = $c;
        }

        return $out;
    }

    /** @return array<string,mixed> */
    public function uiPayload(User $user): array
    {
        $user = $user->fresh();
        $chars = $this->characters($user);
        $byCode = [];
        foreach ($chars as $c) {
            $byCode[(string) $c->appearance['kriukarta']['code']] = $c;
        }
        $list = [];
        foreach ($this->catalog() as $row) {
            $char = $byCode[$row['code']] ?? null;
            $list[] = [
                'id' => $char?->id, 'code' => $row['code'], 'name' => $row['name'], 'role' => $row['role'],
                'group' => $row['group'], 'age' => $row['age'], 'gender' => $row['gender'],
                'asset_url' => $char ? '/nonu/characters/'.$char->id.'/asset' : null,
                'voice' => $row['voice']['type'] === 'sfx' ? 'SFX' : (string) ($row['voice']['voice_name'] ?? ''),
                'default' => in_array($row['code'], (array) config('kriukarta.default_cast', []), true),
            ];
        }

        return [
            'installed' => $chars->count() >= 15,
            'characters' => $list,
            'backgrounds' => array_keys((array) config('kriukarta.backgrounds', [])),
        ];
    }

    /**
     * Susun posisi potongan tokoh pada kanvas 16:9.
     *
     * @param  array<int,string>  $names
     * @return array<int,array{name:string,x:float,bottom:float,height:float,focus:array{x:float,y:float}}>
     */
    public function layout(array $names, string $ratio = '16:9', array $blocking = [], array $props = []): array
    {
        $names = array_values(array_unique(array_filter($names)));
        $count = count($names);
        if ($count === 0) {
            return [];
        }
        $names = array_slice($names, 0, 4);
        $count = count($names);
        $ratioScale = match ($ratio) {
            '9:16' => 0.62,
            '1:1' => 0.80,
            default => 1.0,
        };
        $xs = match ($count) {
            1 => [0.5],
            2 => [0.31, 0.69],
            3 => [0.18, 0.5, 0.82],
            default => [0.13, 0.37, 0.63, 0.87],
        };
        $bases = match ($count) {
            1 => [0.80],
            2 => [0.76],
            3 => [0.72],
            default => [0.67],
        };
        $depth = $count >= 3 ? [1.0, 0.93, 1.0] : array_fill(0, $count, 1.0);
        if ($count === 4) {
            $depth = [1.0, 0.92, 0.92, 1.0];
        }
        // Denah/blocking dari AI: posisi kiri/tengah/kanan & pose duduk/berdiri.
        $poseMap = [];
        $coordMap = [];
        $zones = ['kiri' => [], 'tengah' => [], 'kanan' => []];
        foreach ($blocking as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = (string) ($row['name'] ?? '');
            if (! in_array($name, $names, true)) {
                continue;
            }
            $pose = in_array($row['pose'] ?? '', ['duduk', 'berdiri'], true) ? (string) $row['pose'] : 'berdiri';
            $poseMap[$name] = $pose;
            if (isset($row['x']) && is_numeric($row['x'])) {
                $coordMap[$name]['x'] = max(0.04, min(0.96, (float) $row['x']));
            }
            if (isset($row['y']) && is_numeric($row['y'])) {
                $coordMap[$name]['y'] = max(0.15, min(0.99, (float) $row['y']));
            }
            $pos = (string) ($row['posisi'] ?? '');
            if (isset($zones[$pos]) && ! in_array($name, $zones[$pos], true)) {
                $zones[$pos][] = $name;
            }
        }
        $zoneRanges = ['kiri' => [0.11, 0.29], 'tengah' => [0.39, 0.61], 'kanan' => [0.71, 0.89]];
        $overrideX = [];
        foreach ($zones as $pos => $group) {
            $n = count($group);
            if ($n === 0) {
                continue;
            }
            [$lo, $hi] = $zoneRanges[$pos];
            if ($n === 1) {
                $overrideX[$group[0]] = ($lo + $hi) / 2;
            } else {
                foreach ($group as $k => $name) {
                    $overrideX[$name] = $lo + (($hi - $lo) * $k) / ($n - 1);
                }
            }
        }
        $meta = collect($this->catalog())->keyBy('name');
        $rows = [];
        foreach ($names as $i => $name) {
            $row = $meta->get($name);
            $adult = $bases[0] * $ratioScale * $depth[$i];
            $kind = 'adult';
            if (($row['code'] ?? '') === 'KR05') {
                $kind = 'pet';
            } elseif (($row['age'] ?? 0) < 15) {
                $kind = 'kid';
            }
            $height = match ($kind) {
                'pet' => $adult * 0.40,
                'kid' => $adult * 0.72,
                default => $adult,
            };
            $bottom = $count >= 3 && $i > 0 && $i < $count - 1 ? 0.045 : 0.02;
            $pose = $poseMap[$name] ?? 'berdiri';
            if ($pose === 'duduk' && $kind !== 'pet') {
                $height = min($height, ($kind === 'kid' ? 0.44 : 0.62) * $ratioScale);
            }
            if (isset($coordMap[$name]['y'])) {
                $bottom = max(0.0, min(0.72, 1.0 - (float) $coordMap[$name]['y']));
            }
            if ($pose === 'duduk') {
                $bottom = max(0.02, $bottom);
            }
            if ($bottom + $height > 0.985) {
                $height = max(0.16, 0.985 - $bottom);
            }
            $face = match ($kind) {
                'pet' => 0.40,
                'kid' => 0.20,
                default => 0.17,
            };
            $focusY = max(0.08, min(0.9, 1.0 - $bottom - $height + $height * $face));
            $x = $coordMap[$name]['x'] ?? $overrideX[$name] ?? $xs[$i];
            $rows[] = [
                'name' => $name,
                'x' => round($x, 3),
                'bottom' => $bottom,
                'height' => round($height, 3),
                'posture' => $pose,
                'focus' => ['x' => round($x, 3), 'y' => round($focusY, 3)],
            ];
        }

        return $rows;
    }

    /** Meja depan digambar bila properti meja/bangku/kursi diminta. */
    public function tableNeeded(array $layers, array $props = []): bool
    {
        foreach ($props as $prop) {
            $p = mb_strtolower(trim((string) $prop));
            if (in_array($p, ['meja', 'meja makan', 'meja warung', 'bangku', 'kursi', 'table', 'table_warung'], true)) {
                return true;
            }
        }

        return false;
    }

    /** Tempelkan potongan tokoh transparan di atas latar PNG → JPEG 1920×1080. */
    public function composite(string $backgroundAbs, array $layers, string $outAbs): void
    {
        $bg = @imagecreatefrompng($backgroundAbs);
        if (! $bg) {
            throw new RuntimeException('Latar tidak dapat dibaca.');
        }
        $W = imagesx($bg);
        $H = imagesy($bg);
        imagealphablending($bg, true);
        $characters = collect($this->catalog())->keyBy('name');
        foreach ($layers as $layer) {
            $name = (string) ($layer['name'] ?? '');
            $row = $characters->get($name);
            if (! $row) {
                continue;
            }
            $abs = NonuStorage::abs($row['asset']);
            if (! is_file($abs)) {
                continue;
            }
            $src = @imagecreatefrompng($abs);
            if (! $src) {
                continue;
            }
            $tw = (int) round(((float) $layer['height'] * $H) * (imagesx($src) / max(1, imagesy($src))));
            $th = (int) round((float) $layer['height'] * $H);
            $left = (int) round((float) $layer['x'] * $W - $tw / 2);
            $top = (int) round($H - (float) $layer['bottom'] * $H - $th);
            // Bayangan lembut di kaki tokoh.
            $shadow = imagecolorallocatealpha($bg, 45, 28, 16, 92);
            imagefilledellipse($bg, (int) round((float) $layer['x'] * $W), (int) round($H - (float) $layer['bottom'] * $H - $H * 0.012), (int) round($tw * 0.82), (int) round($H * 0.042), $shadow);
            imagecopyresampled($bg, $src, $left, $top, 0, 0, $tw, $th, imagesx($src), imagesy($src));
            imagedestroy($src);
        }
        NonuStorage::ensureDir(dirname($outAbs));
        $ok = imagejpeg($bg, $outAbs, 92);
        imagedestroy($bg);
        if (! $ok) {
            throw new RuntimeException('Gagal menyimpan gambar adegan.');
        }
    }
}
