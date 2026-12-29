<?php

namespace App\Services\Nonu;

class NonuScriptParser
{
    public const STYLES = ['3d_cartoon', '2d_cartoon', 'human_realistic'];

    /** Pecah teks terstruktur (Judul/Gaya Visual/Narasi/Karakter/Voice Over/Ilustrasi). */
    public function parseStructured(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $sections = [];
        $current = null;
        $map = [
            'judul' => 'title', 'title' => 'title',
            'gaya visual' => 'style', 'gaya' => 'style', 'style' => 'style', 'visual style' => 'style',
            'narasi' => 'narrative', 'naskah' => 'narrative', 'cerita' => 'narrative', 'script' => 'narrative', 'narrative' => 'narrative',
            'ilustrasi' => 'illustration', 'gambar' => 'illustration', 'lampiran' => 'illustration',
            'karakter' => 'characters', 'tokoh' => 'characters', 'characters' => 'characters',
            'voice over' => 'voice', 'suara' => 'voice', 'vo' => 'voice', 'voice' => 'voice',
        ];
        foreach ($lines as $line) {
            $clean = trim(preg_replace('/^\s*(\*\*|__)(.*)(\*\*|__)\s*$/u', '$2', $line) ?? $line);
            if (preg_match('/^([A-Za-z ]{2,20})\s*:\s*(.*)$/u', $clean, $m)) {
                $key = strtolower(trim($m[1]));
                if (isset($map[$key])) {
                    $current = $map[$key];
                    $sections[$current] = trim($m[2]);
                    continue;
                }
            }
            if ($current !== null) {
                $sections[$current] = trim(($sections[$current] ?? '') . "\n" . $line);
            }
        }
        $title = trim((string) ($sections['title'] ?? ''));
        $styleRaw = strtolower((string) ($sections['style'] ?? ''));
        $style = (str_contains($styleRaw, 'manusia') || str_contains($styleRaw, 'realis') || str_contains($styleRaw, 'human'))
            ? 'human_realistic' : '3d_cartoon';
        $narrative = trim((string) ($sections['narrative'] ?? ''));
        $characters = $this->parseCharacterLines((string) ($sections['characters'] ?? ''));
        $voices = $this->parseVoiceMap((string) ($sections['voice'] ?? ''));
        $illustrations = array_values(array_filter(array_map(
            fn ($l) => trim(preg_replace('/^[-*•\d.\s]+/u', '', trim($l)) ?? trim($l)),
            preg_split('/\r\n|\r|\n/', (string) ($sections['illustration'] ?? '')) ?: []
        )));

        return [
            'title' => $title,
            'visual_style' => $style,
            'narrative_raw' => $narrative,
            'characters' => $characters,
            'voice_over' => $voices,
            'illustrations' => $illustrations,
            'has_structure' => isset($sections['title']) || isset($sections['style']) || isset($sections['narrative']) || isset($sections['characters']),
        ];
    }

