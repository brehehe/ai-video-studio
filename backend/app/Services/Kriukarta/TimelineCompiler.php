<?php

namespace App\Services\Kriukarta;

use App\Models\KkExtension;
use App\Models\KkRevision;
use RuntimeException;

class TimelineCompiler
{
    private const LEAD_SILENCE = 0.30;
    private const TAIL_SILENCE = 0.30;
    private const REACTION_TAIL = 0.80;
    private const PAUSE_SAME = 0.14;
    private const PAUSE_SPEAKER = 0.24;
    private const PAUSE_REACTION = 0.32;

    public function __construct(
        private readonly AssetCatalog $catalog,
        private readonly SubtitleBuilder $subtitles,
    ) {}

    /**
     * @param array<int,array<string,mixed>> $segments
     * @param array<int,array<string,mixed>> $shots
     * @param array<int,array<string,mixed>> $voiceSnapshots
     * @return array<string,mixed>
     */
    public function compile(KkRevision $revision, array $segments, array $shots, array $voiceSnapshots): array
    {
        $fps = (int) config('kriukarta.fps', 24);
        $sr = (int) config('kriukarta.sample_rate', 48000);
        $samplesPerFrame = intdiv($sr, $fps);
        $cursor = (int) round(self::LEAD_SILENCE * $sr);
        $timelineSegments = [];
        $cues = [];
        $prevSpeaker = null;

        foreach ($segments as $i => $segment) {
            $seq = (int) $segment['seq'];
            $audioRel = (string) ($segment['audio_path'] ?? '');
            $abs = KriukartaPaths::absolutePrivate($audioRel);
            if (! is_file($abs)) {
                throw new RuntimeException('SEGMENT_AUDIO_MISSING:'.$seq);
            }
            $metaPath = preg_replace('/\.wav$/i', '.json', $abs);
            $meta = is_file($metaPath) ? json_decode((string) file_get_contents($metaPath), true) : [];
            $meta = is_array($meta) ? $meta : [];
            $duration = (float) ($meta['duration_sec'] ?? AudioTools::duration($abs));
            $samples = (int) ($meta['samples'] ?? AudioTools::samples48k($abs));
            if ($samples <= 0 || $duration <= 0) {
                throw new RuntimeException('SEGMENT_AUDIO_EMPTY:'.$seq);
            }
            if ($prevSpeaker !== null) {
                $speaker = (int) $segment['speaker'];
                $prevText = (string) ($segments[$i - 1]['display_text'] ?? '');
                $pause = $speaker !== $prevSpeaker ? self::PAUSE_SPEAKER : self::PAUSE_SAME;
                if (preg_match('/[?!…]$/u', trim($prevText))) {
                    $pause = max($pause, self::PAUSE_REACTION);
                }
                $cursor += (int) round($pause * $sr);
            }
            $startSample = $cursor;
            $endSample = $cursor + $samples;
            $cursor = $endSample;
            $prevSpeaker = (int) $segment['speaker'];
            $startSec = $startSample / $sr;
            $endSec = $endSample / $sr;
            $alignment = $meta['alignment'] ?? $meta['normalized_alignment'] ?? null;
            $words = $this->subtitles->words((string) $segment['display_text'], $startSec, $duration, is_array($alignment) ? $alignment : null);
            foreach ($this->subtitles->cards($seq, $words, $startSec, $endSec) as $card) {
                $cues[] = $card;
            }
            $timelineSegments[] = [
                'seq' => $seq,
                'id' => $segment['id'],
                'speaker' => (int) $segment['speaker'],
                'speaker_role' => $voiceSnapshots[$seq]['role_slug'] ?? ($segment['voice_snapshot']['role_slug'] ?? 'narator'),
                'voice_name' => $voiceSnapshots[$seq]['voice_name'] ?? ($segment['voice_snapshot']['voice_name'] ?? 'Narator'),
                'provider' => $voiceSnapshots[$seq]['provider'] ?? ($segment['voice_snapshot']['provider'] ?? null),
                'display_text' => (string) $segment['display_text'],
                'spoken_text' => (string) $segment['spoken_text'],
                'wav' => $audioRel,
                'sample_start' => $startSample,
                'sample_end' => $endSample,
                'start_sec' => round($startSec, 4),
                'end_sec' => round($endSec, 4),
                'duration_sec' => round($duration, 4),
                'alignment_quality' => $meta['alignment_quality'] ?? 'estimated',
                'cache_hit' => (bool) ($segment['cache_hit'] ?? false),
                'cost_estimate' => (float) ($segment['cost_estimate'] ?? 0),
                'cost_actual' => $segment['cost_actual'] ?? null,
                'alignment' => $alignment,
            ];
        }
        usort($cues, fn ($a, $b) => $a['start'] <=> $b['start'] ?: $a['segment_seq'] <=> $b['segment_seq']);
        $lastEnd = 0.0;
        foreach ($cues as &$cue) {
            if ($cue['start'] < $lastEnd) {
                $cue['start'] = round($lastEnd, 4);
            }
            if ($cue['end'] <= $cue['start']) {
                $cue['end'] = round($cue['start'] + 0.08, 4);
            }
            $lastEnd = $cue['end'];
        }
        unset($cue);

        $speechEndSample = $cursor;
        $totalSamplesWithTail = $speechEndSample + (int) round((self::TAIL_SILENCE + self::REACTION_TAIL) * $sr);
        $frames = max(1, (int) ceil($totalSamplesWithTail / $samplesPerFrame));
        $totalSamples = $frames * $samplesPerFrame;
        $durationTotal = $frames / $fps;

        $shotsBySeq = [];
        foreach ($shots as $shot) {
            $shotsBySeq[(int) $shot['seq']] = $shot;
        }
        $count = count($timelineSegments);
        $timelineShots = [];
        $sfxEvents = [];
        $soundMap = $this->catalog->sounds();
        $props = $this->catalog->props();
        $effectsBase = [];
        foreach (json_decode((string) file_get_contents(KriukartaPaths::assetPath('06_Efek/daftar.json')), true) ?: [] as $fxRow) {
            $effectsBase[$fxRow['nama']] = $fxRow['file'];
        }
        $extensions = KkExtension::query()->where('team_id', $revision->team_id)->get()->keyBy(fn ($e) => $e->family.'/'.$e->state);
        $music = $this->musicChoice($revision);
        $ambience = $this->ambienceChoice($shotsBySeq);
        $actorsInfo = $this->catalog->actors();
        $lastPropFamily = null;

        foreach ($timelineSegments as $i => $ts) {
            $seq = $ts['seq'];
            $segShot = $shotsBySeq[$seq] ?? null;
            if (! $segShot) {
                throw new RuntimeException('SHOT_MISSING:'.$seq);
            }
            $startFrame = $i === 0 ? 0 : (int) round($ts['sample_start'] * $fps / $sr);
            $endFrame = $i === $count - 1 ? $frames : (int) round(($timelineSegments[$i + 1]['sample_start']) * $fps / $sr);
            if ($endFrame <= $startFrame) {
                $endFrame = $startFrame + 1;
            }
            if ($i === $count - 1) {
                $endFrame = $frames;
            }
            $startFrame = min($startFrame, $frames - 1);
            $endFrame = min($endFrame, $frames);

            $location = (string) ($segShot['lokasi'] ?? 'warung');
            $actorIds = array_values(array_map('intval', $segShot['pemeran'] ?? [0]));
            $actorIds = array_slice($actorIds ?: [0], 0, 2);
            $together = count($actorIds) >= 2;
            $stage = LocationStaging::for($location, count($actorIds));
            $actorOverrides = (array) ($segShot['actor_overrides'] ?? []);
            $propFamily = $segShot['prop_family'] ?? null;
            $propOwner = isset($segShot['prop_owner']) ? (int) $segShot['prop_owner'] : ($actorIds[0] ?? 0);
            $actors = [];
            foreach ($actorIds as $ai => $actorId) {
                $actor = $actorsInfo[$actorId] ?? $actorsInfo[0];
                $isPet = $actor['kind'] === 'pet';
                $override = $actorOverrides[$actorId] ?? null;
                $motion = (string) ($override['motion'] ?? ($segShot['gerak'] ?? 'berdiri'));
                $emotion = (string) ($override['emotion'] ?? ($segShot['emosi'] ?? 'normal'));
                if ($together) {
                    $view = $ai === 0 ? 'tiga-kanan' : 'tiga-kiri';
                } else {
                    $view = ($propFamily === 'payung' && ($segShot['gerak'] ?? '') === 'buka-payung') ? 'tiga-kanan' : 'depan';
                }
                $x = $stage['x'][$ai] ?? 360;
                $scale = $stage['scale'][$ai] ?? 1.3;
                if ($isPet) {
                    $scale *= 0.86;
                }
                $actors[] = [
                    'id' => $actorId,
                    'slug' => $actor['slug'],
                    'name' => $actor['name'],
                    'kind' => $actor['kind'],
                    'x' => $x,
                    'y' => $stage['floor_y'],
                    'scale' => $scale,
                    'view' => $view,
                    'motion' => $motion,
                    'emotion' => $emotion,
                    'wear' => 'harian',
                    'speaking' => (int) ($segShot['suara'] ?? -1) === $actorId,
                    'reacting' => (bool) ($override['react'] ?? false),
                    'is_primary' => $actorId === (int) ($segShot['primary_actor'] ?? ($actorIds[0] ?? 0)),
                ];
            }
            $propsOut = [];
            if (! empty($propFamily)) {
                $states = [];
                foreach ((array) ($segShot['prop_states'] ?? [['at_progress' => 0.0, 'state' => 'open']]) as $st) {
                    $stateName = (string) ($st['state'] ?? 'open');
                    $row = $extensions->get($propFamily.'/'.$stateName);
                    if (! $row) {
                        continue;
                    }
                    $states[] = [
                        'at_progress' => (float) ($st['at_progress'] ?? 0.0),
                        'state' => $stateName,
                        'slug' => $row->slug,
                        'private_file' => $row->private_path,
                        'label' => $row->meta['label'] ?? $stateName,
                    ];
                }
                if ($states) {
                    $propsOut[] = [
                        'id' => 'p1',
                        'family' => $propFamily,
                        'asset' => 'ext/'.$propFamily,
                        'file' => null,
                        'states' => $states,
                        'owner_actor_id' => $propOwner,
                        'anchor' => 'tangan-R',
                        'at_frame' => $startFrame + 2,
                        'leaking' => (bool) ($segShot['prop_leaking'] ?? false),
                        'scale' => 1.0,
                    ];
                }
                $lastPropFamily = $propFamily;
            } elseif (($segShot['benda'] ?? '') !== '') {
                $assetKey = (string) $segShot['benda'];
                if ($assetKey === 'ext/permen') {
                    $row = $extensions->get('permen/cluster');
                    if ($row) {
                        $propsOut[] = [
                            'id' => 'p1', 'family' => 'permen', 'asset' => 'ext/permen', 'file' => null,
                            'states' => [['at_progress' => 0.0, 'state' => 'cluster', 'slug' => $row->slug, 'private_file' => $row->private_path, 'label' => 'Permen']],
                            'owner_actor_id' => (int) ($segShot['prop_owner'] ?? ($actorIds[0] ?? 0)), 'anchor' => 'tangan-R', 'at_frame' => $startFrame + 4, 'scale' => 1.0,
                        ];
                    }
                } elseif (isset($props[$assetKey])) {
                    $propsOut[] = [
                        'id' => 'p1',
                        'asset' => $assetKey,
                        'file' => $props[$assetKey],
                        'owner_actor_id' => (int) ($segShot['prop_owner'] ?? ($actorIds[0] ?? 0)),
                        'anchor' => 'tangan-R',
                        'at_frame' => $startFrame + 5,
                        'scale' => 1.0,
                    ];
                }
            }
            $fxOut = [];
            if (($segShot['efek'] ?? '') !== '') {
                $fxName = (string) $segShot['efek'];
                if (isset($effectsBase[$fxName])) {
                    $fxOut[] = [
                        'asset' => $fxName,
                        'file' => $effectsBase[$fxName],
                        'at_frame' => $startFrame + 8,
                    ];
                }
            }
            $shotSounds = [];
            $sfx = $this->sfxForShot($segShot, $soundMap);
            if ($sfx !== null) {
                $sfx['at_frame'] = $startFrame + 5;
                $sfxEvents[] = $sfx;
                $shotSounds[] = $sfx;
            }
            if ($propFamily === 'payung' && ! empty($segShot['prop_states']) && $i > 0) {
                $dropSfx = $soundMap['plup-1'] ?? $soundMap['ciprat-1'] ?? null;
                if ($dropSfx && $i % 2 === 0) {
                    $ev = ['name' => 'plup-1', 'file' => $dropSfx, 'gain_db' => -19.0, 'fade_sec' => 0.04, 'at_frame' => $startFrame + 10];
                    $sfxEvents[] = $ev;
                    $shotSounds[] = $ev;
                }
            }
            $preset = $this->catalog->cameraPreset((string) ($segShot['kamera'] ?? 'diam'));
            $focus = (array) ($segShot['camera_focus'] ?? ['x' => 360, 'y' => 620]);
            $plate = [
                'location' => $location,
                'weather' => (string) ($segShot['cahaya'] ?? 'pagi'),
                'background_file' => '04_Latar/'.($segShot['cahaya'] ?? 'pagi').'/'.$location.'.jpg',
                'floor_y' => $stage['floor_y'],
            ];
            $tail = null;
            if ($i === $count - 1 && ! empty($segShot['tail_reaction'])) {
                $tailStart = max($startFrame + 1, $frames - (int) round((float) ($segShot['tail_reaction']['duration_sec'] ?? self::REACTION_TAIL) * $fps));
                $tail = array_merge((array) $segShot['tail_reaction'], ['start_frame' => $tailStart]);
                $dropSfx = $soundMap['plup-1'] ?? $soundMap['ciprat-1'] ?? null;
                if ($dropSfx) {
                    $ev = ['name' => 'plup-1', 'file' => $dropSfx, 'gain_db' => -13.0, 'fade_sec' => 0.04, 'at_frame' => $tailStart + 4];
                    $sfxEvents[] = $ev;
                    $shotSounds[] = $ev;
                }
            }
            $timelineShots[] = [
                'seq' => $seq,
                'segment_seq' => $seq,
                'start_frame' => $startFrame,
                'end_frame_exclusive' => $endFrame,
                'plate' => $plate,
                'camera' => [
                    'preset' => (string) ($segShot['kamera'] ?? 'diam'),
                    'focus' => $actors[0]['slug'] ?? null,
                    'focus_x' => (float) ($focus['x'] ?? 360),
                    'focus_y' => (float) ($focus['y'] ?? 620),
                    'awal' => $preset['awal'],
                    'akhir' => $preset['akhir'],
                ],
                'actors' => $actors,
                'props' => $propsOut,
                'effects' => $fxOut,
                'sound' => $shotSounds,
                'caption' => ['segment' => $seq, 'max_lines' => 2],
                'text' => (string) ($segShot['teks'] ?? $ts['display_text']),
                'prop_family' => $propFamily,
                'tail' => $tail,
            ];
        }
        foreach ($timelineShots as $i => &$s) {
            if ($i === 0) {
                $s['start_frame'] = 0;
            } else {
                $s['start_frame'] = $timelineShots[$i - 1]['end_frame_exclusive'];
            }
            if ($i === count($timelineShots) - 1) {
                $s['end_frame_exclusive'] = $frames;
            }
            if ($s['end_frame_exclusive'] <= $s['start_frame']) {
                $s['end_frame_exclusive'] = min($frames, $s['start_frame'] + 1);
            }
            if ($s['end_frame_exclusive'] > $frames) {
                $s['end_frame_exclusive'] = $frames;
            }
            if (isset($s['props'][0])) {
                $s['props'][0]['at_frame'] = min($s['end_frame_exclusive'] - 1, $s['start_frame'] + 2);
            }
            if (isset($s['effects'][0])) {
                $s['effects'][0]['at_frame'] = min($s['end_frame_exclusive'] - 1, $s['start_frame'] + 8);
            }
            if (! empty($s['tail']['start_frame'])) {
                $s['tail']['start_frame'] = min($s['end_frame_exclusive'] - 1, max($s['start_frame'], (int) $s['tail']['start_frame']));
            }
        }
        unset($s);

        return [
            'version' => 2,
            'fps' => $fps,
            'sample_rate' => $sr,
            'width' => (int) config('kriukarta.width', 720),
            'height' => (int) config('kriukarta.height', 1280),
            'size' => [(int) config('kriukarta.width', 720), (int) config('kriukarta.height', 1280)],
            'logical_size' => [720, 1280],
            'title' => (string) $revision->title,
            'frames' => $frames,
            'total_samples' => $totalSamples,
            'duration_sec' => round($durationTotal, 3),
            'segments' => $timelineSegments,
            'shots' => $timelineShots,
            'audio' => [
                'music' => $music,
                'ambience' => $ambience,
                'sfx' => $sfxEvents,
                'voice_events' => array_map(fn ($s) => ['seq' => $s['seq'], 'start_sample' => $s['sample_start'], 'end_sample' => $s['sample_end'], 'wav' => $s['wav']], $timelineSegments),
                'total_samples' => $totalSamples,
            ],
            'cues' => array_map(fn ($c) => [
                'segment_seq' => $c['segment_seq'], 'start' => $c['start'], 'end' => $c['end'], 'lines' => $c['lines'],
            ], $cues),
            'render' => [
                'font' => 'DejaVu Sans',
                'subtitle_margins' => ['left' => 0.07, 'right' => 0.15, 'bottom' => 0.19],
                'preset' => 'kriukarta-2d-v2',
            ],
        ];
    }

