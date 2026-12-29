<?php

namespace App\Services\Nonu;

use App\Models\VideoProject;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Renderer 2D berbasis Remotion (React + TypeScript) untuk adegan berlapis Kriukarta.
 * Menghasilkan work/artwork.mp4 (video saja), lalu mix.py menambahkan audio, subtitle, judul & QC.
 */
class RemotionRenderer
{
    public const VERSION = '4.0.552';

    public function __construct(private HyperFramesRenderer $hyperframes) {}

    /** @return array<string,mixed> */
    public function config(): array
    {
        return (array) config('animation.remotion', []);
    }

    /** @return array{available:bool,reason:?string,version:string,browser:?string} */
    public function available(): array
    {
        $cfg = $this->config();
        if (! filter_var($cfg['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
            return ['available' => false, 'reason' => 'Remotion dinonaktifkan di konfigurasi.', 'version' => self::VERSION, 'browser' => null];
        }
        $node = (string) ($cfg['node'] ?? '/opt/node22/bin/node');
        $cli = (string) ($cfg['cli'] ?? '');
        $dir = (string) ($cfg['dir'] ?? '');
        if (! is_file($node)) {
            return ['available' => false, 'reason' => 'Node.js untuk Remotion tidak ditemukan di '.$node.'.', 'version' => self::VERSION, 'browser' => null];
        }
        if ($cli === '' || ! is_file($cli)) {
            return ['available' => false, 'reason' => 'Paket Remotion belum terpasang (jalankan npm install di backend/remotion).', 'version' => self::VERSION, 'browser' => null];
        }
        $browser = $this->browserPath();
        if (! $browser) {
            return ['available' => false, 'reason' => 'Browser Chrome Headless Shell Remotion belum diunduh (jalankan remotion browser ensure).', 'version' => self::VERSION, 'browser' => null];
        }

        return ['available' => true, 'reason' => null, 'version' => self::VERSION, 'browser' => $browser];
    }

    private function browserPath(): ?string
    {
        $dir = (string) ($this->config()['dir'] ?? '');
        if ($dir === '') {
            return null;
        }
        $pattern = rtrim($dir, '/').'/node_modules/.remotion/chrome-headless-shell/*/linux64/chrome-headless-shell-linux64/chrome-headless-shell';
        foreach (glob($pattern) ?: [] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @return array<string,mixed> */
    public function render(VideoProject $project, string $work, array $plan, ?callable $onEvent = null): array
    {
        $avail = $this->available();
        if (! $avail['available']) {
            throw new RuntimeException('Remotion tidak tersedia: '.$avail['reason']);
        }
        $cfg = $this->config();
        $version = $this->detectVersion((string) $cfg['dir']);
        $work = rtrim($work, '/');
        $remotionDir = rtrim((string) $cfg['dir'], '/');
        $started = microtime(true);
        $voice = json_decode((string) @file_get_contents($work.'/voice.json'), true) ?: [];
        $voiceLines = collect($voice['lines'] ?? [])->keyBy('id');
        $W = (int) ($plan['width'] ?? 1920);
        $H = (int) ($plan['height'] ?? 1080);
        $fps = (int) ($plan['fps'] ?? 30);
        $totalMs = (int) ($plan['duration_ms'] ?? array_sum(array_column($plan['shots'] ?? [], 'ms')));
        $bounds = $this->hyperframes->frameBounds($plan);
        $totalFrames = (int) end($bounds);
        $hfOpt = is_array($project->options['artwork']['hyperframes'] ?? null) ? $project->options['artwork']['hyperframes'] : [];
        $hfScenes = is_array($hfOpt['scenes'] ?? null) ? $hfOpt['scenes'] : [];
        $project->loadMissing('scenes.characters');
        $scenes = $project->scenes->sortBy('scene_order')->values();
        $castNames = [];
        foreach ($plan['cast'] ?? [] as $c) {
            $castNames[$c['id']] = $c['name'] ?? $c['id'];
        }

        @mkdir($work.'/remotion', 0775, true);
        $publicRel = 'nonu-'.$project->id;
        $publicDir = $remotionDir.'/public/'.$publicRel;
        self::removeTree($publicDir);
        @mkdir($publicDir, 0775, true);

        $propsScenes = [];
        $cumMs = 0;
        $reportScenes = [];
        try {
            foreach ($plan['shots'] as $si => $shot) {
                $ms = (int) $shot['ms'];
                $dur = round($ms / 1000.0, 3);
                $sceneOrder = $si + 1;
                $scCfg = $hfScenes[$si] ?? $hfScenes['scene_'.$sceneOrder] ?? [];
                $layersCfg = is_array($scCfg['layers'] ?? null) ? $scCfg['layers'] : [];
                if ($layersCfg === []) {
                    throw new RuntimeException('Adegan '.$sceneOrder.' tidak memiliki konfigurasi layer untuk Remotion.');
                }
                $bgSrc = $this->resolveImagePath((string) ($scCfg['background'] ?? ''));
                if (! $bgSrc) {
                    throw new RuntimeException('Latar adegan '.$sceneOrder.' tidak ditemukan.');
                }
                $bgExt = strtolower(pathinfo($bgSrc, PATHINFO_EXTENSION)) ?: 'jpg';
                $bgName = sprintf('scene-%02d-bg.%s', $sceneOrder, in_array($bgExt, ['png', 'jpg', 'jpeg', 'webp'], true) ? $bgExt : 'jpg');
                copy($bgSrc, $publicDir.'/'.$bgName);

                $focusMap = [];
                foreach (($scCfg['focus_map'] ?? []) as $name => $pt) {
                    if (is_array($pt) && isset($pt[0], $pt[1])) {
                        $focusMap[(string) $name] = [(float) $pt[0], (float) $pt[1]];
                    }
                }
                $propsLayers = [];
                foreach (array_values($layersCfg) as $li => $layer) {
                    $name = (string) ($layer['name'] ?? '');
                    $src = $this->resolveImagePath((string) ($layer['image'] ?? ''));
                    if (! $src && $name !== '') {
                        $char = $project->scenes->flatMap(fn ($s) => $s->characters)->firstWhere('name', $name);
                        $src = $char ? $this->resolveImagePath((string) $char->asset_path) : null;
                    }
                    $dim = $src ? @getimagesize($src) : false;
                    if (! $src || ! $dim) {
                        continue;
                    }
                    $file = sprintf('layer-s%02d-%d.png', $sceneOrder, $li + 1);
                    copy($src, $publicDir.'/'.$file);
                    $hPct = max(0.15, min(0.95, (float) ($layer['height'] ?? 0.7)));
                    $wPct = $hPct * $H * ($dim[0] / max(1, $dim[1])) / $W;
                    $bottom = max(0.0, min(0.5, (float) ($layer['bottom'] ?? 0.02)));
                    $faceY = 1.0 - $bottom - $hPct + $hPct * 0.18;
                    $propsLayers[] = [
                        'name' => $name, 'file' => $publicRel.'/'.$file,
                        'x' => max(0.03, min(0.97, (float) ($layer['x'] ?? 0.5))),
                        'bottom' => $bottom, 'height' => $hPct, 'widthPct' => round($wPct * 100, 3),
                        'focus' => ['x' => $focusMap[$name][0] ?? (float) ($layer['x'] ?? 0.5), 'y' => $focusMap[$name][1] ?? max(0.06, min(0.85, $faceY))],
                        'flip' => ! empty($layer['flip']),
                        'posture' => (string) ($layer['posture'] ?? 'berdiri'),
                        'motionPath' => is_array($layer['motion_path'] ?? null) ? array_values($layer['motion_path']) : null,
                        'secondary' => array_values(array_map('strval', (array) ($layer['secondary'] ?? []))),
                        'expression' => (string) ($layer['expression'] ?? 'focused_rushed'),
                        'expressionTransition' => is_array($layer['expression_transition'] ?? null) ? $layer['expression_transition'] : null,
                    ];
                }
                $needsTable = ! empty($scCfg['table']);

                $lines = [];
                $cameraBeats = [];
                $focusScale = max(1.04, min(1.35, (float) ($scCfg['focus_scale'] ?? 1.13)));
                foreach ($shot['speech'] ?? [] as $sp) {
                    $id = $sp['id'] ?? null;
                    if (! $id) {
                        continue;
                    }
                    $vline = $voiceLines[$id] ?? null;
                    if ($vline) {
                        $start = max(0.0, ((int) $vline['global_start_ms'] - $cumMs) / 1000.0);
                        $end = max($start + 0.15, ((int) $vline['global_end_ms'] - $cumMs) / 1000.0);
                    } else {
                        $start = max(0.0, ((int) ($sp['start_ms'] ?? 0)) / 1000.0);
                        $end = max($start + 0.15, ((int) ($sp['end_ms'] ?? $ms)) / 1000.0);
                    }
                    $speaker = $castNames[$sp['speaker']] ?? ($sp['speaker'] ?? '');
                    $lines[] = ['id' => (string) $id, 'speaker' => (string) $speaker, 'start' => round($start, 3), 'end' => round(min($dur, $end), 3)];
                    if (isset($focusMap[$speaker])) {
                        $cameraBeats[] = ['start' => round(max(0.0, $start - 0.18), 3), 'fx' => $focusMap[$speaker][0], 'fy' => $focusMap[$speaker][1], 'scale' => $focusScale];
                    }
                }
                $fxBeats = [];
                $shakeBeats = [];
                $flashBeats = [];
                foreach (($scCfg['beats'] ?? []) as $beat) {
                    if (! is_array($beat)) {
                        continue;
                    }
                    $type = (string) ($beat['type'] ?? 'fx');
                    $lineStarts = [];
                    foreach ($lines as $ln) {
                        $lineStarts[$ln['id']] = ['start' => $ln['start'], 'end' => $ln['end']];
                    }
                    $t = $this->resolveTime($beat, $lineStarts, 0.0);
                    $end = $this->resolveEnd($beat, $lineStarts, $t, (float) ($beat['duration_ms'] ?? 1100) / 1000.0);
                    $end = min($dur, max($t + 0.15, $end));
                    if ($type === 'camera') {
                        $fx = $fy = null;
                        if (! empty($beat['character']) && isset($focusMap[$beat['character']])) {
                            [$fx, $fy] = $focusMap[$beat['character']];
                        } elseif (isset($beat['focus'][0], $beat['focus'][1])) {
                            $fx = (float) $beat['focus'][0];
                            $fy = (float) $beat['focus'][1];
                        }
                        if ($fx !== null) {
                            $cameraBeats[] = ['start' => round(max(0.0, $t), 3), 'fx' => $fx, 'fy' => $fy, 'scale' => max(1.03, min(1.4, (float) ($beat['scale'] ?? $focusScale)))];
                        }
                    } elseif ($type === 'shake') {
                        $shakeBeats[] = ['start' => round($t, 3), 'end' => round(min($dur, $t + max(0.15, min(1.2, (float) ($beat['duration_ms'] ?? 450) / 1000.0))), 3), 'intensity' => (float) ($beat['intensity'] ?? 16)];
                    } elseif ($type === 'flash') {
                        $flashBeats[] = ['start' => round($t, 3), 'end' => round(min($dur, $t + max(0.12, (float) ($beat['duration_ms'] ?? 300) / 1000.0)), 3), 'color' => (string) ($beat['color'] ?? '#ffffff')];
                    } elseif ($type === 'fx') {
                        if (($beat['text_mode'] ?? '') === 'flash') {
                            $flashBeats[] = ['start' => round($t, 3), 'end' => round(min($dur, $t + max(0.12, (float) ($beat['duration_ms'] ?? 300) / 1000.0)), 3), 'color' => (string) ($beat['color'] ?? '#ffffff')];

                            continue;
                        }
                        $text = (string) ($beat['text'] ?? '');
                        if ($text === '') {
                            continue;
                        }
                        $nx = (float) ($beat['x'] ?? 0.5);
                        $ny = (float) ($beat['y'] ?? 0.45);
                        if ($nx > 1.0) {
                            $nx /= $W;
                        }
                        if ($ny > 1.0) {
                            $ny /= $H;
                        }
                        $fxBeats[] = [
                            'start' => round($t, 3), 'end' => round($end, 3), 'text' => $text,
                            'x' => round($nx, 4), 'y' => round($ny, 4), 'size' => (float) ($beat['size'] ?? 140),
                            'color' => (string) ($beat['color'] ?? '#FFD23F'), 'stroke' => (string) ($beat['stroke'] ?? '#231A12'),
                            'rotate' => (float) ($beat['rotate'] ?? -4), 'kind' => (string) ($beat['kind'] ?? 'comic'),
                        ];
                    }
                }
                usort($cameraBeats, fn ($a, $b) => $a['start'] <=> $b['start']);
                $actions = [];
                foreach ((array) ($scCfg['actions'] ?? []) as $act) {
                    if (! is_array($act)) {
                        continue;
                    }
                    $type = (string) ($act['type'] ?? '');
                    $lineStarts = [];
                    foreach ($lines as $ln) {
                        $lineStarts[$ln['id']] = ['start' => $ln['start'], 'end' => $ln['end']];
                    }
                    $t = max(0.0, $this->resolveTime($act, $lineStarts, 0.2));
                    if ($t + 0.3 > $dur) {
                        $t = max(0.0, $dur - 0.5);
                    }
                    $want = max(0.25, (float) ($act['duration_ms'] ?? 1500) / 1000.0);
                    $aEnd = min($dur, $t + $want);
                    if ($aEnd - $t < 0.2) {
                        continue;
                    }
                    $row = ['type' => $type, 'start' => round($t, 3), 'end' => round($aEnd, 3)];
                    foreach (['left', 'right', 'target', 'from', 'to', 'kind'] as $key) {
                        if (isset($act[$key])) {
                            $row[$key] = (string) $act[$key];
                        }
                    }
                    if (isset($act['bites'])) {
                        $row['bites'] = (int) $act['bites'];
                    }
                    $actions[] = $row;
                }

                $propsScenes[] = [
                    'id' => sprintf('scene-%02d', $sceneOrder), 'from' => $bounds[$si], 'durationInFrames' => $bounds[$si + 1] - $bounds[$si],
                    'duration' => $dur, 'background' => $publicRel.'/'.$bgName, 'layers' => $propsLayers,
                    'lines' => $lines, 'cameraBeats' => $cameraBeats, 'fxBeats' => $fxBeats, 'shakeBeats' => $shakeBeats,
                    'flashBeats' => $flashBeats, 'actions' => $actions, 'table' => $needsTable,
                    'parallax' => is_array($scCfg['parallax'] ?? null) ? $scCfg['parallax'] : null,
                    'environmentMotion' => array_values(array_map('strval', (array) ($scCfg['environment_motion'] ?? []))),
                    'splitScreen' => is_array($scCfg['split_screen'] ?? null) ? $scCfg['split_screen'] : null,
                ];
                $reportScenes[] = ['scene' => $sceneOrder, 'duration' => $dur, 'layers' => count($propsLayers), 'lines' => count($lines), 'actions' => array_column($actions, 'type')];
                $cumMs += $ms;
            }

            $props = ['width' => $W, 'height' => $H, 'fps' => $fps, 'totalFrames' => $totalFrames, 'scenes' => $propsScenes];
            $propsPath = $work.'/remotion/props.json';
            file_put_contents($propsPath, json_encode($props, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            copy($propsPath, $work.'/remotion_props.json');

            if ($onEvent) {
                $onEvent(['stage' => 'rendering', 'sub' => 'remotion', 'done' => 0, 'total' => 100, 'message' => 'Merender animasi 2D Remotion (React→MP4)… 0%']);
            }
            $outAbs = $work.'/artwork.mp4';
            @unlink($outAbs);
            $cmd = [
                (string) $cfg['node'], (string) $cfg['cli'], 'render', $remotionDir.'/src/index.tsx', 'KriukartaEpisode', $outAbs,
                '--props='.$propsPath, '--codec=h264', '--crf=18', '--pixel-format=yuv420p',
                '--concurrency='.max(1, (int) ($cfg['concurrency'] ?? 2)), '--browser-executable='.$avail['browser'], '--overwrite',
            ];
            $process = new Process($cmd, $remotionDir, ['HOME' => (string) ($cfg['home'] ?? '/var/www/.hyperframes-home')]);
            $process->setTimeout((float) ($cfg['timeout'] ?? 1800));
            $log = '';
            $lastPct = -1;
            $process->start();
            try {
                $process->wait(function (string $type, string $buffer) use (&$log, &$lastPct, $onEvent): void {
                    $log .= $buffer;
                    if (strlen($log) > 300000) {
                        $log = substr($log, -150000);
                    }
                    if ($onEvent && preg_match_all('/Rendered\s+(\d+)\s*\/\s*(\d+)/i', $buffer, $m, PREG_SET_ORDER)) {
                        foreach ($m as $hit) {
                            $done = (int) $hit[1];
                            $total = max(1, (int) $hit[2]);
                            $pct = (int) floor(100 * $done / $total);
                            if ($pct !== $lastPct) {
                                $lastPct = $pct;
                                $onEvent(['stage' => 'rendering', 'sub' => 'remotion', 'done' => $pct, 'total' => 100, 'message' => 'Merender frame Remotion '.$done.'/'.$total.'…']);
                            }
                        }
                    }
                });
            } catch (\Throwable $e) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
                file_put_contents($work.'/remotion/render.log', $log);
                throw $e;
            }
            file_put_contents($work.'/remotion/render.log', $log);
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Remotion render gagal: '.mb_substr(trim($log), -500));
            }
            if (! is_file($outAbs) || filesize($outAbs) < 1000) {
                throw new RuntimeException('Remotion tidak menghasilkan artwork.mp4.');
            }
        } finally {
            self::removeTree($publicDir);
        }

        $probe = new Process(['ffprobe', '-v', 'error', '-count_frames', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height,nb_read_frames,r_frame_rate,codec_name', '-of', 'json', $work.'/artwork.mp4']);
        $probe->setTimeout(120);
        $probe->run();
        $pinfo = json_decode($probe->getOutput(), true)['streams'][0] ?? [];
        $frames = (int) ($pinfo['nb_read_frames'] ?? 0);
        $pw = (int) ($pinfo['width'] ?? $W);
        $ph = (int) ($pinfo['height'] ?? $H);
        if ($frames !== $totalFrames || $pw !== $W || $ph !== $H) {
            throw new RuntimeException("Remotion output tidak sesuai: {$pw}x{$ph} {$frames} frame (harus {$W}x{$H} {$totalFrames} frame).");
        }
        $cuts = [];
        foreach ($plan['shots'] as $si => $shot) {
            $cuts[] = ['scene' => $si + 1, 'start' => $bounds[$si], 'end' => $bounds[$si + 1],
                'stills' => false, 'engine' => 'remotion', 'width' => $W, 'height' => $H,
                'segments' => [['start' => 0, 'stop' => $bounds[$si + 1] - $bounds[$si], 'length' => $bounds[$si + 1] - $bounds[$si]]]];
        }
        file_put_contents($work.'/cuts.json', json_encode($cuts, JSON_PRETTY_PRINT));
        $report = [
            'version' => '6.3', 'engine' => 'remotion', 'fps' => $fps, 'width' => $W, 'height' => $H,
            'frames' => $frames, 'duration_ms' => $totalMs, 'bounds' => $bounds,
            'shots' => array_map(fn ($sh, $i) => ['id' => $sh['id'], 'start_ms' => array_sum(array_column(array_slice($plan['shots'], 0, $i), 'ms')), 'ms' => (int) $sh['ms'], 'start_frame' => $bounds[$i], 'end_exclusive' => $bounds[$i + 1], 'camera' => $sh['camera'] ?? null, 'set' => $sh['set'] ?? null], $plan['shots'], array_keys($plan['shots'])),
            'render_seconds' => round(microtime(true) - $started, 2),
            'gpu' => null, 'face_motion' => [],
            'remotion' => [
                'version' => $version, 'composition' => 'KriukartaEpisode', 'concurrency' => (int) ($cfg['concurrency'] ?? 2),
                'props' => 'remotion_props.json', 'scenes' => $reportScenes,
            ],
        ];
        file_put_contents($work.'/render_report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($onEvent) {
            $onEvent(['stage' => 'rendering', 'sub' => 'remotion', 'done' => 100, 'total' => 100, 'message' => 'Render Remotion selesai.']);
        }

        return $report;
    }

    private function detectVersion(string $dir): string
    {
        $pkg = $dir.'/node_modules/remotion/package.json';
        if (is_file($pkg)) {
            $json = json_decode((string) file_get_contents($pkg), true);

            return (string) ($json['version'] ?? self::VERSION);
        }

        return self::VERSION;
    }

    private function resolveImagePath(string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        $candidates = str_starts_with($path, '/') ? [$path] : [NonuStorage::abs($path), base_path($path), storage_path($path)];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param array<string,array{start:float,end:float}> $lines */
    private function resolveTime(array $beat, array $lines, float $default = 0.0): float
    {
        $offset = ((float) ($beat['offset_ms'] ?? 0)) / 1000.0;
        if (isset($beat['at_ms'])) {
            return max(0.0, ((float) $beat['at_ms']) / 1000.0);
        }
        foreach (['line', 'at_line'] as $key) {
            if (! empty($beat[$key]) && isset($lines[$beat[$key]])) {
                return max(0.0, $lines[$beat[$key]]['start'] + $offset);
            }
        }
        if (! empty($beat['after_line']) && isset($lines[$beat['after_line']])) {
            return max(0.0, $lines[$beat['after_line']]['end'] + $offset);
        }
        if (! empty($beat['before_line']) && isset($lines[$beat['before_line']])) {
            return max(0.0, $lines[$beat['before_line']]['start'] + $offset);
        }
        if (! empty($beat['between']) && is_array($beat['between']) && count($beat['between']) === 2) {
            [$a, $b] = $beat['between'];
            if (isset($lines[$a], $lines[$b])) {
                return max(0.0, ($lines[$a]['end'] + $lines[$b]['start']) / 2.0 + $offset);
            }
        }

        return max(0.0, $default + $offset);
    }

    /** @param array<string,array{start:float,end:float}> $lines */
    private function resolveEnd(array $beat, array $lines, float $t, float $dur): float
    {
        $end = $t + max(0.2, $dur);
        if (! empty($beat['until']) && isset($lines[$beat['until']])) {
            $end = $lines[$beat['until']]['end'] + ((float) ($beat['until_offset_ms'] ?? 0)) / 1000.0;
        } elseif (! empty($beat['until_line']) && isset($lines[$beat['until_line']])) {
            $end = $lines[$beat['until_line']]['end'];
        } elseif (isset($beat['duration_ms'])) {
            $end = $t + max(0.2, ((float) $beat['duration_ms']) / 1000.0);
        }

        return max($t + 0.18, $end);
    }

    private static function removeTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