    /** @return array<int,array{name:string,age:?int,gender:?string,description:?string}> */
    public function parseCharacterLines(string $block): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $block) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^(karakter|tokoh|daftar)\b/i', $line)) {
                continue;
            }
            $line = preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $line) ?? $line;
            $line = preg_replace('/^nama\s*:\s*/iu', '', $line) ?? $line;
            // buang catatan opsi seperti [Match Library / Buat Baru]
            $line = trim(preg_replace('/\[[^\]]*\]/u', '', $line) ?? $line);
            if ($line === '') {
                continue;
            }
            $age = null;
            if (preg_match('/\(?\s*(\d{1,3})\s*(?:tahun|thn|th|yrs?)\s*\)?/iu', $line, $m)) {
                $age = max(1, min(120, (int) $m[1]));
                $line = trim(preg_replace('/\(?\s*(\d{1,3})\s*(?:tahun|thn|th|yrs?)\s*\)?/iu', '', $line) ?? $line);
            } elseif (preg_match('/\((\d{1,3})\)/', $line, $m)) {
                $age = max(1, min(120, (int) $m[1]));
                $line = trim(str_replace($m[0], '', $line));
            }
            $line = trim($line, " \t\n\r\0\x0B-–—,:");
            $description = null;
            $name = $line;
            foreach ([' - ', ' – ', ' — ', ' | ', ', '] as $sep) {
                if (str_contains($line, $sep)) {
                    [$left, $right] = explode($sep, $line, 2);
                    if (trim($left) !== '' && trim($right) !== '') {
                        $name = trim($left);
                        $description = trim($right);
                        break;
                    }
                }
            }
            if ($description === null && preg_match('/^(.*?)\s*\((.*?)\)\s*$/u', $line, $m)) {
                $name = trim($m[1]);
                $description = trim($m[2]) ?: null;
            }
            $name = trim($name, " \t\n\r\0\x0B-–—,:@");
            if ($name === '' || mb_strlen($name) > 60) {
                continue;
            }
            $gender = NonuVoiceMapper::detectGender($name, $description);
            $out[] = ['name' => $name, 'age' => $age, 'gender' => $gender, 'description' => $description];
        }
        // hindari duplikat nama dalam satu daftar
        $seen = [];
        $unique = [];
        foreach ($out as $c) {
            $k = mb_strtolower($c['name']);
            if (! isset($seen[$k])) {
                $seen[$k] = true;
                $unique[] = $c;
            }
        }

        return $unique;
    }

    /** @return array<string,string> nama (lower) atau 'narator' => voice key */
    public function parseVoiceMap(string $block): array
    {
        $map = [];
        foreach (preg_split('/\r\n|\r|\n/', $block) ?: [] as $line) {
            $line = trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', trim($line)) ?? $line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(.{2,40}?)\s*[:=–—-]\s*([A-Za-z][A-Za-z0-9_-]{0,9})\s*$/u', $line, $m)) {
                $who = trim($m[1]);
                $voice = strtoupper(trim($m[2]));
                if (! NonuVoiceMapper::isVoice($voice)) {
                    continue;
                }
                $key = in_array(mb_strtolower($who), ['narator', 'narrator', 'pengisi suara narator'], true)
                    ? 'narrator' : mb_strtolower($who);
                $map[$key] = $voice;
            }
        }

        return $map;
    }

    /**
     * Pecah narasi menjadi scene-scene wajar (2–4 kalimat per scene, maks 8–10 scene).
     * @return string[]
     */
    public function splitScenes(string $narrative): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $narrative));
        if ($text === '') {
            return [];
        }
        // penanda eksplisit: Scene 1 / Adegan 1
        $parts = preg_split('/(?:^|\n)\s*(?:adegan|scene|babak)\s*\d+\s*[:\-–—.]?\s*/iu', "\n" . $text) ?: [];
        $parts = array_values(array_filter(array_map(fn ($p) => trim($p), $parts), fn ($p) => $p !== ''));
        if (count($parts) >= 2 && count($parts) <= 12) {
            return array_map(fn ($p) => $this->stripSceneLabel($p), $parts);
        }
        // paragraf dipisahkan baris kosong
        $paras = preg_split('/\n\s*\n+/u', $text) ?: [];
        $paras = array_values(array_filter(array_map(fn ($p) => trim($p), $paras), fn ($p) => $p !== ''));
        if (count($paras) >= 2 && count($paras) <= 10) {
            return array_map(fn ($p) => $this->stripSceneLabel($p), $paras);
        }
        // pecah per kalimat, kelompokkan ~2 kalimat / ~160 karakter
        $flat = preg_replace('/\s+/u', ' ', implode(' ', $paras)) ?? $text;
        $sentences = preg_split('/(?<=[.!?…])\s+/u', $flat, -1, PREG_SPLIT_NO_EMPTY) ?: [$flat];
        $sentences = array_values(array_filter(array_map('trim', $sentences), fn ($s) => $s !== ''));
        if (count($sentences) === 1) {
            $words = preg_split('/\s+/u', $sentences[0]) ?: [];
            if (count($words) >= 8) {
                $mid = (int) floor(count($words) / 2);
                return [
                    trim(implode(' ', array_slice($words, 0, $mid))),
                    trim(implode(' ', array_slice($words, $mid))),
                ];
            }

            return [$sentences[0]];
        }
        $chunks = [];
        $cur = '';
        foreach ($sentences as $sent) {
            $candidate = trim($cur . ' ' . $sent);
            if ($cur !== '' && (mb_strlen($candidate) > 190 || substr_count($cur, '.') + substr_count($cur, '!') + substr_count($cur, '?') >= 3)) {
                $chunks[] = $cur;
                $cur = $sent;
            } else {
                $cur = $candidate;
            }
        }
        if ($cur !== '') {
            $chunks[] = $cur;
        }
        // gabungkan bila terlalu banyak scene
        while (count($chunks) > 10) {
            $last = array_pop($chunks);
            $chunks[count($chunks) - 1] .= ' ' . $last;
        }

        return array_map(fn ($s) => $this->stripSceneLabel($s), $chunks);
    }

    private function stripSceneLabel(string $text): string
    {
        $text = preg_replace('/^\s*(?:adegan|scene|babak)\s*\d+\s*[:\-–—.]?\s*/iu', '', trim($text)) ?? trim($text);

        return trim($text);
    }

    public function estimateDurationSec(string $text): float
    {
        $len = mb_strlen(trim($text));
        $sec = 1.6 + $len * 0.062;

        return round(max(2.5, min(12.0, $sec)), 1);
    }
}