    private function musicChoice(KkRevision $revision): array
    {
        $text = mb_strtolower($revision->title.' '.$revision->narrative);
        $mood = 'ceria';
        if (preg_match('/\b(sedih|menangis|kecewa|takut|misteri|sunyi|duka|meninggal|hilang)\b/u', $text)) {
            $mood = 'mengendap';
        } elseif (preg_match('/\b(keluarga|ibu|ayah|sayang|hangat|syukur|sahabat)\b/u', $text) && ! preg_match('/\b(lucu|komedi|tertawa|tawa|kocak|jahil|licik)\b/u', $text)) {
            $mood = 'hangat';
        }
        $ordered = [];
        $wantPrefix = match ($mood) {
            'mengendap' => 'mengendap-',
            'hangat' => 'hangat-',
            default => 'ceria-',
        };
        foreach ($this->catalog->audioRows() as $row) {
            if (($row['kategori'] ?? '') === 'Musik' && str_starts_with((string) $row['nama'], $wantPrefix)) {
                $ordered[] = ['name' => $row['nama'], 'file' => $row['file'], 'duration_sec' => (float) ($row['detik'] ?? 8.0)];
            }
        }
        if ($mood === 'mengendap') {
            $order = ['mengendap-01', 'mengendap-02', 'mengendap-05', 'mengendap-03', 'mengendap-04'];
            usort($ordered, function ($a, $b) use ($order) {
                $pa = array_search($a['name'], $order, true);
                $pb = array_search($b['name'], $order, true);

                return ($pa === false ? 99 : $pa) <=> ($pb === false ? 99 : $pb);
            });
        }

        return ['mood' => $mood, 'tracks' => array_values(array_slice($ordered, 0, 10)), 'gain_db' => -20.5, 'duck_db' => -8.0];
    }

