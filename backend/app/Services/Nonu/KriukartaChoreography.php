<?php

namespace App\Services\Nonu;

/**
 * Menerjemahkan teks aksi/dialog tiap adegan menjadi koreografi visual terperinci:
 * telepon kiri-kanan, HP bergetar, Kasbon makan (suapan), pembayaran/koin, gestur, dan SFX.
 */
class KriukartaChoreography
{
    public function __construct(private KriukartaStudio $studio) {}

    /**
     * @param  array<string,mixed>  $scene
     * @return array<string,mixed>
     */
    public function enrich(array $scene, int $index = 0): array
    {
        $catalog = collect($this->studio->catalog())->keyBy('name');
        $cast = array_values(array_filter(array_map('strval', (array) ($scene['cast'] ?? []))));
        $lines = array_values((array) ($scene['lines'] ?? []));
        $action = (string) ($scene['action'] ?? '');
        $words = implode(' ', array_map(fn ($l) => (string) ($l['words'] ?? ''), $lines));
        $text = $action.' '.$words;
        $durMs = (int) round(((float) ($scene['duration_sec'] ?? 7.5)) * 1000);
        $details = [];
        $hasCall = false;

        $lineWith = function (string $pattern) use ($lines): ?int {
            foreach ($lines as $i => $line) {
                if (preg_match($pattern, (string) ($line['words'] ?? ''))) {
                    return $i;
                }
            }

            return null;
        };
        $speakerAt = function (?int $i) use ($lines, $cast): ?string {
            if ($i === null) {
                return null;
            }
            $sp = (string) ($lines[$i]['speaker'] ?? '');

            return $sp !== '' && in_array($sp, $cast, true) ? $sp : null;
        };
        $atLine = function (string $pattern) use ($action, $lineWith): int {
            return preg_match($pattern, $action) ? 0 : ($lineWith($pattern) ?? 0);
        };
        $targetFor = function (string $pattern, ?string $default = null) use ($lineWith, $speakerAt, $cast, $catalog, $text, $lines): ?string {
            $sp = $speakerAt($lineWith($pattern));
            if ($sp) {
                return $sp;
            }
            $mentioned = $this->mentioned($text, $cast, $catalog);
            if ($mentioned) {
                return $mentioned;
            }
            if ($default && in_array($default, $cast, true)) {
                return $default;
            }
            $first = (string) ($lines[0]['speaker'] ?? '');

            return in_array($first, $cast, true) ? $first : ($cast[0] ?? null);
        };

        // 1) Telepon: tampilan belah kiri-kanan dua penelpon + dering.
        $callPattern = '/\b(telepon|telpon|telp|menelepon|menelpon|panggilan|video\s*call|vc|calling|phone call|facetime|angkat\s+(hp|telepon)|(hp|telepon).{0,24}(nyambung|terangkat|diangkat))\b/iu';
        if (preg_match($callPattern, $text) && count($cast) >= 2) {
            $left = $cast[0];
            $right = $cast[1];
            if (preg_match('/([A-Z][\p{L}]+(?:\s+[A-Z][\p{L}]+)?)\s+(?:menelepon|menelpon|telepon|telpon|menghubungi|video\s*call|vc)\s+([A-Z][\p{L}]+(?:\s+[A-Z][\p{L}]+)?)/u', $action, $callMatch)) {
                $caller = $this->mentioned($callMatch[1], $cast, $catalog);
                $callee = $this->mentioned($callMatch[2], $cast, $catalog);
                if ($caller && $callee && $caller !== $callee) {
                    $left = $caller;
                    $right = $callee;
                }
            }
            $details[] = [
                'type' => 'call_split', 'left' => $left, 'right' => $right,
                'at_line' => 0, 'offset_ms' => 120, 'duration_ms' => max(1600, $durMs - 700),
                'label' => "Telepon kiri–kanan: {$left} ⇄ {$right}",
            ];
            $hasCall = true;
        }

        // 2) HP bergetar / berbunyi.
        $phonePattern = '/\b(getar|bergetar|berbunyi|berdering|notifikasi|vibrat\w*|buzz\w*|buzzing|ringing|telepon masuk|hp berbunyi|ponsel berbunyi)\b/iu';
        if (preg_match($phonePattern, $text) && (! $hasCall || preg_match('/\b(getar|bergetar|berbunyi|masuk|vibrat\w*|buzz\w*|ringing)\b/iu', $text))) {
            $idx = $atLine($phonePattern);
            $target = $this->mentioned($action, $cast, $catalog) ?? $targetFor($phonePattern);
            if ($target) {
                $details[] = [
                    'type' => 'phone_buzz', 'target' => $target, 'at_line' => $idx, 'offset_ms' => 200, 'duration_ms' => 1800,
                    'label' => "HP {$target} bergetar & berbunyi",
                ];
            }
        }

        // 3) Makan: piring + suapan tangan + gigitan.
        $eatPattern = '/\b(makan|mengunyah|kunyah|suap|menyuap|gigit|digigit|menggigit|santap|nyam|habis|dilahap|melahap|kriuk|piring\s*kosong|eating|eats|bite|bites|chew\w*|munch\w*)\b/iu';
        if (preg_match($eatPattern, $text)) {
            $target = in_array('Kasbon', $cast, true) ? 'Kasbon' : $targetFor($eatPattern);
            if ($target) {
                $idx = $atLine($eatPattern);
                $details[] = [
                    'type' => 'eat', 'target' => $target, 'at_line' => $idx, 'offset_ms' => 450, 'duration_ms' => 3000, 'bites' => 3,
                    'label' => "{$target} menyuap bakwan (3 suapan)",
                ];
            }
        }

        // 4) Pembayaran / uang.
        $payPattern = '/\b(membayar|dibayar|pembayaran|bayar\w*|uang\w*|koin|rupiah|nota|utang|tagihan|kembalian|receh|paying|payment|pay|coins?|money|cash)\b/iu';
        if (preg_match($payPattern, $text) && count($cast) >= 2) {
            $idx = $atLine($payPattern);
            $from = $this->mentioned($action, $cast, $catalog)
                ?? $speakerAt($lineWith($payPattern))
                ?? (in_array('Jebri Kilat', $cast, true) ? 'Jebri Kilat' : $cast[0]);
            $to = null;
            foreach (['Bu Taktik', 'Pak Rapatno', 'Pak Rawito'] as $prefer) {
                if (in_array($prefer, $cast, true) && $prefer !== $from) {
                    $to = $prefer;
                    break;
                }
            }
            foreach ($cast as $name) {
                if (! $to && $name !== $from) {
                    $to = $name;
                }
            }
            if ($to) {
                $details[] = [
                    'type' => 'pay', 'from' => $from, 'to' => $to, 'at_line' => max(0, (int) $idx), 'offset_ms' => 500, 'duration_ms' => 1500,
                    'label' => "Uang/koin berpindah: {$from} → {$to}",
                ];
            }
        }

        // 5) Gestur karakter.
        $gestures = [
            'point' => ['/menunjuk|nunjuk|telunjuk|pointing|points/iu', 'menunjuk'],
            'laugh' => ['/tertawa|laugh|terkekeh|ngakak|laughing/iu', 'tertawa'],
            'shock' => ['/kaget|terkejut|melotot|terbelalak|surpris\w*|shocked/iu', 'terkejut'],
            'shake' => ['/menggeleng|geleng|shaking head/iu', 'menggeleng'],
            'nod' => ['/mengangguk|angguk|nodding/iu', 'mengangguk'],
            'smile' => ['/senyum|tersenyum|menyeringai|smil\w*/iu', 'tersenyum'],
        ];
        $addedGestures = 0;
        foreach ($gestures as $kind => [$pattern, $word]) {
            if ($addedGestures >= 2) {
                break;
            }
            if (! preg_match($pattern, $text)) {
                continue;
            }
            $target = $targetFor($pattern);
            if (! $target) {
                continue;
            }
            $dupe = collect($details)->contains(fn ($d) => ($d['type'] ?? '') === 'gesture' && ($d['target'] ?? '') === $target);
            if ($dupe) {
                continue;
            }
            $details[] = [
                'type' => 'gesture', 'kind' => $kind, 'target' => $target,
                'at_line' => $atLine($pattern), 'offset_ms' => 160, 'duration_ms' => 1300,
                'label' => "{$target} {$word}",
            ];
            $addedGestures++;
        }

        $scene['details'] = array_slice($details, 0, 6);

        return $scene;
    }

    /** @param array<int,string> $cast */
    private function mentioned(string $text, array $cast, $catalog): ?string
    {
        $extras = [
            'KR03' => ['bu tatik', 'tatik'], 'KR06' => ['pak rt', 'ketua rt'], 'KR10' => ['sidik'],
            'KR12' => ['pak wito', 'wito'], 'KR13' => ['pipit'], 'KR15' => ['rana'],
        ];
        $best = null;
        $bestPos = PHP_INT_MAX;
        foreach ($cast as $name) {
            $row = $catalog->get($name);
            if (! $row) {
                continue;
            }
            $variants = array_merge(
                [$name, (string) ($row['nickname'] ?? ''), (string) $row['real_name'], (string) (preg_split('/\s+/u', $name)[0] ?? '')],
                $extras[$row['code']] ?? []
            );
            foreach (array_unique($variants) as $variant) {
                $variant = trim($variant);
                if (mb_strlen($variant) < 3) {
                    continue;
                }
                if (preg_match('/\b'.preg_quote($variant, '/').'\b/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
                    $pos = (int) $m[0][1];
                    if ($pos < $bestPos) {
                        $bestPos = $pos;
                        $best = $name;
                    }
                }
            }
        }

        return $best;
    }
}
