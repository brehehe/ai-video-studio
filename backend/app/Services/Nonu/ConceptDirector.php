<?php

namespace App\Services\Nonu;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sutradara episode Kriukarta: mengubah judul + konsep menjadi naskah adegan
 * (dialog, aksi, latar, efek) memakai LLM lokal Ollama, dengan fallback deterministik.
 */
class ConceptDirector
{
    public function __construct(private KriukartaStudio $studio) {}

    /**
     * @param  array{title:string,concept:string,duration_sec:int,cast:array<int,string>}  $input
     * @return array<string,mixed>
     */
    public function generate(array $input): array
    {
        $title = trim($input['title']);
        $concept = trim($input['concept']);
        $duration = max(10, min(60, (int) $input['duration_sec']));
        $allowed = $this->allowedCast($input['cast'] ?? []);
        $sceneCount = max(2, min(8, (int) round($duration / 7.5)));
        $perScene = round($duration / $sceneCount, 1);
        $errors = [];
        $startedAt = microtime(true);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $raw = $this->askOllama($title, $concept, $duration, $perScene, $sceneCount, $allowed, $attempt === 0 ? 0.6 : 0.3);
                $plan = $this->normalize($raw, $title, $concept, $sceneCount, $allowed);
                $plan['source'] = 'qwen3:4b';

                return $this->withDurations($plan, $duration, $perScene);
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
                // Jangan mengulang panggilan yang sudah lama (timeout) agar pengguna tidak menunggu dua kali.
                if (microtime(true) - $startedAt > 120) {
                    break;
                }
            }
        }
        report(new RuntimeException('ConceptDirector fallback: '.implode(' | ', $errors)));
        $plan = $this->fallback($title, $concept, $sceneCount, $allowed);

        return $this->withDurations($plan, $duration, $perScene);
    }

    /** @return array<int,array<string,mixed>> */
    private function allowedCast(array $selected): array
    {
        $catalog = collect($this->studio->catalog())->keyBy('name');
        $rows = [];
        if ($selected !== []) {
            foreach ($selected as $name) {
                if ($catalog->has($name)) {
                    $rows[] = $catalog->get($name);
                }
            }
        }
        if ($rows === []) {
            $default = (array) config('kriukarta.default_cast', ['KR01', 'KR02', 'KR03', 'KR05']);
            foreach ($catalog as $row) {
                if (in_array($row['code'], $default, true)) {
                    $rows[] = $row;
                }
            }
        }

        return array_values($rows);
    }

    /**
     * @param  array<int,array<string,mixed>>  $allowed
     * @return array<string,mixed>
     */
    public function generateCompact(array $input): array
    {
        $title = trim($input['title']);
        $concept = trim($input['concept']);
        $duration = max(35, min(45, (int) ($input['duration_sec'] ?? 40)));
        $allowed = $this->allowedCast($input['cast'] ?? []);
        $sceneCount = max(5, min(6, (int) ceil($duration / 8)));
        $perScene = round($duration / $sceneCount, 1);
        try {
            $raw = $this->askOllama($title, $concept, $duration, $perScene, $sceneCount, $allowed, 0.55, true);
            $plan = $this->normalize($raw, $title, $concept, $sceneCount, $allowed);
            $plan['source'] = 'qwen3:4b';
            $valid = array_values((array) ($plan['scenes'] ?? []));
            if (count($valid) < 5) {
                $fallback = $this->fallback($title, $concept, $sceneCount, $allowed);
                $plan['scenes'] = array_merge($valid, array_slice((array) $fallback['scenes'], count($valid)));
            } elseif (count($valid) > 6) {
                $plan['scenes'] = array_slice($valid, 0, 6);
            }
        } catch (\Throwable $e) {
            report(new RuntimeException('ConceptDirector compact fallback: '.$e->getMessage()));
            $plan = $this->fallback($title, $concept, $sceneCount, $allowed);
        }

        return $this->withEpisodeDurations($plan, $duration);
    }

    /**
     * @param  array<int,array<string,mixed>>  $allowed
     * @return array<string,mixed>
     */
    private function askOllama(string $title, string $concept, int $duration, float $perScene, int $sceneCount, array $allowed, float $temperature, bool $compact = false): array
    {
        $names = array_column($allowed, 'name');
        $speakers = array_values(array_filter($names, fn (string $n) => $n !== 'Kasbon'));
        if ($speakers === []) {
            $speakers = $names;
        }
        $roster = [];
        foreach ($allowed as $row) {
            $roster[] = sprintf('%s (%d th) - %s. %s', $row['name'], (int) $row['age'], $row['role'], mb_substr($row['traits'], 0, 110));
        }
        $sceneProperties = [
            'title' => ['type' => 'string'],
            'setting' => ['type' => 'string', 'enum' => ['warung', 'gang', 'halaman']],
            'action' => ['type' => 'string'],
            'cast' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 4, 'items' => ['type' => 'string', 'enum' => $names]],
            'lines' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 2,
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'speaker' => ['type' => 'string', 'enum' => $speakers],
                        'words' => ['type' => 'string'],
                    ],
                    'required' => ['speaker', 'words'],
                ],
            ],
            'fx' => ['type' => 'string'],
        ];
        $sceneRequired = ['title', 'setting', 'action', 'cast', 'lines', 'fx'];
        if (! $compact) {
            $sceneProperties = array_merge([
                'title' => $sceneProperties['title'], 'setting' => $sceneProperties['setting'],
                'denah' => ['type' => 'string'],
                'props' => ['type' => 'array', 'items' => ['type' => 'string']],
                'blocking' => ['type' => 'array', 'items' => ['type' => 'string']],
            ], array_diff_key($sceneProperties, array_flip(['title', 'setting'])));
            $sceneRequired = ['title', 'setting', 'denah', 'props', 'blocking', 'action', 'cast', 'lines', 'fx'];
        }
        $props = [
            'logline' => ['type' => 'string'],
            'scenes' => [
                'type' => 'array', 'minItems' => $sceneCount, 'maxItems' => $sceneCount,
                'items' => [
                    'type' => 'object',
                    'properties' => $sceneProperties,
                    'required' => $sceneRequired,
                ],
            ],
        ];
        $system = 'Kamu sutradara serial komedi animasi 2D Kriukarta yang hangat dan lucu. Balas HANYA JSON sesuai skema. '
            .'Gunakan bahasa Indonesia percakapan, sedikit logat Jawa Timur, ramah keluarga.';
        $user = "Buat episode komedi Kriukarta {$duration} detik berisi TEPAT {$sceneCount} adegan.\n"
            ."JUDUL: {$title}\nKONSEP: {$concept}\n"
            ."TOKOH (pakai nama persis):\n- ".implode("\n- ", $roster)."\n"
            .'SPEAKER VALID: '.implode(', ', $speakers)."\n\n"
            ."ALUR: adegan 1 masalah/ide muncul; adegan tengah makin rumit karena salah paham atau reaksi warga; adegan terakhir punchline lucu yang menyelesaikan masalah.\n"
            ."ATURAN WAJIB:\n"
            ."1. TEPAT {$sceneCount} adegan; setiap adegan cast 2-4 tokoh (JANGAN hanya 1 tokoh). lines 1-2 baris, TOTAL maksimal 12 kata per adegan, tiap baris maksimal 10 kata. Dialog singkat, tajam, jangan mengulang kata yang sama.\n"
            ."2. setting: warung, gang, atau halaman.\n"
            ."3. speaker pakai nama persis dari SPEAKER VALID. Kasbon tidak pernah bicara (boleh masuk cast/action).\n"
            ."4. words = ucapan saja: tanpa nama penutur, tanpa tanda kutip/kurung, tanpa tag [ ], tanpa emoji.\n"
            ."5. action = aksi visual & ekspresi (maks 20 kata), sebut nama tokoh. WAJIB masukkan detail kecil yang terlihat bila relevan: HP bergetar, menelepon, menyuap/makan bakwan, membayar/menyerahkan uang, menunjuk, tertawa, kaget. Contoh: 'HP Jebri bergetar, Bu Taktik menelepon sambil menunjuk Kasbon.' title = judul pendek adegan (bukan nama tokoh). fx = kosongkan (\"\") karena tidak ada tulisan tempelan; aksi disampaikan lewat gerak, ekspresi, SFX, dan VO.\n"
            ."6. Bila konsep menyebut telepon, tulis 'menelepon' dan tampilkan dua tokoh; bila menyebut HP bergetar, tulis 'HP ... bergetar'; bila makan, tulis 'menyuap bakwan'; bila bayar, tulis 'membayar' atau 'uang/koin'.\n"
            .'7. denah = tata letak singkat (maks 14 kata), mis. \'Meja di tengah, Jebri dan Nala duduk, Bu Taktik berdiri di kanan\'. props = maks 5 properti yang tampil (meja, piring, bakwan, hp, koin, dll). blocking = daftar string "Nama | posisi | pose" untuk tiap tokoh di cast, posisi kiri/tengah/kanan, pose duduk/berdiri. Contoh: ["Jebri Kilat | kiri | duduk", "Bu Taktik | kanan | berdiri"]. Di warung yang ada meja, tokoh yang makan/ngobrol duduk, yang melayani berdiri.\n';
        if ($compact) {
            $user = preg_replace('/\n7\. denah =.*$/us', '', $user) ?? $user;
            $user .= "\n7. action sebut detail kecil yang terlihat (HP bergetar, menelepon, menyuap bakwan, membayar koin, duduk di meja) dan setting bervariasi. Adegan 1 WAJIB memperkenalkan tokoh utama dengan aksi yang jelas.\n";
        }

        $url = rtrim((string) config('animation.llm.url', 'http://127.0.0.1:11434'), '/').'/api/chat';
        $response = Http::connectTimeout(5)->timeout(245)->acceptJson()->post($url, [
            'model' => (string) config('animation.llm.model', 'qwen3:4b'),
            'stream' => false, 'think' => false, 'keep_alive' => '2m',
            'format' => ['type' => 'object', 'properties' => $props, 'required' => ['logline', 'scenes']],
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            'options' => ['num_ctx' => 4096, 'num_predict' => 1400, 'temperature' => $temperature, 'top_p' => 0.9, 'num_thread' => 5, 'seed' => random_int(1, 2147483000)],
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Ollama HTTP '.$response->status());
        }
        $content = (string) ($response->json('message.content') ?? '');
        $decoded = json_decode($content, true);
        if (! is_array($decoded) || ! isset($decoded['scenes']) || ! is_array($decoded['scenes'])) {
            throw new RuntimeException('Jawaban model bukan JSON yang valid.');
        }

        return $decoded;
    }

    /**
     * @param  array<string,mixed>  $raw
     * @param  array<int,array<string,mixed>>  $allowed
     * @return array<string,mixed>
     */
    private function normalize(array $raw, string $title, string $concept, int $sceneCount, array $allowed): array
    {
        $names = array_column($allowed, 'name');
        $speakers = array_values(array_filter($names, fn (string $n) => $n !== 'Kasbon'));
        if ($speakers === []) {
            $speakers = $names;
        }
        $aliases = $this->speakerAliases($allowed);
        $scenesRaw = array_values((array) $raw['scenes']);
        if (count($scenesRaw) < 2) {
            throw new RuntimeException('Adegan terlalu sedikit.');
        }
        $scenes = [];
        foreach ($scenesRaw as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $setting = in_array($row['setting'] ?? '', ['warung', 'gang', 'halaman'], true) ? (string) $row['setting'] : 'warung';
            $cast = array_values(array_intersect($names, array_map('strval', (array) ($row['cast'] ?? []))));
            $lines = [];
            $seenLines = [];
            $wordsBudget = 12;
            foreach ((array) ($row['lines'] ?? []) as $line) {
                if (! is_array($line) || count($lines) >= 2) {
                    continue;
                }
                $speaker = $this->resolveSpeaker((string) ($line['speaker'] ?? ''), $aliases);
                if ($speaker === null || ! in_array($speaker, $speakers, true)) {
                    continue;
                }
                $words = $this->cleanWords((string) ($line['words'] ?? ''));
                if ($words === '') {
                    continue;
                }
                $words = $this->limitWords($words, min(10, $wordsBudget));
                if ($words === '') {
                    continue;
                }
                $dedupeKey = mb_strtolower($speaker.'|'.$words);
                if (isset($seenLines[$dedupeKey])) {
                    continue;
                }
                $seenLines[$dedupeKey] = true;
                $wordsBudget -= $this->wordCount($words);
                $lines[] = ['speaker' => $speaker, 'words' => $words];
                if (! in_array($speaker, $cast, true)) {
                    $cast[] = $speaker;
                }
            }
            if ($lines === []) {
                continue;
            }
            $sceneAction = mb_substr($this->cleanWords((string) ($row['action'] ?? '')) ?: 'Para tokoh bereaksi lucu.', 0, 180);
            $mentioned = $this->mentionedCast($sceneAction.' '.implode(' ', array_column($lines, 'words')), $allowed);
            $cast = array_values(array_slice(array_values(array_unique(array_merge(array_column($lines, 'speaker'), $cast, $mentioned))), 0, 4));
            if (count($cast) < 2) {
                foreach (array_merge(in_array('Kasbon', $names, true) ? ['Kasbon'] : [], $names) as $extraCast) {
                    if (! in_array($extraCast, $cast, true)) {
                        $cast[] = $extraCast;
                    }
                    if (count($cast) >= 2) {
                        break;
                    }
                }
            }
            $fx = strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($row['fx'] ?? '')) ?? ''));
            $fx = preg_replace('/[^\pL\pN!?¡¿\- ]/u', '', $fx) ?? '';
            $fx = mb_substr($fx, 0, 16);
            $props = [];
            foreach ((array) ($row['props'] ?? []) as $prop) {
                $prop = mb_strtolower(trim(preg_replace('/[^\pL\pN\s\-]/u', '', (string) $prop) ?? ''));
                if ($prop !== '' && mb_strlen($prop) <= 24 && ! in_array($prop, $props, true)) {
                    $props[] = $prop;
                }
            }
            $blocking = [];
            $seenBlocking = [];
            $aliasAll = $this->speakerAliases($allowed, true);
            foreach ((array) ($row['blocking'] ?? []) as $blk) {
                if (is_array($blk)) {
                    $bName = (string) ($blk['name'] ?? '');
                    $bPos = (string) ($blk['posisi'] ?? '');
                    $bPose = (string) ($blk['pose'] ?? '');
                } else {
                    $parts = preg_split('/\s*[|:;]\s*/u', trim((string) $blk)) ?: [];
                    if (count($parts) < 2) {
                        continue;
                    }
                    $bName = $this->resolveSpeaker((string) $parts[0], $aliasAll) ?? '';
                    if ($bName === '') {
                        foreach ($parts as $part) {
                            $try = $this->resolveSpeaker((string) $part, $aliasAll);
                            if ($try) {
                                $bName = $try;
                                break;
                            }
                        }
                    }
                    $joined = mb_strtolower(implode(' ', $parts));
                    $bPos = str_contains($joined, 'kiri') ? 'kiri' : (str_contains($joined, 'kanan') ? 'kanan' : (str_contains($joined, 'tengah') ? 'tengah' : ''));
                    $bPose = str_contains($joined, 'duduk') ? 'duduk' : (str_contains($joined, 'berdiri') ? 'berdiri' : '');
                }
                if (! in_array($bName, $cast, true) || ! in_array($bPos, ['kiri', 'tengah', 'kanan'], true) || ! in_array($bPose, ['duduk', 'berdiri'], true) || isset($seenBlocking[$bName])) {
                    continue;
                }
                $seenBlocking[$bName] = true;
                $blocking[] = ['name' => $bName, 'posisi' => $bPos, 'pose' => $bPose];
            }
            if ($blocking === [] && preg_match('/\b(duduk|duduk di meja|duduk di kursi|sambil duduk)\b/iu', $sceneAction)) {
                $firstSeat = array_values(array_filter($cast, fn ($n) => $n !== 'Kasbon'))[0] ?? null;
                if ($firstSeat) {
                    $blocking[] = ['name' => $firstSeat, 'posisi' => 'kiri', 'pose' => 'duduk'];
                }
            }
            $denah = mb_substr($this->cleanWords((string) ($row['denah'] ?? '')), 0, 180);
            $scenes[] = [
                'title' => mb_substr(trim((string) ($row['title'] ?? 'Adegan '.($i + 1))) ?: 'Adegan '.($i + 1), 0, 60),
                'setting' => $setting,
                'denah' => $denah,
                'props' => array_slice($props, 0, 6),
                'blocking' => array_slice($blocking, 0, 4),
                'action' => $sceneAction,
                'cast' => $cast,
                'lines' => $lines,
                'fx' => $fx,
            ];
        }
        if (count($scenes) < 2) {
            throw new RuntimeException('Jumlah adegan yang valid kurang dari 2.');
        }
        if (count($scenes) > 8) {
            $scenes = array_slice($scenes, 0, 8);
        }

        return [
            'title' => $title,
            'concept' => $concept,
            'logline' => mb_substr(trim((string) ($raw['logline'] ?? $concept)), 0, 240),
            'scenes' => $scenes,
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>  $allowed
     * @return array<int,string>
     */
    private function mentionedCast(string $text, array $allowed): array
    {
        $extra = [
            'KR03' => ['bu tatik', 'tatik'], 'KR06' => ['pak rt', 'ketua rt'], 'KR10' => ['sidik'],
            'KR12' => ['pak wito', 'wito'], 'KR13' => ['pipit'], 'KR15' => ['rana'],
        ];
        $found = [];
        foreach ($allowed as $row) {
            $first = preg_split('/\s+/u', (string) $row['name'])[0] ?? '';
            $variants = array_merge([$row['name'], $row['real_name'] ?? '', $row['nickname'] ?? '', $first], $extra[$row['code']] ?? []);
            foreach ($variants as $variant) {
                $variant = trim((string) $variant);
                if (mb_strlen($variant) >= 3 && preg_match('/\b'.preg_quote($variant, '/').'\b/iu', $text)) {
                    $found[] = (string) $row['name'];
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<int,array<string,mixed>>  $allowed
     * @return array<string,string>
     */
    private function speakerAliases(array $allowed, bool $includeKasbon = false): array
    {
        $extra = [
            'KR03' => ['bu tatik', 'tatik', 'ibu taktik', 'ibu tatik'],
            'KR06' => ['pak rt', 'ketua rt', 'rapatno'],
            'KR09' => ['mbah', 'mbah sepoi'],
            'KR12' => ['pak wito', 'wito'],
            'KR13' => ['pipit'],
            'KR10' => ['sidik', 'dik sidik'],
        ];
        $alias = [];
        foreach ($allowed as $row) {
            if (! $includeKasbon && ($row['name'] ?? '') === 'Kasbon') {
                continue;
            }
            $first = preg_split('/\s+/u', (string) $row['name'])[0] ?? '';
            $variants = array_merge(
                [$row['name'], $row['real_name'] ?? '', $row['nickname'] ?? '', $first],
                $extra[$row['code']] ?? []
            );
            foreach ($variants as $variant) {
                $key = $this->aliasKey((string) $variant);
                if ($key !== '' && ! isset($alias[$key])) {
                    $alias[$key] = (string) $row['name'];
                }
            }
        }

        return $alias;
    }

    private function aliasKey(string $text): string
    {
        $key = mb_strtolower(trim($text));
        $key = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $key) ?? $key;

        return trim(preg_replace('/\s+/u', ' ', $key) ?? $key);
    }

    /** @param array<string,string> $aliases */
    private function resolveSpeaker(string $raw, array $aliases): ?string
    {
        $key = $this->aliasKey($raw);
        if ($key === '') {
            return null;
        }
        if (isset($aliases[$key])) {
            return $aliases[$key];
        }
        foreach ($aliases as $alias => $canonical) {
            if (mb_strlen($alias) >= 4 && preg_match('/\b'.preg_quote($alias, '/').'\b/u', $key)) {
                return $canonical;
            }
        }

        return null;
    }

    private function cleanWords(string $text): string
    {
        $text = str_replace(['"', '“', '”', '‘', '’', '(', ')'], ['', '', '', "'", "'", ' ', ' '], $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text, " \t\n\r\0\x0B.,;:-");
    }

    private function wordCount(string $text): int
    {
        $parts = preg_split('/\s+/u', trim($text)) ?: [];

        return count(array_filter($parts, fn ($w) => $w !== ''));
    }

    private function limitWords(string $text, int $max): string
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        if (count($words) > $max) {
            $words = array_slice($words, 0, max(1, $max));
            $text = implode(' ', $words);
        }
        $text = rtrim($text, ' ,;:-');
        if ($text === '') {
            return '';
        }
        if (! preg_match('/[.!?…]$/u', $text)) {
            $text .= '.';
        }

        return $text;
    }

    /**
     * Durasi standar episode 35–45 dtk: 5–6 scene, masing-masing 5–8 dtk.
     *
     * @param  array<string,mixed>  $plan
     * @return array<string,mixed>
     */
    private function withEpisodeDurations(array $plan, int $duration): array
    {
        $scenes = array_values((array) $plan['scenes']);
        $count = count($scenes);
        if ($count === 0) {
            return $plan;
        }
        $target = (float) max(35, min(45, $duration));
        $perScene = $target / $count;
        $durations = [];
        foreach ($scenes as $scene) {
            $words = array_sum(array_map(fn ($l) => $this->wordCount((string) $l['words']), $scene['lines']));
            $needed = 0.44 * $words + 1.25 + 0.18 * max(0, count($scene['lines']) - 1);
            $durations[] = max(5.0, min(8.0, max($perScene, $needed)));
        }
        $sum = array_sum($durations);
        $durations = array_map(fn ($d) => $d * $target / $sum, $durations);
        for ($pass = 0; $pass < 6; $pass++) {
            $durations = array_map(fn ($d) => max(5.0, min(8.0, $d)), $durations);
            $diff = $target - array_sum($durations);
            if (abs($diff) < 0.05) {
                break;
            }
            $step = $diff / $count;
            $durations = array_map(fn ($d) => $d + $step, $durations);
        }
        $durations = array_map(fn ($d) => round($d, 1), $durations);
        $diff = round($target - array_sum($durations), 1);
        if (abs($diff) >= 0.1) {
            for ($i = $count - 1; $i >= 0; $i--) {
                $cand = round($durations[$i] + $diff, 1);
                if ($cand >= 5.0 && $cand <= 8.0) {
                    $durations[$i] = $cand;
                    break;
                }
            }
        }
        foreach ($scenes as $i => &$scene) {
            $scene['duration_sec'] = $durations[$i] ?? round($perScene, 1);
        }
        unset($scene);
        $plan['scenes'] = $scenes;
        $plan['duration_sec'] = (int) round(array_sum(array_column($scenes, 'duration_sec')));
        $plan['style'] = (string) config('kriukarta.style');
        $plan['slogan'] = (string) config('kriukarta.slogan');

        return $plan;
    }

    /**
     * @param  array<string,mixed>  $plan
     * @return array<string,mixed>
     */
    private function withDurations(array $plan, int $duration, float $perScene): array
    {
        $scenes = array_values((array) $plan['scenes']);
        $count = count($scenes);
        $durations = [];
        foreach ($scenes as $i => $scene) {
            $words = array_sum(array_map(fn ($l) => $this->wordCount((string) $l['words']), $scene['lines']));
            $needed = 0.44 * $words + 1.25 + 0.18 * max(0, count($scene['lines']) - 1);
            $durations[$i] = max($perScene, $needed);
        }
        $sum = array_sum($durations);
        $target = max((float) $duration, $sum);
        $scaled = array_map(fn ($d) => round($d * $target / $sum, 1), $durations);
        $diff = round($target - array_sum($scaled), 1);
        if ($diff !== 0.0) {
            $scaled[$count - 1] = round($scaled[$count - 1] + $diff, 1);
        }
        foreach ($scenes as $i => &$scene) {
            $scene['duration_sec'] = $scaled[$i];
        }
        unset($scene);
        $plan['scenes'] = $scenes;
        $plan['duration_sec'] = (int) round(array_sum($scaled));
        $plan['style'] = (string) config('kriukarta.style');
        $plan['slogan'] = (string) config('kriukarta.slogan');

        return $plan;
    }

    /**
     * @param  array<int,array<string,mixed>>  $allowed
     * @return array<string,mixed>
     */
    private function fallback(string $title, string $concept, int $sceneCount, array $allowed): array
    {
        $names = array_column($allowed, 'name');
        $speakers = array_values(array_filter($names, fn (string $n) => $n !== 'Kasbon'));
        if (count($speakers) < 2) {
            foreach (['Jebri Kilat', 'Bu Taktik'] as $extra) {
                if (! in_array($extra, $speakers, true)) {
                    $speakers[] = $extra;
                }
            }
            $names = array_values(array_unique(array_merge($names, $speakers)));
        }
        [$a, $b] = [$speakers[0], $speakers[1]];
        $hasKasbon = in_array('Kasbon', $names, true);
        $templates = [
            ['setting' => 'warung', 'title' => 'Ide Cepat', 'action' => "{$a} menunjuk ponsel dengan yakin, {$b} menyilangkan tangan curiga.", 'lines' => [['speaker' => $a, 'words' => 'Tenang, aku punya ide cepat!'], ['speaker' => $b, 'words' => 'Cepat katanya, repotnya lama.']], 'fx' => ''],
            ['setting' => 'gang', 'title' => 'Percobaan', 'action' => "{$a} berjalan cepat sambil memegang HP, {$b} menggeleng sambil menahan tawa.", 'lines' => [['speaker' => $a, 'words' => 'Lihat, pasti beres!'], ['speaker' => $b, 'words' => 'Kalimat itu yang bikin repot.']], 'fx' => ''],
            ['setting' => 'halaman', 'title' => 'Akibatnya', 'action' => "{$a} membeku salah tingkah, {$b} menunjuk hasil kekacauan di depannya.", 'lines' => [['speaker' => $a, 'words' => 'Lho, kok jadi begini?'], ['speaker' => $b, 'words' => 'Kan sudah dibilang.']], 'fx' => ''],
            ['setting' => 'warung', 'title' => 'Punchline', 'action' => "{$b} tersenyum bijak, {$a} menggaruk kepala pasrah.", 'lines' => [['speaker' => $b, 'words' => 'Namanya juga usaha.'], ['speaker' => $a, 'words' => 'Besok aku mikir dulu.']], 'fx' => ''],
        ];
        $scenes = [];
        for ($i = 0; $i < $sceneCount; $i++) {
            $index = $i === 0 ? 0 : ($i === $sceneCount - 1 ? 3 : (1 + (($i - 1) % 2)));
            $row = $templates[$index] ?? $templates[0];
            $cast = array_values(array_filter(array_merge([$row['lines'][0]['speaker'], $row['lines'][1]['speaker']], $hasKasbon ? ['Kasbon'] : [])));
            $scenes[] = [
                'title' => $row['title'], 'setting' => $row['setting'], 'action' => $row['action'],
                'denah' => '', 'props' => [], 'blocking' => [],
                'cast' => array_values(array_unique($cast)), 'lines' => $row['lines'], 'fx' => $row['fx'],
            ];
        }

        return ['title' => $title, 'concept' => $concept, 'logline' => $concept, 'scenes' => $scenes, 'source' => 'fallback'];
    }
}