    private function ambienceChoice(array $shotsBySeq): ?array
    {
        $rows = [];
        foreach ($this->catalog->audioRows() as $row) {
            if ($row['kategori'] === 'Suasana') {
                $rows[$row['nama']] = $row['file'];
            }
        }
        $first = reset($shotsBySeq) ?: [];
        $loc = (string) ($first['lokasi'] ?? '');
        $weather = (string) ($first['cahaya'] ?? '');
        $anyRain = false;
        $anyNight = false;
        foreach ($shotsBySeq as $s) {
            if (($s['cahaya'] ?? '') === 'hujan') {
                $anyRain = true;
            }
            if (($s['cahaya'] ?? '') === 'malam') {
                $anyNight = true;
            }
        }
        $pick = null;
        if ($anyRain && isset($rows['hujan-amb'])) {
            $pick = 'hujan-amb';
        } elseif ($anyNight && isset($rows['malam-amb']) && ! in_array($loc, ['ruang-tamu', 'dapur', 'kamar'], true)) {
            $pick = 'malam-amb';
        } else {
            $map = [
                'pasar' => 'pasar-amb', 'warung' => 'kedai-amb', 'bakso' => 'gerobak-amb', 'kedai-kopi' => 'kafe-amb',
                'dapur' => 'dapur-amb', 'sekolah' => 'sekolah-amb', 'kelas' => 'sekolah-amb', 'kantor' => 'kantor-amb',
                'ruang-rapat' => 'kantor-amb', 'gang' => 'jalan-amb', 'jalan' => 'jalan-amb', 'pertigaan' => 'jalan-amb',
                'halte' => 'jalan-amb', 'terminal' => 'jalan-amb', 'sawah' => 'sawah-amb', 'sungai' => 'sungai-amb',
                'kebun' => 'sawah-amb', 'pegunungan' => 'gunung-amb', 'halaman' => 'taman-amb', 'alun-alun' => 'taman-amb',
                'angkot' => 'kabin-amb', 'interior-mobil' => 'kabin-amb', 'interior-bus' => 'bus-amb',
            ];
            $name = $map[$loc] ?? null;
            if (! $name && $weather === 'pagi' && ! in_array($loc, ['kamar', 'ruang-tamu', 'ruang-makan', 'kamar-mandi'], true)) {
                $name = 'pagi-amb';
            }
            if ($name && isset($rows[$name])) {
                $pick = $name;
            }
        }

        return $pick ? ['name' => $pick, 'file' => $rows[$pick], 'gain_db' => $pick === 'hujan-amb' ? -16.0 : -24.0] : null;
    }

