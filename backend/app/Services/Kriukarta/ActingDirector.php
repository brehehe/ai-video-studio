<?php

namespace App\Services\Kriukarta;

/**
 * Sutradara akting deterministik: memastikan kontinuitas pemeran, properti melekat pada pemiliknya,
 * emosi/gerak sesuai konteks, kamera otomatis, dan reaksi pendengar. Qwen tetap memasok ide lokasi
 * dasar, tetapi keputusan visual kritis tidak dibiarkan acak.
 */
class ActingDirector
{
    private const LOCATION_KEYWORDS = [
        'balai warga' => 'balai-warga', 'balai desa' => 'balai-warga', 'halte' => 'halte', 'warung' => 'warung',
        'pasar' => 'pasar', 'kedai kopi' => 'kedai-kopi', 'warkop' => 'kedai-kopi', 'bakso' => 'bakso',
        'sekolah' => 'sekolah', 'kelas' => 'kelas', 'kantin' => 'kantin', 'kantor' => 'kantor',
        'ruang rapat' => 'ruang-rapat', 'dapur' => 'dapur', 'kamar mandi' => 'kamar-mandi', 'ruang tamu' => 'ruang-tamu',
        'ruang makan' => 'ruang-makan', 'halaman' => 'halaman', 'teras' => 'teras', 'garasi' => 'garasi',
        'gang' => 'gang', 'jalan' => 'jalan', 'pertigaan' => 'pertigaan', 'lapangan' => 'lapangan',
        'jembatan' => 'jembatan', 'pos ronda' => 'pos-ronda', 'minimarket' => 'minimarket', 'toko buah' => 'toko-buah',
        'laundry' => 'laundry', 'bengkel' => 'bengkel', 'restoran' => 'restoran', 'warteg' => 'warteg',
        'terminal' => 'terminal', 'sawah' => 'sawah', 'sungai' => 'sungai', 'kebun' => 'kebun',
        'pegunungan' => 'pegunungan', 'gerbang' => 'gerbang', 'alun-alun' => 'alun-alun', 'klinik' => 'klinik',
        'rumah sakit' => 'rumah-sakit', 'bank' => 'bank', 'atap' => 'atap', 'kos' => 'kos', 'angkringan' => 'angkringan',
    ];

    public function __construct(
        private readonly AssetCatalog $catalog,
        private readonly CharacterResolver $resolver,
    ) {}

