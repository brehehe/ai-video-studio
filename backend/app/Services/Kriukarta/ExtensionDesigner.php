<?php

namespace App\Services\Kriukarta;

use App\Models\KkExtension;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Membuat aset ekstensi prosedural otomatis saat cerita membutuhkannya (mis. payung dengan
 * beberapa kondisi + lubang, permen). Semua varian memakai warna/garis aset asli dan disimpan
 * di storage privat; tidak ada properti acak pengganti aset yang tidak relevan.
 */
class ExtensionDesigner
{
    /** @return array<string,mixed> */
    public function prepare(string $teamId, string $narrative): array
    {
        $text = mb_strtolower($narrative);
        $families = [];
        if (preg_match('/\bpayung\w*/u', $text)) {
            $families[] = 'payung';
        }
        if (preg_match('/\bpermen\w*/u', $text)) {
            $families[] = 'permen';
        }
        if (! $families) {
            return ['families' => [], 'states' => [], 'missing' => []];
        }
        $outRoot = KriukartaPaths::privateRoot().'/extensions/'.$teamId;
        KriukartaPaths::ensureDir($outRoot);
        $result = ['families' => [], 'states' => [], 'missing' => []];
        $node = (string) config('kriukarta.node_bin', '/opt/node22/bin/node');
        $script = base_path('worker/extensions.cjs');
        foreach ($families as $family) {
            $dir = $outRoot.'/'.$family;
            $process = new Process([$node, $script, KriukartaPaths::assetRoot(), $outRoot, $family], base_path(), [
                'PATH' => '/opt/node22/bin:/usr/local/bin:/usr/bin:/bin',
                'HOME' => sys_get_temp_dir(),
                'LANG' => 'C.UTF-8',
            ]);
            $process->setTimeout(45);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('EXTENSION_GENERATE_FAILED:'.$family.':'.mb_substr(trim($process->getErrorOutput()), 0, 200));
            }
            $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
            $manifest = json_decode((string) end($lines), true);
            if (! is_array($manifest) || empty($manifest['states']) || ! is_array($manifest['states'])) {
                throw new RuntimeException('EXTENSION_MANIFEST_INVALID:'.$family);
            }
            $states = [];
            $defaultState = $family === 'payung' ? 'open_hole' : 'cluster';
            foreach ($manifest['states'] as $state => $abs) {
                if (! is_file($abs)) {
                    throw new RuntimeException('EXTENSION_FILE_MISSING:'.$family.':'.$state);
                }
                $rel = 'extensions/'.$teamId.'/'.$family.'/'.$state.'.png';
                $meta = [
                    'palette' => $family === 'payung' ? ['#87bf40', '#fff9eb', '#211c2c'] : ['#ef4937', '#ffcb34', '#18ada2'],
                    'source' => 'procedural-extension',
                    'base_asset' => $family === 'payung' ? '05_Properti/aksesori/payung-kecil.png' : null,
                    'label' => $this->label($family, $state),
                ];
                $row = KkExtension::query()->updateOrCreate(
                    ['team_id' => $teamId, 'family' => $family, 'state' => $state],
                    [
                        'slug' => 'ext/'.$family.'/'.$state,
                        'private_path' => $rel,
                        'format' => 'png',
                        'bytes' => filesize($abs) ?: 0,
                        'checksum' => hash_file('sha256', $abs) ?: '',
                        'meta' => $meta,
                    ],
                );
                $states[$state] = [
                    'state' => $state,
                    'path' => $rel,
                    'slug' => $row->slug,
                    'checksum' => $row->checksum,
                    'meta' => $meta,
                ];
            }
            $result['families'][] = $family;
            $result['states'][$family] = $states;
        }

        return $result;
    }

    private function label(string $family, string $state): string
    {
        return match ($family.'.'.$state) {
            'payung.closed' => 'Payung terlipat',
            'payung.opening' => 'Payung sedang dibuka',
            'payung.open' => 'Payung terbuka',
            'payung.open_hole' => 'Payung terbuka berlubang',
            'payung.leaking' => 'Payung berlubang menetes',
            'payung.closing' => 'Payung menutup',
            'permen.cluster' => 'Permen warna-warni',
            default => $family.' '.$state,
        };
    }

    /** @return array<string,KkExtension> */
    public function forTeam(string $teamId, string $family): array
    {
        return KkExtension::query()->where('team_id', $teamId)->where('family', $family)->get()->keyBy('state')->all();
    }
}