    private function sfxForShot(array $shot, array $soundMap): ?array
    {
        $motion = (string) ($shot['gerak'] ?? '');
        $emotion = (string) ($shot['emosi'] ?? '');
        $benda = (string) ($shot['benda'] ?? '');
        $map = [
            'jalan' => 'sandal-1', 'lari' => 'lari-1', 'kabur' => 'lari-1', 'mengendap' => 'sandal-1',
            'duduk' => 'kursi-1', 'bangun' => 'kursi-1', 'buka-pintu' => 'pintu-1', 'bayar' => 'kasir-1',
            'pegang-hp' => 'notif-1', 'makan' => 'kriuk-1', 'minum' => 'cangkir-1', 'jatuh' => 'bonk-1',
            'terpeleset' => 'wus-1', 'menunjuk' => 'wus-1', 'bawa-barang' => 'kresek-1', 'mengangkat' => 'kresek-1',
            'salaman' => 'ketuk-1', 'kaget' => 'bel-1', 'marah' => 'dum-1', 'tertawa' => 'tak-1',
            'membuka' => 'pintu-1', 'buka-payung' => 'lentur-1', 'mengangkat-alis' => 'ting-1',
        ];
        $name = $map[$motion] ?? null;
        if (! $name && in_array($emotion, ['kaget', 'panik'], true)) {
            $name = 'bel-1';
        }
        if (! $name && $benda !== '') {
            $name = 'plup-1';
        }
        if (! $name || ! isset($soundMap[$name])) {
            return null;
        }
        $gain = match ($name) {
            'lari-1', 'bonk-1', 'bel-1', 'dum-1' => -11.0,
            'kriuk-1', 'notif-1', 'kasir-1', 'pintu-1', 'kursi-1', 'lentur-1' => -13.0,
            default => -15.0,
        };

        return ['name' => $name, 'file' => $soundMap[$name], 'gain_db' => $gain, 'fade_sec' => 0.04];
    }
}