    /**
     * @param array<int,array<string,mixed>> $segments
     * @param array<int,array<string,mixed>> $shots
     * @param array<string,mixed> $extensions
     * @return array{shots:array<int,array<string,mixed>>,report:array<string,mixed>}
     */
    public function direct(string $title, string $narrative, array $segments, array $shots, array $extensions): array
    {
        $segments = array_values($segments);
        $shots = array_values($shots);
        $fullText = $title.' '.$narrative.' '.implode(' ', array_map(fn ($s) => ($s['raw_text'] ?? '').' '.($s['action_hint'] ?? ''), $segments));
        $lower = mb_strtolower($fullText);

        // 1. Global cast order (stabil antar-shot)
        $castOrder = [];
        foreach ($segments as $seg) {
            $text = ($seg['raw_text'] ?? '').' '.($seg['action_hint'] ?? '');
            foreach ($this->resolver->mentioned($text) as $id) {
                if (! in_array($id, $castOrder, true)) {
                    $castOrder[] = $id;
                }
            }
            if ((int) ($seg['speaker'] ?? -1) >= 0 && ! in_array((int) $seg['speaker'], $castOrder, true)) {
                $castOrder[] = (int) $seg['speaker'];
            }
        }
        if (! $castOrder) {
            $castOrder = [0];
        }

        // 2. Lokasi & cuaca persisten
        $forcedWeather = $this->detectWeather($fullText);
        $initialLocation = $this->detectLocation(mb_strtolower($segments[0]['raw_text'] ?? '')) ?? (string) ($shots[0]['lokasi'] ?? 'warung');
        if (str_contains(mb_strtolower($title.' '.$narrative), 'halte')) {
            $initialLocation = 'halte';
        }
        $currentLocation = $initialLocation;

        // 3. Properti keluarga (payung/permen) + persistensi
        $hasPayung = in_array('payung', $extensions['families'] ?? [], true);
        $holeKnown = (bool) preg_match('/\b(bolong|lubang)\w*/iu', $fullText);
        $hasRain = (bool) preg_match('/\b(hujan|air|tetes|plok|hidung)\w*/iu', $fullText);
        $firstPayung = null;
        $ownerActor = null;
        if ($hasPayung) {
            foreach ($segments as $i => $seg) {
                if (preg_match('/\bpayung\w*/iu', ($seg['raw_text'] ?? '').' '.($seg['action_hint'] ?? '').' '.($seg['display_text'] ?? ''))) {
                    $firstPayung = $i;
                    $m = $this->resolver->mentioned(($seg['raw_text'] ?? '').' '.($seg['action_hint'] ?? ''));
                    if ($m) {
                        $ownerActor = $m[0];
                    }
                    break;
                }
            }
            if ($firstPayung === null) {
                $firstPayung = 0;
            }
            $ownerActor ??= $castOrder[0];
        }
        $hasPermen = in_array('permen', $extensions['families'] ?? [], true);
        $firstPermen = null;
        if ($hasPermen) {
            foreach ($segments as $i => $seg) {
                if (preg_match('/\bpermen\w*/iu', ($seg['raw_text'] ?? '').' '.($seg['display_text'] ?? ''))) {
                    $firstPermen = $i;
                    break;
                }
            }
        }
        $persistentPayungState = $holeKnown ? 'leaking' : 'open';

        // 4. Sulap tiap shot
        $introduced = [];
        $reportSegments = [];
        $out = [];
        $count = count($shots);
        $lastShotForTail = null;
        $lastSpeaker = -1;
        foreach ($shots as $i => $shot) {
            $seg = $segments[$i] ?? $segments[count($segments) - 1] ?? [];
            $raw = (string) ($seg['raw_text'] ?? ($shot['teks'] ?? ''));
            $actionHint = (string) ($seg['action_hint'] ?? '');
            $display = (string) ($seg['display_text'] ?? ($shot['teks'] ?? ''));
            $segText = mb_strtolower($raw.' '.$actionHint.' '.$display);
            $speaker = (int) ($seg['speaker'] ?? -1);

            // lokasi
            $loc = $this->detectLocation(mb_strtolower($raw.' '.$actionHint));
            if ($loc !== null) {
                $currentLocation = $loc;
            }

            // pemeran hadir
            $mentions = $this->resolver->mentioned($raw.' '.$actionHint.' '.$display);
            if ($speaker >= 0) {
                $mentions[] = $speaker;
            }
            foreach ($mentions as $id) {
                if (! in_array($id, $introduced, true)) {
                    $introduced[] = $id;
                }
            }
            if ($firstPayung !== null && $i >= $firstPayung && $ownerActor !== null && ! in_array($ownerActor, $introduced, true)) {
                $introduced[] = $ownerActor;
            }
            $sceneCast = $introduced ?: [$castOrder[0] ?? 0];
            if (count($sceneCast) > 2) {
                $candidates = [];
                if ($speaker >= 0) {
                    $candidates[] = $speaker;
                }
                foreach ($mentions as $m) {
                    if (! in_array($m, $candidates, true)) {
                        $candidates[] = $m;
                    }
                }
                foreach (array_reverse($sceneCast) as $m) {
                    if (! in_array($m, $candidates, true)) {
                        $candidates[] = $m;
                    }
                }
                $sceneCast = array_slice($candidates, 0, 2);
            }
            $sceneCast = array_values(array_intersect($castOrder, $sceneCast));
            if (! $sceneCast) {
                $sceneCast = [$castOrder[0] ?? 0];
            }
            $sceneCast = array_slice($sceneCast, 0, 2);
            $speakerInScene = ($speaker >= 0 && in_array($speaker, $sceneCast, true)) ? $speaker : -1;
            if (($seg['type'] ?? 'narration') !== 'dialogue') {
                $speakerInScene = -1;
            }
            $primary = $speakerInScene >= 0 ? $speakerInScene : ($mentions[0] ?? $sceneCast[0]);
            if (! in_array($primary, $sceneCast, true)) {
                $primary = $sceneCast[0];
            }

            // properti keluarga persisten
            $propFamily = null;
            $propStates = null;
            $propOwner = null;
            $propLeaking = false;
            if ($firstPayung !== null && $i >= $firstPayung) {
                $propFamily = 'payung';
                $propOwner = $ownerActor ?? $primary;
                if ($i === $firstPayung && preg_match('/\b(membuka|buka)\w*\s+payung/iu', $segText)) {
                    $propStates = [
                        ['at_progress' => 0.0, 'state' => 'closed'],
                        ['at_progress' => 0.22, 'state' => 'opening'],
                        ['at_progress' => 0.55, 'state' => $persistentPayungState],
                    ];
                } elseif (preg_match('/\b(menutup|tutup)\w*\s+payung/iu', $segText)) {
                    $propStates = [
                        ['at_progress' => 0.0, 'state' => $persistentPayungState],
                        ['at_progress' => 0.5, 'state' => 'closing'],
                        ['at_progress' => 0.9, 'state' => 'closed'],
                    ];
                } else {
                    $state = $persistentPayungState;
                    if ($holeKnown && ! $hasRain && preg_match('/\b(bolong|lubang)\w*/iu', $segText)) {
                        $state = 'open_hole';
                    }
                    $propStates = [['at_progress' => 0.0, 'state' => $state]];
                }
                $propLeaking = $holeKnown;
                // Pastikan pemilik properti ikut di adegan
                if ($propOwner !== null && ! in_array($propOwner, $sceneCast, true)) {
                    $sceneCast[] = $propOwner;
                    $sceneCast = array_values(array_intersect($castOrder, $sceneCast));
                    $sceneCast = array_slice($sceneCast, 0, 2);
                }
            } elseif ($hasPermen && $firstPermen !== null && $i >= $firstPermen && preg_match('/\bpermen\w*/iu', $segText)) {
                $propFamily = 'permen';
                $propOwner = $primary;
                $propStates = [['at_progress' => 0.0, 'state' => 'cluster']];
            }
            // Properi katalog generik hanya jika disebut di segmen ini
            $bendaKey = '';
            if ($propFamily === null) {
                $matches = $this->catalog->propertyCandidates($raw.' '.$actionHint.' '.$display);
                foreach ($matches as $m) {
                    if (str_starts_with($m, 'ext/')) {
                        continue;
                    }
                    $bendaKey = $m;
                    break;
                }
            }

            // Gerak & emosi akting
            $emotion = $this->emotionFor($segText, $display, $speakerInScene, $seg, $primary);
            $motion = $this->motionFor($segText, $display, $speakerInScene, $seg, $primary, $sceneCast);
            $actorOverrides = [];
            if ($speakerInScene >= 0) {
                foreach ($sceneCast as $a) {
                    if ($a === $speakerInScene) {
                        continue;
                    }
                    $actorOverrides[$a] = [
                        'emotion' => $this->listenerEmotion($speakerInScene, $segText, $display),
                        'motion' => 'menoleh',
                        'react' => true,
                    ];
                }
            } elseif (count($sceneCast) === 2) {
                $secondary = $sceneCast[1] === $primary ? $sceneCast[0] : $sceneCast[1];
                $actorOverrides[$secondary] = ['emotion' => 'normal', 'motion' => 'menoleh', 'react' => false];
            }

            // Efek komedi/visual berdasarkan konteks (hemat & relevan)
            // Hindari tempelan teks aksi/emosi (mis. "TANYA", "HA!", "Zzz").
            $effect = '';
            if ($speakerInScene >= 0 && preg_match('/\b(sengaja|bangg|sombong|tahu)\w*/iu', $display)) {
                $effect = 'kilau-1';
            }

            // Kamera otomatis
            $camera = $this->cameraFor($i, $count, $segText, $display, $speakerInScene, $sceneCast, $primary, $propFamily, $propOwner, $currentLocation, $actionHint);
            [$focusX, $focusY] = $this->focusFor($camera, $primary, $sceneCast, $propFamily, $propOwner, $currentLocation);

            $shot['pemeran'] = $sceneCast;
            $shot['suara'] = $speakerInScene;
            $shot['lokasi'] = $currentLocation;
            $shot['cahaya'] = $forcedWeather;
            $shot['gerak'] = $motion;
            $shot['emosi'] = $emotion;
            $shot['benda'] = $propFamily ? ('ext/'.$propFamily) : $bendaKey;
            $shot['efek'] = $effect;
            $shot['kamera'] = $camera;
            $shot['camera_focus'] = ['x' => $focusX, 'y' => $focusY];
            $shot['teks'] = $display;
            $shot['spoken'] = (string) ($seg['spoken_text'] ?? $display);
            $shot['segment_seq'] = (int) ($seg['seq'] ?? $i);
            $shot['prop_family'] = $propFamily;
            $shot['prop_owner'] = $propOwner;
            $shot['prop_states'] = $propStates;
            $shot['prop_leaking'] = $propLeaking;
            $shot['actor_overrides'] = $actorOverrides;
            $shot['primary_actor'] = $primary;
            $shot['action_hint'] = $actionHint ?: null;
            $shot['tail_reaction'] = null;
            $out[] = $shot;
            if ($speakerInScene >= 0) {
                $lastSpeaker = $speakerInScene;
            }
            $lastShotForTail = count($out) - 1;
            $reportSegments[] = ['seq' => $i, 'cast' => $sceneCast, 'speaker' => $speakerInScene, 'emotion' => $emotion, 'motion' => $motion, 'prop' => $propFamily, 'camera' => $camera];
        }

        // 5. Reaksi penutup 0.8 dtk pada shot terakhir (jika ada 2 aktor)
        if ($lastShotForTail !== null && count($out[$lastShotForTail]['pemeran']) >= 2) {
            $last = &$out[$lastShotForTail];
            $listener = null;
            foreach ($last['pemeran'] as $a) {
                if ($a !== $last['suara']) {
                    $listener = $a;
                    break;
                }
            }
            if ($listener !== null) {
                $last['tail_reaction'] = [
                    'duration_sec' => 0.8,
                    'listener_actor' => $listener,
                    'listener_emotion' => 'kesal',
                    'listener_motion' => 'menoleh',
                    'speaker_actor' => $last['suara'],
                    'speaker_emotion' => 'licik',
                ];
            }
            unset($last);
        }

        $missing = $this->catalog->missingPropertyHints($fullText);
        // missing yang sudah tersedia sebagai ekstensi tidak dihitung
        if ($hasPayung) {
            $missing = array_values(array_diff($missing, ['payung']));
        }
        if ($hasPermen) {
            $missing = array_values(array_diff($missing, ['permen']));
        }

        return [
            'shots' => $out,
            'report' => [
                'cast_order' => $castOrder,
                'location' => $currentLocation,
                'weather' => $forcedWeather,
                'props' => array_values(array_filter([$hasPayung ? 'payung' : null, $hasPermen ? 'permen' : null])),
                'hole_known' => $holeKnown,
                'segments' => $reportSegments,
                'missing_assets' => $missing,
            ],
        ];
    }

