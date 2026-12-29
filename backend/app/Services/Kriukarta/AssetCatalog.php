<?php

namespace App\Services\Kriukarta;

use App\Models\KkAsset;
use App\Models\KkCatalog;
use App\Models\KkCharacter;
use App\Support\KriukartaContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class AssetCatalog
{
    private ?array $rigMemo = null;
    private ?array $manifestMemo = null;
    private ?array $propsMemo = null;
    private ?array $rolesMemo = null;

    public function rigInfo(): array
    {
        if ($this->rigMemo !== null) {
            return $this->rigMemo;
        }
        $root = KriukartaPaths::assetRoot();
        $process = new Process([config('kriukarta.node_bin'), base_path('worker/catalog-info.cjs')], null, [
            'KRIUKARTA_ASSET_ROOT' => $root,
        ]);
        $process->setTimeout(30);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('RIG_INFO_FAILED');
        }
        $data = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        return $this->rigMemo = $data;
    }

    public function manifest(): array
    {
        if ($this->manifestMemo !== null) {
            return $this->manifestMemo;
        }
        $path = KriukartaPaths::assetRoot().'/manifest.json';
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! isset($data['isi']) || ! is_array($data['isi'])) {
            throw new RuntimeException('MANIFEST_INVALID');
        }

        return $this->manifestMemo = $data;
    }

    /** @return array<int,array<string,string>> */
    public function roles(): array
    {
        if ($this->rolesMemo !== null) {
            return $this->rolesMemo;
        }
        $data = json_decode((string) file_get_contents(resource_path('kriukarta/peran.json')), true, 512, JSON_THROW_ON_ERROR);

        return $this->rolesMemo = $data;
    }

    public function roleByActorId(int $id): ?array
    {
        foreach ($this->roles() as $role) {
            if ((int) $role['id'] === $id) {
                return $role;
            }
        }

        return null;
    }

    public function roleBySlug(string $slug): ?array
    {
        foreach ($this->roles() as $role) {
            if ($role['role'] === $slug) {
                return $role;
            }
        }

        return null;
    }

    public function actors(): array
    {
        $rig = $this->rigInfo();
        $out = [];
        foreach ($rig['people'] as $i => $p) {
            $out[$i] = ['id' => $i, 'slug' => Str::slug($p[0]), 'name' => $p[0], 'kind' => 'human'];
        }
        foreach ($rig['animals'] as $i => $a) {
            $out[25 + $i] = ['id' => 25 + $i, 'slug' => Str::slug($a[0]), 'name' => $a[0], 'kind' => 'pet'];
        }

        return $out;
    }

    public function actorIdBySlug(string $slug): ?int
    {
        foreach ($this->actors() as $actor) {
            if ($actor['slug'] === $slug) {
                return $actor['id'];
            }
        }

        return null;
    }

    public function props(): array
    {
        if ($this->propsMemo !== null) {
            return $this->propsMemo;
        }
        $path = KriukartaPaths::assetPath('05_Properti/daftar.json');
        $rows = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $map = [];
        foreach ($rows as $row) {
            $map[$row['kategori'].'/'.$row['nama']] = $row['file'];
        }

        return $this->propsMemo = $map;
    }

    public function locations(): array
    {
        $rows = json_decode((string) file_get_contents(KriukartaPaths::assetPath('04_Latar/lokasi.json')), true, 512, JSON_THROW_ON_ERROR);

        return array_map(fn ($r) => ['id' => $r['id'], 'hint' => $r['hint'] ?? ''], $rows);
    }

    public function weathers(): array
    {
        return ['pagi', 'siang', 'sore', 'malam', 'mendung', 'hujan'];
    }

    public function effects(): array
    {
        $rows = json_decode((string) file_get_contents(KriukartaPaths::assetPath('06_Efek/daftar.json')), true, 512, JSON_THROW_ON_ERROR);

        return array_map(fn ($r) => $r['nama'], $rows);
    }

    public function cameras(): array
    {
        $data = json_decode((string) file_get_contents(KriukartaPaths::assetPath('09_Produksi/Kamera.json')), true, 512, JSON_THROW_ON_ERROR);

        return array_map(fn ($c) => $c['nama'], $data['preset']);
    }

    public function cameraPreset(string $name): array
    {
        $data = json_decode((string) file_get_contents(KriukartaPaths::assetPath('09_Produksi/Kamera.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($data['preset'] as $preset) {
            if ($preset['nama'] === $name) {
                return $preset;
            }
        }

        return $data['preset'][0];
    }

    public function audioRows(): array
    {
        return json_decode((string) file_get_contents(KriukartaPaths::assetPath('07_Audio/daftar.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string,string> name => relative file */
    public function sounds(): array
    {
        $map = [];
        foreach ($this->audioRows() as $row) {
            if (($row['kategori'] ?? '') === 'Episode') {
                continue;
            }
            $map[$row['nama']] = $row['file'];
        }

        return $map;
    }

    public function audioRow(string $name): ?array
    {
        foreach ($this->audioRows() as $row) {
            if ($row['nama'] === $name) {
                return $row;
            }
        }

        return null;
    }

    /** @return array<int,string> */
    public function propertyCandidates(string $text): array
    {
        $t = Str::lower($text);
        $synonyms = [
            'hp' => ['ponsel', 'elektronik/ponsel'],
            'telepon' => ['ponsel', 'elektronik/ponsel'],
            'payung' => ['payung', 'aksesori/payung'],
            'tas' => ['tas', 'aksesori/tas-pasar'],
            'kerupuk' => ['kerupuk', 'dagangan/kerupuk'],
            'beras' => ['beras', 'dagangan/beras'],
            'kopi' => ['kopi', 'sajian/kopi-hitam'],
            'gula' => ['gula', 'dagangan/gula'],
            'uang' => ['uang', 'uang/dua-ribu'],
            'meja' => ['meja', 'perabot/meja-kasir'],
            'kursi' => ['kursi', 'perabot/kursi-kayu'],
            'tikar' => ['tikar', 'perabot/tikar'],
            'sepeda' => ['sepeda', 'kendaraan/sepeda'],
            'motor' => ['motor', 'kendaraan/motor'],
            'kunci' => ['kunci', 'perkakas/kunci'],
            'pintu' => ['pintu', 'perabot/pintu'],
            'buku' => ['buku', 'dokumen/buku'],
            'nota' => ['nota', 'dokumen/nota'],
            'bakso' => ['bakso', 'sajian/bakso'],
            'rokok' => ['rokok', 'dagangan/rokok'],
            'permen' => ['permen', 'ext/permen'],
        ];
        $picked = [];
        foreach ($synonyms as $needle => $entries) {
            if (str_contains($t, $needle)) {
                foreach ($entries as $e) {
                    if ($e === 'ext/permen') {
                        $picked['ext/permen'] = 'ext/permen';
                        continue;
                    }
                    foreach ($this->props() as $key => $base) {
                        if (str_contains($key, $e)) {
                            $picked[$key] = $key;
                            break 2;
                        }
                    }
                }
            }
        }
        return array_slice(array_values($picked), 0, 12);
    }

    /** @return array<int,string> kata benda yang disebut naskah tetapi tidak ada di katalog/ekstensi */
    public function missingPropertyHints(string $text): array
    {
        $t = Str::lower($text);
        $props = $this->props();
        $missing = [];
        $checks = [
            'tikar' => 'perabot/tikar',
            'payung' => null,
            'permen' => null,
            'sepeda' => 'kendaraan/sepeda',
            'motor' => 'kendaraan/motor',
            'kunci' => 'perkakas/kunci',
            'nota' => 'dokumen/nota',
            'rokok' => 'dagangan/rokok',
        ];
        foreach ($checks as $word => $target) {
            if (! preg_match('/\b'.$word.'\w*/u', $t)) {
                continue;
            }
            if ($target === null) {
                continue;
            }
            $found = false;
            foreach (array_keys($props) as $key) {
                if (str_contains($key, $target)) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $missing[] = $word;
            }
        }

        return array_values(array_unique($missing));
    }

    public function import(): array
    {
        $teamId = KriukartaContext::teamId();
        $root = KriukartaPaths::assetRoot();
        $manifest = $this->manifest();
        $manifestHash = hash_file('sha256', $root.'/manifest.json');
        $rigHash = hash_file('sha256', $root.'/10_Studio/rig.js');
        $fingerprint = hash('sha256', $manifestHash.'|'.$rigHash.'|'.config('kriukarta.catalog_version'));

        $catalog = KkCatalog::query()->firstOrCreate(
            ['team_id' => $teamId, 'version' => (string) config('kriukarta.catalog_version')],
            ['fingerprint' => $fingerprint, 'manifest_hash' => $manifestHash],
        );
        if ($catalog->fingerprint !== $fingerprint || $catalog->manifest_hash !== $manifestHash) {
            $catalog->forceFill(['fingerprint' => $fingerprint, 'manifest_hash' => $manifestHash])->save();
        }

        $now = now();
        $rows = [];
        $processed = 0;
        foreach ($manifest['isi'] as $entry) {
            $relative = $entry['file'];
            $abs = $root.'/'.$relative;
            if (! is_file($abs)) {
                throw new RuntimeException('ASSET_MISSING:'.$relative);
            }
            [$kind, $logical, $variant] = $this->classify($relative);
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'team_id' => $teamId,
                'catalog_id' => $catalog->id,
                'kind' => $kind,
                'logical_id' => $logical,
                'variant' => $variant,
                'relative_path' => $relative,
                'bytes' => (int) filesize($abs),
                'checksum' => hash_file('sha256', $abs) ?: '',
                'meta' => json_encode(['manifest_bytes' => (int) $entry['bytes']]),
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($rows) >= 400) {
                $this->upsertAssets($rows);
                $processed += count($rows);
                $rows = [];
            }
        }
        // manifest.json itself is the 6974th file
        $rows[] = [
            'id' => (string) Str::uuid7(),
            'team_id' => $teamId,
            'catalog_id' => $catalog->id,
            'kind' => 'manifest',
            'logical_id' => 'manifest',
            'variant' => 'json',
            'relative_path' => 'manifest.json',
            'bytes' => (int) filesize($root.'/manifest.json'),
            'checksum' => $manifestHash,
            'meta' => json_encode(['entries' => count($manifest['isi'])]),
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $this->upsertAssets($rows);
        $processed += count($rows);

        $this->importCharacters($teamId, $catalog->id);

        return [
            'catalog_id' => $catalog->id,
            'version' => $catalog->version,
            'fingerprint' => $fingerprint,
            'manifest_hash' => $manifestHash,
            'assets' => $processed,
            'characters' => KkCharacter::query()->where('catalog_id', $catalog->id)->count(),
        ];
    }

    private function upsertAssets(array $rows): void
    {
        DB::table('kk_assets')->upsert(
            $rows,
            ['catalog_id', 'relative_path'],
            ['kind', 'logical_id', 'variant', 'bytes', 'checksum', 'meta', 'active', 'updated_at'],
        );
    }

    private function importCharacters(string $teamId, string $catalogId): void
    {
        $rig = $this->rigInfo();
        $roles = collect($this->roles())->keyBy('id');
        $now = now();
        $rows = [];
        foreach ($rig['people'] as $i => $p) {
            $slug = Str::slug($p[0]);
            $dir = $this->assetRoot().'/02_Warga/'.$slug;
            $meta = is_file($dir.'/karakter.json') ? json_decode((string) file_get_contents($dir.'/karakter.json'), true) : [];
            $role = $roles->get($i);
            $profile = [
                'id' => $i,
                'slug' => $slug,
                'name' => $p[0],
                'age' => $p[1],
                'job' => $p[2],
                'style' => $p[3],
                'dress' => $p[4],
                'colors' => ['#'.$p[5], '#'.$p[6], '#'.$p[7]],
                'brief' => $p[8],
                'line' => $p[9],
                'role_slug' => $role['role'] ?? $slug,
                'gender' => $role['gender'] ?? ($p[7] === 1 ? 'male' : 'female'),
                'meta' => $meta,
                'assets' => ['main' => '02_Warga/'.$slug.'/utama.png', 'svg' => '02_Warga/'.$slug.'/utama.svg'],
            ];
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'team_id' => $teamId,
                'catalog_id' => $catalogId,
                'slug' => $slug,
                'source_index' => $i,
                'kind' => 'human',
                'profile' => json_encode($profile),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach ($rig['animals'] as $i => $a) {
            $slug = Str::slug($a[0]);
            $idx = 25 + $i;
            $profile = [
                'id' => $idx,
                'slug' => $slug,
                'name' => $a[0],
                'kind' => 'pet',
                'species' => $a[1],
                'color' => '#'.$a[2],
                'brief' => $a[3],
                'pet_index' => $i,
                'role_slug' => $slug,
                'assets' => ['main' => '03_Satwa/'.$slug.'/utama.png'],
            ];
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'team_id' => $teamId,
                'catalog_id' => $catalogId,
                'slug' => $slug,
                'source_index' => $idx,
                'kind' => 'pet',
                'profile' => json_encode($profile),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('kk_characters')->upsert($rows, ['catalog_id', 'slug'], ['source_index', 'kind', 'profile', 'updated_at']);
    }

    private function classify(string $relative): array
    {
        $ext = pathinfo($relative, PATHINFO_EXTENSION);
        $parts = explode('/', $relative);
        $top = $parts[0];
        if ($top === 'manifest.json') {
            return ['manifest', 'manifest', 'json'];
        }
        if ($top === '01_Identitas') {
            $name = pathinfo(implode('/', array_slice($parts, 1)), PATHINFO_FILENAME);

            return ['identity', $name, $ext];
        }
        if ($top === '02_Warga' || $top === '03_Satwa') {
            $group = $top === '02_Warga' ? 'character' : 'pet';
            $slug = $parts[1] ?? '';
            if (count($parts) === 3) {
                $base = pathinfo($parts[2], PATHINFO_FILENAME);
                if ($ext === 'json') {
                    return [$group.'_meta', $slug.'/'.$base, $ext];
                }

                return [$group.'_main', $slug, $ext];
            }
            $sub = $parts[2] ?? '';
            $base = pathinfo($parts[3] ?? '', PATHINFO_FILENAME);

            return [$group.'_'.$sub, $slug.'/'.$base, $ext];
        }
        if ($top === '04_Latar') {
            if (count($parts) === 2) {
                return ['background_index', 'lokasi', $ext];
            }

            return ['background', $parts[1].'/'.pathinfo($parts[2], PATHINFO_FILENAME), $ext];
        }
        if ($top === '05_Properti') {
            if (count($parts) === 2) {
                return ['property_index', 'daftar', $ext];
            }

            return ['property', $parts[1].'/'.pathinfo($parts[2], PATHINFO_FILENAME), $ext];
        }
        if ($top === '06_Efek') {
            if (count($parts) === 2) {
                return ['effect_index', 'daftar', $ext];
            }

            return ['effect', $parts[1].'/'.pathinfo($parts[2], PATHINFO_FILENAME), $ext];
        }
        if ($top === '07_Audio') {
            if (count($parts) === 2) {
                return ['audio_index', pathinfo($parts[1], PATHINFO_FILENAME), $ext];
            }

            return ['audio', $parts[1].'/'.pathinfo($parts[2], PATHINFO_FILENAME), $ext];
        }
        if ($top === '08_Gerak') {
            $sub = $parts[1] ?? '';
            $logical = implode('/', array_map(fn ($p) => pathinfo($p, PATHINFO_FILENAME), array_slice($parts, 1)));

            return ['motion_'.$sub, $logical, $ext];
        }
        if ($top === '09_Produksi') {
            return ['production', pathinfo(implode('/', array_slice($parts, 1)), PATHINFO_FILENAME), $ext];
        }
        if ($top === '10_Studio') {
            return ['studio', pathinfo(implode('/', array_slice($parts, 1)), PATHINFO_FILENAME), $ext];
        }

        return ['doc', pathinfo($relative, PATHINFO_FILENAME), $ext];
    }

    public function assetRoot(): string
    {
        return KriukartaPaths::assetRoot();
    }

    public function activeCatalog(?string $teamId = null): ?KkCatalog
    {
        $teamId ??= KriukartaContext::teamId();

        return KkCatalog::query()->where('team_id', $teamId)->orderByDesc('created_at')->first();
    }

    public function summary(?string $teamId = null): array
    {
        $teamId ??= KriukartaContext::teamId();
        $catalog = $this->activeCatalog($teamId);
        if (! $catalog) {
            return ['catalog' => null, 'counts' => []];
        }
        $counts = KkAsset::query()->where('catalog_id', $catalog->id)->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind')->all();

        return [
            'catalog' => ['id' => $catalog->id, 'version' => $catalog->version, 'fingerprint' => $catalog->fingerprint, 'manifest_hash' => $catalog->manifest_hash],
            'counts' => $counts + ['total' => KkAsset::query()->where('catalog_id', $catalog->id)->count()],
            'characters' => KkCharacter::query()->where('catalog_id', $catalog->id)->count(),
            'logical' => [
                'people' => KkCharacter::query()->where('catalog_id', $catalog->id)->where('kind', 'human')->count(),
                'pets' => KkCharacter::query()->where('catalog_id', $catalog->id)->where('kind', 'pet')->count(),
                'props' => KkAsset::query()->where('catalog_id', $catalog->id)->where('kind', 'property')->where('variant', 'png')->count(),
                'effects' => KkAsset::query()->where('catalog_id', $catalog->id)->where('kind', 'effect')->where('variant', 'png')->count(),
                'locations' => count($this->locations()),
                'weathers' => count($this->weathers()),
                'backgrounds' => KkAsset::query()->where('catalog_id', $catalog->id)->where('kind', 'background')->count(),
            ],
        ];
    }

    public function check(): array
    {
        $root = KriukartaPaths::assetRoot();
        $manifest = $this->manifest();
        $rig = $this->rigInfo();
        $manifestHash = hash_file('sha256', $root.'/manifest.json');
        $rigHash = hash_file('sha256', $root.'/10_Studio/rig.js');
        $errors = [];
        $missing = 0;
        $sizeMismatch = 0;
        foreach ($manifest['isi'] as $entry) {
            $path = $root.'/'.$entry['file'];
            if (! is_file($path)) {
                $missing++;
                if (count($errors) < 10) {
                    $errors[] = 'missing:'.$entry['file'];
                }
                continue;
            }
            if ((int) filesize($path) !== (int) $entry['bytes']) {
                $sizeMismatch++;
                if (count($errors) < 10) {
                    $errors[] = 'size:'.$entry['file'];
                }
            }
        }
        $props = $this->props();
        $fx = $this->effects();
        $sounds = $this->sounds();
        $locations = $this->locations();
        $weathers = $this->weathers();
        $resolvedProps = 0;
        foreach ($props as $base) {
            foreach (['png', 'svg'] as $ext) {
                if (is_file($root.'/'.$base.'.'.$ext)) {
                    $resolvedProps++;
                } else {
                    $errors[] = 'prop_missing:'.$base.'.'.$ext;
                }
            }
        }
        $resolvedFx = 0;
        foreach (KriukartaPaths::assetPath('06_Efek/daftar.json') ? json_decode((string) file_get_contents(KriukartaPaths::assetPath('06_Efek/daftar.json')), true) : [] as $row) {
            foreach (['png', 'svg'] as $ext) {
                if (is_file($root.'/'.$row['file'].'.'.$ext)) {
                    $resolvedFx++;
                } else {
                    $errors[] = 'fx_missing:'.$row['file'].'.'.$ext;
                }
            }
        }
        foreach ($this->audioRows() as $row) {
            if (! is_file($root.'/'.$row['file'])) {
                $errors[] = 'audio_missing:'.$row['file'];
            }
        }
        $webp = 0;
        foreach ($manifest['isi'] as $entry) {
            if (str_starts_with($entry['file'], '08_Gerak/WebP/') && str_ends_with($entry['file'], '.webp')) {
                $webp++;
            }
        }
        $checks = [
            'manifest_entries' => ['expected' => 6973, 'actual' => count($manifest['isi']), 'ok' => count($manifest['isi']) === 6973],
            'files_total' => ['expected' => 6974, 'actual' => count($manifest['isi']) + 1, 'ok' => count($manifest['isi']) + 1 === 6974],
            'manifest_hash' => ['expected' => config('kriukarta.manifest_hash'), 'actual' => $manifestHash, 'ok' => $manifestHash === config('kriukarta.manifest_hash')],
            'rig_hash' => ['expected' => config('kriukarta.rig_hash'), 'actual' => $rigHash, 'ok' => $rigHash === config('kriukarta.rig_hash')],
            'missing_files' => ['expected' => 0, 'actual' => $missing, 'ok' => $missing === 0],
            'size_mismatch' => ['expected' => 0, 'actual' => $sizeMismatch, 'ok' => $sizeMismatch === 0],
            'people' => ['expected' => 25, 'actual' => count($rig['people']), 'ok' => count($rig['people']) === 25],
            'pets' => ['expected' => 5, 'actual' => count($rig['animals']), 'ok' => count($rig['animals']) === 5],
            'motions' => ['expected' => 40, 'actual' => count($rig['motions']), 'ok' => count($rig['motions']) === 40],
            'mouths' => ['expected' => 12, 'actual' => count($rig['mouths']), 'ok' => count($rig['mouths']) === 12],
            'views' => ['expected' => 8, 'actual' => count($rig['views']), 'ok' => count($rig['views']) === 8],
            'wear' => ['expected' => 8, 'actual' => count($rig['wear']), 'ok' => count($rig['wear']) === 8],
            'emotions' => ['expected' => 24, 'actual' => count($rig['emotions']), 'ok' => count($rig['emotions']) === 24],
            'webp_motion' => ['expected' => 190, 'actual' => $webp, 'ok' => $webp === 190],
            'backgrounds' => ['expected' => 324, 'actual' => count($locations) * count($weathers), 'ok' => count($locations) === 54 && count($weathers) === 6],
            'properties' => ['expected' => 350, 'actual' => count($props), 'ok' => count($props) === 350 && $resolvedProps === 700],
            'effects' => ['expected' => 50, 'actual' => count($fx), 'ok' => count($fx) === 50 && $resolvedFx === 100],
            'audio_non_episode' => ['expected' => 200, 'actual' => count($sounds), 'ok' => count($sounds) === 200],
        ];
        $ok = true;
        foreach ($checks as $c) {
            $ok = $ok && $c['ok'];
        }

        return ['ok' => $ok, 'checks' => $checks, 'errors' => array_slice($errors, 0, 30), 'checked_at' => now()->toIso8601String()];
    }
}
