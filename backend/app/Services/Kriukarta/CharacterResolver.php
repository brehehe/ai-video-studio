<?php

namespace App\Services\Kriukarta;

use Illuminate\Support\Str;

class CharacterResolver
{
    private AssetCatalog $catalog;
    /** @var array<int,array{slug:string,name:string,aliases:array<int,string>,kind:string}>|null */
    private ?array $profiles = null;

    public function __construct(?AssetCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? app(AssetCatalog::class);
    }

    public static function normalize(string $text): string
    {
        $n = mb_strtolower($text);

        return trim(preg_replace('/\s+/u', ' ', $n) ?? $n);
    }

    /** @return array<int,array{slug:string,name:string,aliases:array<int,string>,kind:string}> */
    public function profiles(): array
    {
        if ($this->profiles !== null) {
            return $this->profiles;
        }
        $extra = [
            'jebri-kilat' => ['jebri', 'jebri kilat', 'kilat'],
            'nala-nalar' => ['nala', 'nala nalar'],
            'bu-taktik' => ['bu taktik', 'taktik'],
            'cak-murdi' => ['cak murdi', 'cak murdi', 'cak'],
            'pak-wibowo' => ['pak wibowo', 'wibowo'],
            'bu-rumpi' => ['bu rumpi', 'rumpi'],
            'bang-bon' => ['bang bon', 'bon'],
            'mbah-slamet' => ['mbah slamet', 'slamet'],
            'mbah-sri' => ['mbah sri'],
            'pak-dedi' => ['pak dedi', 'dedi'],
            'bu-siti' => ['bu siti', 'siti'],
            'mas-bagas' => ['mas bagas', 'bagas'],
            'cici-cuan' => ['cici cuan', 'cici'],
            'ucup' => ['ucup'],
            'dinda' => ['dinda'],
            'pak-kumis' => ['pak kumis', 'kumis'],
            'bang-tarik' => ['bang tarik', 'tarik'],
            'mas-antar' => ['mas antar', 'antar'],
            'pak-roda' => ['pak roda', 'roda'],
            'mang-bakso' => ['mang bakso', 'mang bakso'],
            'bu-laris' => ['bu laris', 'laris'],
            'pak-baut' => ['pak baut', 'baut'],
            'bu-laila' => ['bu laila', 'laila'],
            'dokter-budi' => ['dokter budi', 'dokter'],
            'pak-juragan' => ['pak juragan', 'juragan'],
            'kasbon' => ['kasbon', 'si kucing', 'kucing oren'],
            'kukur' => ['kukur', 'ayam jago'],
            'cemong' => ['cemong'],
            'cipluk' => ['cipluk', 'bebek'],
            'kembul' => ['kembul', 'kambing'],
        ];
        $out = [];
        foreach ($this->catalog->actors() as $actor) {
            $slug = $actor['slug'];
            $aliases = $extra[$slug] ?? [$slug];
            $aliases[] = Str::lower($actor['name']);
            $aliases = array_values(array_unique(array_filter($aliases)));
            $out[$actor['id']] = ['slug' => $slug, 'name' => $actor['name'], 'aliases' => $aliases, 'kind' => $actor['kind']];
        }

        return $this->profiles = $out;
    }

    public function resolveName(string $label): ?int
    {
        $needle = self::normalize(ltrim(trim($label), '@'));
        if ($needle === '') {
            return null;
        }
        $best = null;
        $bestLen = 0;
        foreach ($this->profiles() as $id => $p) {
            foreach ($p['aliases'] as $alias) {
                if ($alias === $needle || $alias === str_replace(' ', '', $needle)) {
                    return $id;
                }
                if (str_contains($needle, $alias) && strlen($alias) > $bestLen) {
                    $best = $id;
                    $bestLen = strlen($alias);
                }
            }
        }

        return $best;
    }

    /** @return array<int,int> actor ids in order of first appearance */
    public function mentioned(string $text): array
    {
        $lower = mb_strtolower($text);
        $found = [];
        foreach ($this->profiles() as $id => $p) {
            if ($id === 25 && ! $this->isCatContext($lower)) {
                continue;
            }
            $hit = false;
            foreach ($p['aliases'] as $alias) {
                if ($alias === '') {
                    continue;
                }
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($alias, '/').'(?![\p{L}\p{N}])/u', $lower)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $found[] = $id;
            }
        }
        // function-based fallbacks for unnamed supporting characters
        if (! $found) {
            $rules = [
                '/\bibu\b.*\b(penjual|pasar|dagang)\b/u' => 20,
                '/\b(guru|bu guru)\b/u' => 22,
                '/\bdokter\b/u' => 23,
                '/\b(satpam|security)\b/u' => 15,
                '/\b(pedagang|penjual)\b.*\bbakso\b/u' => 19,
                '/\b(pengemudi|ojek|ojol)\b/u' => 18,
                '/\b(kurir|paket)\b/u' => 17,
                '/\b(ketua rt|pak rt)\b/u' => 4,
                '/\b(montir|bengkel)\b/u' => 21,
            ];
            foreach ($rules as $pattern => $id) {
                if (preg_match($pattern, $lower)) {
                    $found[] = $id;
                    break;
                }
            }
        }
        // stable order by first occurrence in text
        usort($found, function ($a, $b) use ($lower) {
            $pa = PHP_INT_MAX;
            foreach ($this->profiles()[$a]['aliases'] as $alias) {
                $pos = mb_strpos($lower, $alias);
                if ($pos !== false) {
                    $pa = min($pa, $pos);
                }
            }
            $pb = PHP_INT_MAX;
            foreach ($this->profiles()[$b]['aliases'] as $alias) {
                $pos = mb_strpos($lower, $alias);
                if ($pos !== false) {
                    $pb = min($pb, $pos);
                }
            }

            return $pa <=> $pb ?: $a <=> $b;
        });

        return array_values(array_unique($found));
    }

    private function isCatContext(string $lower): bool
    {
        $catWords = ['kucing', 'oren', 'menggondol', 'mengeong', 'mengendus', 'bungkus', 'makan', 'ekor', 'bulu', 'kasbon langsung', 'kasbon datang', 'kasbon muncul', 'kasbon melompat'];
        foreach ($catWords as $w) {
            if (str_contains($lower, $w)) {
                return true;
            }
        }
        if (preg_match('/\b(utang|hutang|pinjam|bayar|tagih|cicil|kembalian)\b/u', $lower)) {
            return false;
        }

        return true;
    }

    public function bestSupportForLabel(string $label): int
    {
        $id = $this->resolveName($label);
        if ($id !== null) {
            return $id;
        }
        $lower = mb_strtolower($label);
        $map = [
            'penjual' => 20, 'pedagang' => 20, 'guru' => 22, 'dokter' => 23, 'satpam' => 15,
            'ojek' => 18, 'kurir' => 17, 'ketua' => 4, 'montir' => 21, 'pemilik warung' => 6,
            'warung' => 6, 'nenek' => 8, 'kakek' => 7, 'anak' => 13, 'bocah' => 13,
        ];
        foreach ($map as $needle => $actor) {
            if (str_contains($lower, $needle)) {
                return $actor;
            }
        }

        return -1;
    }
}