    private function detectWeather(string $text): string
    {
        $t = mb_strtolower($text);
        $map = ['hujan' => 'hujan', 'mendung' => 'mendung', 'pagi' => 'pagi', 'siang' => 'siang', 'sore' => 'sore', 'malam' => 'malam'];
        $best = null;
        $bestPos = PHP_INT_MAX;
        foreach ($map as $needle => $weather) {
            if (preg_match('/\b'.$needle.'\b/u', $t, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $bestPos) {
                $bestPos = $m[0][1];
                $best = $weather;
            }
        }

        return $best ?? 'pagi';
    }

    private function detectLocation(string $text): ?string
    {
        foreach (self::LOCATION_KEYWORDS as $needle => $location) {
            if (preg_match('/\b'.preg_quote($needle, '/').'\b/u', $text)) {
                return $location;
            }
        }

        return null;
    }

    private function emotionFor(string $segText, string $display, int $speaker, array $seg, int $primary): string
    {
        if (preg_match('/\b(ngantuk|tidur|kantuk)\b/iu', $segText)) {
            return 'mengantuk';
        }
        if (preg_match('/\b(tertawa)\b/iu', $segText) && ! str_contains($display, '?')) {
            return 'tertawa';
        }
        if (preg_match('/\b(sengaja|bangg|sombong|sok tahu|tahu kapan)\b/iu', $segText.$display)) {
            return 'licik';
        }
        if (preg_match('/\b(bolong|lubang)\b/iu', $segText) || str_contains($display, '?')) {
            return $speaker === 1 ? 'curiga' : ($speaker >= 0 ? 'bingung' : 'curiga');
        }
        if (preg_match('/\b(marah|kesal|jengkel)\b/iu', $segText)) {
            return 'kesal';
        }
        if (preg_match('/\b(kaget|terkejut)\b/iu', $segText)) {
            return 'kaget';
        }
        if (preg_match('/\b(sedih|menangis)\b/iu', $segText)) {
            return 'sedih';
        }
        if (preg_match('/\b(takut)\b/iu', $segText)) {
            return 'takut';
        }
        if (preg_match('/\b(malu)\b/iu', $segText)) {
            return 'malu';
        }
        if (preg_match('/\b(bingung|terdiam|diam)\b/iu', $segText)) {
            return 'bingung';
        }
        if (preg_match('/\b(senyum|senang|bahagia|gembira)\b/iu', $segText)) {
            return 'senang';
        }
        if (preg_match('/\b(membuka payung|buka payung)\b/iu', $segText)) {
            return 'senang';
        }
        if (($seg['type'] ?? 'narration') === 'dialogue' && str_contains($display, '?') && $speaker === 1) {
            return 'curiga';
        }

        return 'normal';
    }

    private function motionFor(string $segText, string $display, int $speaker, array $seg, int $primary, array $sceneCast): string
    {
        if (preg_match('/\b(membuka|buka)\w*\s+payung/iu', $segText)) {
            return 'buka-payung';
        }
        if (preg_match('/\btertawa\b/iu', $segText)) {
            return 'tertawa';
        }
        if (preg_match('/\b(menyeret|menyeret kursi|membawa|mengangkat)\b/iu', $segText)) {
            return 'bawa-barang';
        }
        if (preg_match('/\b(duduk)\b/iu', $segText)) {
            return 'duduk';
        }
        if (preg_match('/\b(menunjuk)\b/iu', $segText)) {
            return 'menunjuk';
        }
        if (preg_match('/\b(bolong|lubang|payung)\b/iu', $segText) && str_contains($display, '?') && $speaker >= 0) {
            return 'menunjuk';
        }
        if (preg_match('/\b(mengangkat alis|bangg|sombong)\b/iu', $segText)) {
            return 'mengangkat-alis';
        }
        if (preg_match('/\b(menghindar|menghindari|menghindari tetesan)\b/iu', $segText)) {
            return 'menghindar';
        }
        if (preg_match('/\b(mengusap wajah)\b/iu', $segText)) {
            return 'mengusap-wajah';
        }
        if (preg_match('/\b(mengangkat bahu)\b/iu', $segText)) {
            return 'mengangkat-bahu';
        }
        if (preg_match('/\b(menoleh|menatap|melihat|menoleh ke)\b/iu', $segText)) {
            return 'menoleh';
        }
        if (preg_match('/\b(mengangguk)\b/iu', $segText)) {
            return 'menunduk';
        }
        if (preg_match('/\b(makan)\b/iu', $segText)) {
            return 'makan';
        }
        if (preg_match('/\b(minum)\b/iu', $segText)) {
            return 'minum';
        }
        if (preg_match('/\b(bayar|membayar)\b/iu', $segText)) {
            return 'bayar';
        }
        if ($speaker >= 0 && str_contains($display, '?')) {
            return 'menoleh';
        }
        if (count($sceneCast) > 1) {
            return 'menoleh';
        }

        return 'berdiri';
    }

    private function listenerEmotion(int $speaker, string $segText, string $display): string
    {
        if ($speaker === 1) {
            // Nala bertanya -> Bu Taktik mendengarkan dengan senyum tahu
            return 'senang';
        }
        if (preg_match('/\b(tertawa)\b/iu', $segText) || str_contains($display, 'tahu')) {
            // Nala mendengar jawaban percaya diri Bu Taktik
            return 'curiga';
        }
        if (str_contains($display, '?')) {
            return 'bingung';
        }

        return 'curiga';
    }

    private function cameraFor(int $i, int $count, string $segText, string $display, int $speaker, array $sceneCast, int $primary, ?string $propFamily, ?int $propOwner, string $location, string $actionHint): string
    {
        if ($i === 0) {
            return 'diam';
        }
        if ($propFamily === 'payung' && preg_match('/\b(bolong|lubang|bagian tengah)\b/iu', $segText)) {
            return 'detail';
        }
        if (preg_match('/\b(tertawa)\b/iu', $segText) || ($speaker >= 0 && preg_match('/\b(sengaja|tahu kapan|bangg)\b/iu', $display))) {
            return 'reaksi';
        }
        if ($i === $count - 1 && $speaker >= 0) {
            return 'reaksi';
        }
        if ($propFamily === 'payung' && preg_match('/\b(membuka|buka)\w*\s+payung/iu', $segText)) {
            return 'mendekat';
        }
        if ($speaker >= 0) {
            return 'mendekat';
        }

        return 'diam';
    }

    /** @return array{0:float,1:float} */
    private function focusFor(string $camera, int $primary, array $sceneCast, ?string $propFamily, ?int $propOwner, string $location): array
    {
        $staging = \App\Services\Kriukarta\LocationStaging::for($location, max(1, count($sceneCast)));
        $x = $staging['x'][0] ?? 360;
        $scale = $staging['scale'][0] ?? 1.3;
        if (count($sceneCast) >= 2) {
            $idx = array_search($primary, $sceneCast, true);
            $idx = $idx === false ? 0 : (int) $idx;
            $x = $staging['x'][$idx] ?? 360;
            $scale = $staging['scale'][$idx] ?? $scale;
        }
        if ($camera === 'detail' && $propFamily === 'payung') {
            $ownerIdx = $propOwner !== null ? array_search($propOwner, $sceneCast, true) : false;
            $ownerIdx = $ownerIdx === false ? 0 : (int) $ownerIdx;
            $ox = $staging['x'][$ownerIdx] ?? 360;
            $os = $staging['scale'][$ownerIdx] ?? $scale;
            // Fokus ke kanopi/lubang di atas tangan pemilik payung
            return [round($ox + 40 * $os, 1), round($staging['floor_y'] - 430 * $os, 1)];
        }
        if (in_array($camera, ['reaksi', 'mendekat'], true)) {
            return [round($x, 1), round($staging['floor_y'] - 250 * $scale, 1)];
        }

        return [360.0, 620.0];
    }
}
