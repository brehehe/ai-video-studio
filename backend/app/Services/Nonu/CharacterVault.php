<?php

namespace App\Services\Nonu;

use App\Models\Character;
use App\Models\User;
use App\Services\Animation\AnimationStorage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CharacterVault
{
    public function library(User $user, bool $withDrafts = false): array
    {
        $q = Character::query()->where(function ($q) use ($user, $withDrafts): void {
            $q->where(function ($q2) use ($user): void {
                $q2->where('is_saved', true)->where(function ($q3) use ($user): void {
                    $q3->whereNull('user_id')->orWhere('user_id', $user->id);
                });
            });
            if ($withDrafts) {
                $q->orWhere(function ($q2) use ($user): void {
                    $q2->where('user_id', $user->id)->where('is_saved', false);
                });
            }
        })->orderByDesc('is_saved')->orderBy('name');

        return $q->get()->map(fn (Character $c) => $this->payload($c, $user))->values()->all();
    }

    public static function normalizeName(string $name): string
    {
        $n = mb_strtolower(trim($name));
        $n = ltrim($n, '@');
        $n = preg_replace('/[^\p{L}\p{N}\s]/u', '', $n) ?? $n;

        return trim(preg_replace('/\s+/u', ' ', $n) ?? $n);
    }

    public function findLibraryMatch(User $user, string $name): ?Character
    {
        $needle = self::normalizeName($name);
        if ($needle === '') {
            return null;
        }
        $saved = Character::query()->where('is_saved', true)
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))->get();
        foreach ($saved as $c) {
            $names = array_merge([$c->name], is_array($c->aliases) ? $c->aliases : []);
            foreach ($names as $alias) {
                $a = self::normalizeName((string) $alias);
                if ($a !== '' && ($a === $needle || str_replace(' ', '', $a) === str_replace(' ', '', $needle))) {
                    return $c;
                }
            }
        }

        return null;
    }

    /**
     * Resolve daftar karakter input proyek: {id} untuk pustaka atau {name, age, ...} untuk baru/alias.
     *
     * @return Character[]
     */
    public function resolveForProject(User $user, array $inputs, string $projectStyle, bool $saveNew = false): array
    {
        $out = [];
        foreach ($inputs as $i => $input) {
            if (! is_array($input)) {
                continue;
            }
            if (! empty($input['id'])) {
                $c = Character::query()->find((string) $input['id']);
                if (! $c || ($c->user_id !== null && (int) $c->user_id !== (int) $user->id)) {
                    throw ValidationException::withMessages(["characters.$i" => 'Karakter pustaka tidak ditemukan.']);
                }
                if (! $c->is_saved && (int) $c->user_id !== (int) $user->id) {
                    throw ValidationException::withMessages(["characters.$i" => 'Karakter tidak dapat diakses.']);
                }
                $out[] = $c;

                continue;
            }
            $name = trim((string) ($input['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $saved = $this->findLibraryMatch($user, $name);
            if ($saved) {
                $out[] = $saved;

                continue;
            }
            $out[] = $this->createDraft($user, [
                'name' => $name,
                'age' => $input['age'] ?? null,
                'gender' => $input['gender'] ?? null,
                'description' => $input['description'] ?? null,
                'voice_profile_id' => $input['voice_profile_id'] ?? null,
            ], $projectStyle, $saveNew || ! empty($input['save']));
        }
        // dedup berdasarkan id
        $seen = [];
        $unique = [];
        foreach ($out as $c) {
            if (! isset($seen[$c->id])) {
                $seen[$c->id] = true;
                $unique[] = $c;
            }
        }

        return $unique;
    }

    public function createDraft(User $user, array $data, string $style, bool $save = false, bool $variant = false): Character
    {
        $style = in_array($style, NonuScriptParser::STYLES, true) ? $style : '3d_cartoon';
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Nama karakter wajib diisi.']);
        }
        $age = isset($data['age']) && $data['age'] !== '' ? max(1, min(120, (int) $data['age'])) : null;
        $description = trim((string) ($data['description'] ?? ''));
        $gender = NonuVoiceMapper::detectGender($name, $description, $data['gender'] ?? null);
        $vm = NonuVoiceMapper::map($age ?? 30, $gender, $name, $description, isset($data['voice_profile_id']) && NonuVoiceMapper::isVoice($data['voice_profile_id']) ? (string) $data['voice_profile_id'] : null);
        $appearance = $this->generateAppearance($name, $age ?? 30, $gender, $style, $description);
        $appearance['voice'] = $vm['voice'];
        $appearance['pitch'] = $vm['pitch'];
        $appearance['speed'] = $vm['speed'];
        $descriptionLine = $age !== null ? "{$age} tahun" : 'usia tidak disebut';
        $promptDna = sprintf('%s, %s, %s, gaya %s. %s. Wajah/kulit %s, rambut %s %s, baju %s, bawahan %s%s. Suara %s (%s), pitch %.2f, laju %.2f.',
            $name, $descriptionLine, $gender, $style === 'human_realistic' ? 'manusia semi-realistis' : ($style === '2d_cartoon' ? 'kartun 2D' : 'kartun 3D'),
            $description !== '' ? $description : 'Karakter orisinal NONU Studio',
            $appearance['skin'] ?? 'krem',
            $appearance['hair'], $appearance['hair_color'],
            $appearance['shirt'], $appearance['pants'],
            ! empty($appearance['apron']) ? ', celemek '.$appearance['apron'] : (! empty($appearance['face']) ? ', ciri '.$appearance['face'] : ''),
            $vm['voice'], $vm['reason'], $vm['pitch'], $vm['speed']);

        $aliases = array_values(array_unique(array_filter([
            self::normalizeName($name),
            '@'.Str::slug($name, ''),
            Str::slug($name, ''),
            Str::slug($name, ' '),
        ], fn ($x) => $x !== '')));

        // hindari duplikat draf pengguna yang belum tersimpan dengan nama sama
        $existing = Character::query()->where('user_id', $user->id)->where('is_saved', false)->get()
            ->first(fn (Character $c) => self::normalizeName($c->name) === self::normalizeName($name));
        if ($existing && ! $variant && empty($existing->appearance['locked'])) {
            $existing->update([
                'age' => $age, 'gender' => $gender, 'style_type' => $style,
                'voice_profile_id' => $vm['voice'], 'prompt_dna' => $promptDna,
                'description' => $description ?: $existing->description, 'aliases' => $aliases,
                'appearance' => $appearance, 'is_saved' => $save || $existing->is_saved,
            ]);
            if (! $existing->asset_path || ! Storage::disk(AnimationStorage::disk())->exists($existing->asset_path)) {
                $this->writeSheet($existing);
            }

            return $existing->fresh();
        }

        $c = Character::query()->create([
            'user_id' => $user->id, 'name' => $name, 'age' => $age, 'gender' => $gender,
            'style_type' => $style, 'is_saved' => $save, 'voice_profile_id' => $vm['voice'],
            'prompt_dna' => $promptDna, 'description' => $description ?: null,
            'aliases' => $aliases, 'appearance' => $appearance,
        ]);
        $this->writeSheet($c);

        return $c->fresh();
    }

    public function generateAppearance(string $name, int $age, string $gender, string $style, string $description = ''): array
    {
        $h = abs((int) crc32(mb_strtolower($name.'|'.$style)));
        $cartoonShirts = ['2F72B8', 'D95B37', '3F8F6B', 'E0A23A', '8A56B0', 'C94F78', '2F8F83', 'B85C2E'];
        $humanShirts = ['4A6B8A', '8C5A4A', '556B52', '7A5C7E', 'B08A5A', '43596B', '6B4F55', '4E6E70'];
        $cartoonPants = ['2C3E5E', '343B4A', '4A3B33', '2E4A46'];
        $humanPants = ['2E3440', '3A3A42', '4A4038', '2C3A44'];
        $skins = ['F1C9A5', 'E3B088', 'C98E63', 'A96F4B', '8C5A3C'];
        $hairs = ['pendek', 'jambul', 'kuncir', 'sanggul', 'cepak'];
        $hairColors = ['231C1B', '2A201D', '35261F', '1E1A18', '4A3526'];
        $shirts = $style === 'human_realistic' ? $humanShirts : $cartoonShirts;
        $pants = $style === 'human_realistic' ? $humanPants : $cartoonPants;
        $hair = $hairs[$h % count($hairs)];
        if ($style === 'human_realistic') {
            $hair = ($h % 4 === 0) ? 'kuncir' : 'pendek';
        }
        $face = '';
        $low = mb_strtolower($name.' '.$description);
        if (str_contains($low, 'kacamata') || str_contains($low, 'guru')) {
            $face = 'kacamata';
        } elseif (str_contains($low, 'kumis') || str_contains($low, 'penjual') || str_contains($low, 'bakso') || str_contains($low, 'bapak')) {
            $face = 'kumis';
        } elseif ($h % 11 === 0) {
            $face = 'kacamata';
        }
        $apron = '';
        if (preg_match('/penjual|bakso|warung|pedagang|koki|tukang|apron|celemek/u', $low)) {
            $apron = ['2F72B8', 'DCE6EF', 'D95B37', 'F2E4C8'][$h % 4];
        }
        $rig = $age < 15 ? 'anak' : 'dewasa';
        $app = [
            'shirt' => $shirts[$h % count($shirts)],
            'pants' => $pants[($h >> 3) % count($pants)],
            'hair' => $hair,
            'hair_color' => $hairColors[($h >> 5) % count($hairColors)],
            'face' => $face,
            'apron' => $apron,
            'rig' => $rig,
            'skin' => $style === 'human_realistic' ? $skins[($h >> 7) % count($skins)] : 'FFF8E6',
            'style' => $style,
        ];
        if ($style === 'human_realistic') {
            // pakaian manusia: jaket/kemeja lebih kalem; usia senior rambut beruban sebagian
            if ($age >= 55) {
                $app['hair_color'] = ['6B6460', '7A7470', '4E4642'][$h % 3];
            }
            if ($gender === 'perempuan' && $app['hair'] === 'pendek' && ($h % 2 === 0)) {
                $app['hair'] = 'kuncir';
            }
            if ($gender === 'laki-laki' && $app['hair'] === 'kuncir') {
                $app['hair'] = 'pendek';
            }
        }

        return $app;
    }

    public function promote(Character $c, User $user): Character
    {
        if ((int) $c->user_id !== (int) $user->id) {
            abort(403, 'Hanya karakter milik Anda yang dapat disimpan.');
        }
        $c->update(['is_saved' => true]);
        if (! $c->asset_path) {
            $this->writeSheet($c);
        }

        return $c->fresh();
    }

    public function writeSheet(Character $c): string
    {
        $path = 'nonu/characters/'.$c->id.'.svg';
        Storage::disk(AnimationStorage::disk())->put($path, $this->sheetSvg($c));
        $c->forceFill(['asset_path' => $path])->save();

        return $path;
    }

    public function sheetSvg(Character $c): string
    {
        $app = $c->appearance ?? [];
        $human = $c->style_type === 'human_realistic';
        $skin = '#'.ltrim((string) ($human ? ($app['skin'] ?? 'E3B088') : 'FFF8E6'), '#');
        $shirt = '#'.ltrim((string) ($app['shirt'] ?? '2F72B8'), '#');
        $hair = '#'.ltrim((string) ($app['hair_color'] ?? '231C1B'), '#');
        $bg1 = $human ? '#1f2937' : '#0f172a';
        $bg2 = $human ? '#3b2f2f' : '#1e293b';
        $name = htmlspecialchars($c->name, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $meta = htmlspecialchars(($c->age ? $c->age.' th' : 'usia ?').' · '.($c->gender ?: '-').' · '.($human ? 'Manusia' : '3D Cartoon').' · '.($c->voice_profile_id ?: '-'), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $dna = htmlspecialchars(mb_strimwidth((string) $c->prompt_dna, 0, 150, '…'), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $desc = htmlspecialchars(mb_strimwidth((string) $c->description, 0, 120, '…'), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $hairStyle = (string) ($app['hair'] ?? 'pendek');
        $hairExtra = '';
        if ($hairStyle === 'jambul') {
            $hairExtra = '<ellipse cx="360" cy="208" rx="34" ry="40" fill="'.$hair.'"/><ellipse cx="396" cy="222" rx="26" ry="32" fill="'.$hair.'" transform="rotate(20 396 222)"/>';
        } elseif ($hairStyle === 'kuncir' || $hairStyle === 'sanggul') {
            $hairExtra = '<circle cx="480" cy="286" r="46" fill="'.$hair.'"/><circle cx="226" cy="288" r="42" fill="'.$hair.'"/>';
        }
        $glasses = ($app['face'] ?? '') === 'kacamata'
            ? '<g fill="none" stroke="#111827" stroke-width="10"><circle cx="318" cy="328" r="34"/><circle cx="402" cy="328" r="34"/><path d="M352 328h16"/></g>' : '';
        $mustache = ($app['face'] ?? '') === 'kumis'
            ? '<ellipse cx="360" cy="390" rx="46" ry="12" fill="'.$hair.'"/>' : '';
        $apron = ! empty($app['apron'])
            ? '<path d="M300 462h120l24 150h-168z" fill="#'.ltrim((string) $app['apron'], '#').'" opacity=".92"/>' : '';
        $eyeR = $human ? 11 : 15;
        $eyeY = $human ? 330 : 324;
        $headR = $human ? 84 : 98;
        $wrap = wordwrap((string) $dna, 58, "\n", true);
        $lines = '';
        foreach (explode("\n", $wrap) as $i => $l) {
            $lines .= '<text x="360" y="'.(640 + $i * 26).'" text-anchor="middle" font-size="19" fill="#cbd5e1">'.htmlspecialchars($l, ENT_QUOTES | ENT_XML1, 'UTF-8').'</text>';
        }
        $extraDesc = $desc !== '' ? '<text x="360" y="610" text-anchor="middle" font-size="17" fill="#94a3b8">'.$desc.'</text>' : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="720" height="820" viewBox="0 0 720 820">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="{$bg1}"/><stop offset="1" stop-color="{$bg2}"/>
    </linearGradient>
  </defs>
  <rect width="720" height="820" rx="36" fill="url(#bg)"/>
  <circle cx="360" cy="360" r="238" fill="#ffffff" opacity=".06"/>
  <!-- badan -->
  <path d="M235 520 Q360 430 485 520 L520 760 Q360 800 200 760 Z" fill="{$shirt}"/>
  {$apron}
  <!-- leher -->
  <rect x="330" y="425" width="60" height="60" rx="24" fill="{$skin}"/>
  <!-- kepala -->
  <ellipse cx="360" cy="330" rx="{$headR}" ry="102" fill="{$skin}"/>
  <!-- rambut -->
  <path d="M262 300 Q285 210 360 208 Q438 210 458 300 Q420 252 360 250 Q300 252 262 300Z" fill="{$hair}"/>
  {$hairExtra}
  <!-- mata, pipi, mulut -->
  <ellipse cx="318" cy="{$eyeY}" rx="{$eyeR}" ry="{$eyeR}" fill="#111827"/>
  <ellipse cx="402" cy="{$eyeY}" rx="{$eyeR}" ry="{$eyeR}" fill="#111827"/>
  <circle cx="322" cy="{$eyeY}" r="4" fill="#fff"/><circle cx="406" cy="{$eyeY}" r="4" fill="#fff"/>
  <ellipse cx="286" cy="382" rx="22" ry="10" fill="#f4a39a" opacity=".7"/>
  <ellipse cx="434" cy="382" rx="22" ry="10" fill="#f4a39a" opacity=".7"/>
  {$glasses}{$mustache}
  <path d="M328 398 Q360 420 392 398" fill="none" stroke="#6b2d2d" stroke-width="9" stroke-linecap="round"/>
  <text x="360" y="560" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="34" font-weight="700" fill="#f8fafc">{$name}</text>
  <text x="360" y="590" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="18" fill="#fbbf24">{$meta}</text>
  {$extraDesc}
  {$lines}
</svg>
SVG;
    }

    public function payload(Character $c, ?User $user = null): array
    {
        $vm = NonuVoiceMapper::map($c->age, $c->gender, $c->name, $c->description, $c->voice_profile_id);
        $app = $c->appearance ?? [];

        return [
            'id' => $c->id, 'name' => $c->name, 'age' => $c->age, 'gender' => $c->gender ?: $vm['gender'],
            'style_type' => $c->style_type, 'is_saved' => (bool) $c->is_saved,
            'is_global' => $c->user_id === null,
            'owned' => $user ? ((int) $c->user_id === (int) $user->id) : false,
            'voice_profile_id' => $c->voice_profile_id ?: $vm['voice'],
            'voice_pitch' => $app['pitch'] ?? $vm['pitch'], 'voice_speed' => $app['speed'] ?? $vm['speed'],
            'prompt_dna' => $c->prompt_dna, 'description' => $c->description,
            'aliases' => $c->aliases ?: [], 'appearance' => $app,
            'asset_url' => '/nonu/characters/'.$c->id.'/asset',
            'updated_at' => $c->updated_at?->toIso8601String(),
        ];
    }

    /** Spesifikasi cast untuk engine V6.2 (validasi kustom). */
    public function engineSpec(Character $c, string $projectStyle): array
    {
        $app = $c->appearance ?? [];
        $vm = NonuVoiceMapper::map($c->age, $c->gender, $c->name, $c->description, $c->voice_profile_id);
        $style = in_array($projectStyle, NonuScriptParser::STYLES, true) ? $projectStyle : '3d_cartoon';
        $hex = str_replace('-', '', (string) $c->id);
        $human = $style === 'human_realistic';

        return [
            'id' => 'nc_'.substr($hex, -12),
            'character_id' => $c->id,
            'label' => $c->name,
            'name' => $c->name,
            'rig' => (($c->age ?? 30) < 15) ? 'anak' : 'dewasa',
            ...(! empty($app['height']) ? ['scale' => round($app['height'] / 170, 3)] : []),
            'locked' => ! empty($app['locked']),
            'shirt' => $app['shirt'] ?? '2F72B8',
            'pants' => $app['pants'] ?? '2C3E5E',
            'hair' => $human ? ($app['hair'] ?? 'pendek') : ($app['hair'] ?? 'pendek'),
            'hair_color' => $app['hair_color'] ?? '231C1B',
            'face' => $app['face'] ?? '',
            'apron' => $human ? '' : ($app['apron'] ?? ''),
            'skin' => $human ? ($app['skin'] ?? 'E3B088') : ($app['skin'] ?? 'FFF8E6'),
            'style_type' => $style,
            'voice' => $vm['voice'],
            'pitch' => (float) ($app['pitch'] ?? $vm['pitch']),
            'speed' => (float) ($app['speed'] ?? $vm['speed']),
            'age' => $c->age,
            'gender' => $vm['gender'],
            'custom' => true,
            'aliases' => $c->aliases ?: [],
            'prompt_dna' => $c->prompt_dna,
        ];
    }
}
