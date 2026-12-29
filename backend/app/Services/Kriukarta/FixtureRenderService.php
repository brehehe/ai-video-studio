<?php

namespace App\Services\Kriukarta;

use RuntimeException;
use Symfony\Component\Process\Process;

class FixtureRenderService
{
    public function __construct(private readonly AssetCatalog $catalog) {}

    public function renderJasaAntre(?callable $progress = null): array
    {
        $started = microtime(true);
        $root = KriukartaPaths::assetRoot();
        $audioSrc = $root.'/07_Audio/Episode/Narator.wav';
        if (! is_file($audioSrc)) {
            throw new RuntimeException('FIXTURE_AUDIO_MISSING');
        }
        $hash = hash_file('sha256', $audioSrc);
        if ($hash !== '059f581da43842385b619d2b0ddb53f765770f130c865649efd88cc3e4243d0d') {
            throw new RuntimeException('FIXTURE_AUDIO_HASH_MISMATCH');
        }
        $fixtureRoot = KriukartaPaths::privateRoot().'/fixtures/jasa-antre';
        KriukartaPaths::ensureDir($fixtureRoot);
        $relativeAudio = 'fixtures/jasa-antre/Narator.wav';
        $absAudio = $fixtureRoot.'/Narator.wav';
        if (! is_file($absAudio) || filesize($absAudio) !== filesize($audioSrc)) {
            copy($audioSrc, $absAudio);
        }
        $outDir = $fixtureRoot.'/artifacts';
        KriukartaPaths::ensureDir($outDir);
        foreach (glob($outDir.'/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        $rig = $this->catalog->rigInfo();
        $takarir = json_decode((string) file_get_contents(resource_path('kriukarta/fixture/takarir-jasa-antre.json')), true, 512, JSON_THROW_ON_ERROR);
        $rows = [];
        $speakers = [2 => 0, 3 => 0, 11 => 1, 12 => 0, 13 => 0];
        $actorsIds = [[0], [0], [0], [0, 25], [1, 0], [1], [3], [2], [0], [0], [1, 0], [1], [0], [0, 1], [2], [2], [2, 0]];
        $locationMap = [0 => 'gerbang', 1 => 'gang', 5 => 'bakso', 6 => 'kedai-kopi', 7 => 'pasar'];
        $motionIdx = [2, 23, 11, 39, 7, 11, 17, 11, 7, 35, 7, 11, 22, 11, 1, 11, 39];
        $emotionIdx = [1, 18, 17, 1, 1, 1, 0, 21, 9, 19, 10, 9, 12, 19, 21, 1, 21];
        $propMap = [3 => 'uang/dua-ribu', 5 => 'sajian/bakso', 6 => 'sajian/kopi-hitam', 7 => 'dagangan/beras', 9 => 'perabot/jam-dinding', 16 => 'dokumen/tiket-antre'];
        $fxMap = [1 => 'kilau-1', 11 => 'tanya', 12 => 'heboh', 14 => 'cuan'];
        $fps = 24;
        $sr = 48000;
        $duration = 40.0;
        $frames = 960;
        $totalSamples = $frames * 2000;
        $propsMap = $this->catalog->props();
        $soundsMap = $this->catalog->sounds();
        $fxBase = [];
        foreach (json_decode((string) file_get_contents(KriukartaPaths::assetPath('06_Efek/daftar.json')), true) ?: [] as $row) {
            $fxBase[$row['nama']] = $row['file'];
        }
        $actorsInfo = $this->catalog->actors();
        $rowsOut = [];
        $segmentsOut = [];
        $shotsOut = [];
        $cues = [];
        $sfxEvents = [];
        $n = count($takarir);
        foreach ($takarir as $i => $row) {
            [$start, $end, $textRaw] = $row;
            $text = str_replace('|', ' ', $textRaw);
            $speaker = $speakers[$i] ?? -1;
            $lines = array_values(array_filter(explode('|', $textRaw), fn ($l) => $l !== ''));
            $cues[] = ['segment_seq' => $i, 'start' => (float) $start, 'end' => (float) $end, 'lines' => $lines];
            $segmentsOut[] = [
                'seq' => $i, 'id' => 'fixture-seg-'.$i, 'speaker' => $speaker, 'speaker_role' => $speaker === 1 ? 'nala-nalar' : ($speaker === 0 ? 'jebri-kilat' : 'narator'),
                'voice_name' => 'Narator (fixture Jasa Antre)', 'provider' => 'fixture', 'display_text' => $text, 'spoken_text' => $text,
                'wav' => $relativeAudio, 'sample_start' => (int) round($start * $sr), 'sample_end' => (int) round($end * $sr),
                'start_sec' => (float) $start, 'end_sec' => (float) $end, 'duration_sec' => round($end - $start, 3),
                'alignment_quality' => 'estimated', 'cache_hit' => false, 'cost_estimate' => 0, 'cost_actual' => 0, 'alignment' => null,
            ];
            $startFrame = $i === 0 ? 0 : (int) round($start * $fps);
            $endFrame = $i === $n - 1 ? $frames : (int) round($takarir[$i + 1][0] * $fps);
            $startFrame = max(0, min($frames - 1, $startFrame));
            $endFrame = max($startFrame + 1, min($frames, $endFrame));
            $actorIds = $actorsIds[$i];
            $together = count($actorIds) > 1;
            $propKey = $propMap[$i] ?? '';
            $actors = [];
            foreach ($actorIds as $ai => $actorId) {
                $a = $actorsInfo[$actorId] ?? $actorsInfo[0];
                $isPet = $a['kind'] === 'pet';
                if ($together) {
                    $x = $ai === 0 ? 221 : 498;
                    $scale = $isPet ? 1.05 : ($ai === 0 ? 1.21 : 1.18);
                    $view = $ai === 0 ? 'tiga-kanan' : 'tiga-kiri';
                } else {
                    $x = $propKey !== '' ? 248 : 356;
                    $scale = $isPet ? 1.15 : ($propKey !== '' ? 1.38 : 1.52);
                    $view = 'depan';
                }
                $actors[] = [
                    'id' => $actorId, 'slug' => $a['slug'], 'name' => $a['name'], 'kind' => $a['kind'],
                    'x' => $x, 'y' => $isPet ? 930 : 906, 'scale' => $scale, 'view' => $view,
                    'motion' => $rig['motions'][$motionIdx[$i]] ?? 'berdiri',
                    'emotion' => $rig['emotions'][$emotionIdx[$i]] ?? 'normal',
                    'wear' => 'harian', 'speaking' => $speaker === $actorId,
                ];
            }
            $propsOut = [];
            if ($propKey !== '') {
                $propsOut[] = ['id' => 'p1', 'asset' => $propKey, 'file' => $propsMap[$propKey] ?? null, 'anchor' => $actors[0]['slug'].'.tangan-R', 'at_frame' => $startFrame + 4, 'scale' => 1.0];
            }
            $fxOut = [];
            if (isset($fxMap[$i])) {
                $fxName = $fxMap[$i];
                $fxOut[] = ['asset' => $fxName, 'file' => $fxBase[$fxName] ?? null, 'at_frame' => $startFrame + 6];
            }
            $location = $locationMap[$i] ?? 'warung';
            $weather = ($i < 8 || $i >= 14) ? 'pagi' : 'siang';
            $cameraName = $i % 2 ? 'mendekat' : 'diam';
            $preset = $this->catalog->cameraPreset($cameraName);
            $shotSfx = [];
            if ($propKey !== '' && isset($soundsMap['plup-1'])) {
                $ev = ['name' => 'plup-1', 'file' => $soundsMap['plup-1'], 'gain_db' => -15.0, 'fade_sec' => 0.04, 'at_frame' => $startFrame + 4];
                $sfxEvents[] = $ev;
                $shotSfx[] = $ev;
            } elseif (in_array($motionIdx[$i], [2, 23], true) && isset($soundsMap['bel-1'])) {
                $ev = ['name' => 'bel-1', 'file' => $soundsMap['bel-1'], 'gain_db' => -14.0, 'fade_sec' => 0.04, 'at_frame' => $startFrame + 4];
                $sfxEvents[] = $ev;
                $shotSfx[] = $ev;
            }
            $shotsOut[] = [
                'seq' => $i, 'segment_seq' => $i, 'start_frame' => $startFrame, 'end_frame_exclusive' => $endFrame,
                'plate' => ['location' => $location, 'weather' => $weather, 'background_file' => '04_Latar/'.$weather.'/'.$location.'.jpg'],
                'camera' => ['preset' => $cameraName, 'focus' => $actors[0]['slug'], 'awal' => $preset['awal'], 'akhir' => $preset['akhir']],
                'actors' => $actors, 'props' => $propsOut, 'effects' => $fxOut, 'sound' => $shotSfx,
                'caption' => ['segment' => $i, 'max_lines' => 2], 'text' => $text,
            ];
        }
        // enforce contiguous shot frames
        for ($i = 0; $i < $n; $i++) {
            $shotsOut[$i]['start_frame'] = $i === 0 ? 0 : $shotsOut[$i - 1]['end_frame_exclusive'];
            if ($i === $n - 1) {
                $shotsOut[$i]['end_frame_exclusive'] = $frames;
            } elseif ($shotsOut[$i]['end_frame_exclusive'] <= $shotsOut[$i]['start_frame']) {
                $shotsOut[$i]['end_frame_exclusive'] = min($frames, $shotsOut[$i]['start_frame'] + 1);
            }
            if (isset($shotsOut[$i]['props'][0])) {
                $shotsOut[$i]['props'][0]['at_frame'] = min($shotsOut[$i]['end_frame_exclusive'] - 1, $shotsOut[$i]['start_frame'] + 4);
            }
            if (isset($shotsOut[$i]['effects'][0])) {
                $shotsOut[$i]['effects'][0]['at_frame'] = min($shotsOut[$i]['end_frame_exclusive'] - 1, $shotsOut[$i]['start_frame'] + 6);
            }
        }
        $musicTracks = [];
        foreach ($this->catalog->audioRows() as $a) {
            if ($a['kategori'] === 'Musik' && str_starts_with($a['nama'], 'ceria-')) {
                $musicTracks[] = ['name' => $a['nama'], 'file' => $a['file'], 'duration_sec' => (float) ($a['detik'] ?? 8.0)];
            }
        }
        $timeline = [
            'version' => 1, 'fps' => $fps, 'sample_rate' => $sr, 'width' => 720, 'height' => 1280, 'size' => [720, 1280],
            'title' => 'Jasa Antre', 'frames' => $frames, 'total_samples' => $totalSamples, 'duration_sec' => $duration,
            'segments' => $segmentsOut, 'shots' => $shotsOut,
            'audio' => [
                'music' => ['mood' => 'ceria', 'tracks' => $musicTracks, 'gain_db' => -20.5, 'duck_db' => -8.0],
                'ambience' => null, 'sfx' => $sfxEvents,
                'voice_events' => [['seq' => 0, 'start_sample' => 0, 'end_sample' => $totalSamples, 'wav' => $relativeAudio]],
                'total_samples' => $totalSamples,
            ],
            'cues' => $cues,
            'render' => ['font' => 'DejaVu Sans', 'subtitle_margins' => ['left' => 0.07, 'right' => 0.15, 'bottom' => 0.19], 'preset' => 'kriukarta-2d-v1'],
        ];
        $timelinePath = $fixtureRoot.'/timeline.json';
        file_put_contents($timelinePath, json_encode($timeline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $jobPath = $fixtureRoot.'/render-job.json';
        $ffmpegVersion = null;
        $pv = new Process([(string) config('kriukarta.ffmpeg'), '-version']);
        $pv->run();
        $ffmpegVersion = strtok($pv->getOutput(), "\n") ?: null;
        file_put_contents($jobPath, json_encode([
            'revision_id' => 'fixture-jasa-antre',
            'asset_root' => $root,
            'private_root' => KriukartaPaths::privateRoot(),
            'output_dir' => $outDir,
            'timeline' => $timeline,
            'ffmpeg' => config('kriukarta.ffmpeg'),
            'ffprobe' => config('kriukarta.ffprobe'),
            'ffmpeg_version' => $ffmpegVersion,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $process = new Process([
            (string) config('kriukarta.node_bin'),
            base_path('worker/render.cjs'),
            $jobPath,
        ], base_path(), array_filter([
            'PATH' => '/opt/node22/bin:/usr/local/bin:/usr/bin:/bin',
            'HOME' => '/var/www',
            'LANG' => 'C.UTF-8',
            'TMPDIR' => sys_get_temp_dir(),
            'FONTCONFIG_PATH' => '/etc/fonts',
        ]));
        $process->setTimeout(1700);
        $process->run(function (string $type, string $buffer) use ($progress) {
            if ($progress && $type === Process::ERR) {
                foreach (explode("\n", $buffer) as $line) {
                    if (preg_match('/^PROGRESS (\d+) ([a-z]+)/', trim($line), $m)) {
                        $progress((int) $m[1], $m[2]);
                    }
                }
            }
        });
        if (! $process->isSuccessful()) {
            throw new RuntimeException('FIXTURE_RENDER_FAILED: '.trim(substr($process->getErrorOutput(), -500)));
        }
        $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
        $summary = json_decode((string) end($lines), true) ?: [];

        return [
            'ok' => true,
            'output_dir' => $outDir,
            'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
            'renderer_ms' => $summary['elapsed_ms'] ?? null,
            'frames' => $frames,
            'duration_sec' => $duration,
            'files' => $summary['files'] ?? [],
            'audio' => $summary['audio'] ?? [],
        ];
    }
}
