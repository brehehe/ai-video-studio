<?php

namespace App\Services\Nonu;

use App\Models\VideoProject;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * HyperFrames (HTML/CSS/GSAP -> MP4) renderer untuk NONU Studio v6.3.
 *
 * Dipakai sebagai renderer visual 2D (cartoon/story) di jalur artwork pipeline:
 * storyboard -> ElevenLabs VO (voice.py) -> HyperFrames artwork.mp4 ->
 * mix.py (audio + subtitle + QC) -> export.
 */
class HyperFramesRenderer
{
    public const CLI_VERSION = '0.10.79';

    public function config(): array
    {
        return [
            'enabled' => (bool) config('animation.hyperframes.enabled', true),
            'node' => (string) config('animation.hyperframes.node', '/opt/node22/bin/node'),
            'cli' => (string) config('animation.hyperframes.cli', '/opt/node22/bin/hyperframes'),
            'home' => (string) config('animation.hyperframes.home', '/var/www/.hyperframes-home'),
            'gsap' => (string) config('animation.hyperframes.gsap', '/opt/node22/lib/node_modules/hyperframes/dist/vendor/npm/gsap@3.15.0/dist/gsap.min.js'),
            'timeout' => (int) config('animation.hyperframes.timeout', 1800),
        ];
    }

    /** @return array{available:bool,reason:?string,version:string,node:string,cli:string} */
    public function available(): array
    {
        $c = $this->config();
        $reason = null;
        if (! $c['enabled']) {
            $reason = 'HyperFrames dinonaktifkan di konfigurasi.';
        } elseif (! is_executable($c['node']) || ! is_executable($c['cli'])) {
            $reason = 'CLI HyperFrames/Node 22 belum terpasang di server.';
        } elseif (! is_dir($c['home'].'/.cache/hyperframes/chrome')) {
            $reason = 'Browser headless HyperFrames belum tersedia (jalankan hyperframes browser ensure).';
        }

        return ['available' => $reason === null, 'reason' => $reason, 'version' => self::CLI_VERSION,
            'node' => $c['node'], 'cli' => $c['cli']];
    }

    private function env(): array
    {
        $c = $this->config();
        $path = dirname($c['node']).':/usr/local/bin:/usr/bin:/bin';

        return [
            'HOME' => $c['home'], 'PATH' => $path, 'HYPERFRAMES_NO_UPDATE_CHECK' => '1',
            'HYPERFRAMES_SKIP_SKILLS' => '1', 'FFMPEG_PATH' => '/usr/bin/ffmpeg',
        ];
    }

    private static function removeTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if ($f->isDir()) {
                @rmdir($f->getPathname());
            } else {
                @unlink($f->getPathname());
            }
        }
        @rmdir($dir);
    }

    private static function slug(string $text): string
    {
        $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text) ?? $text, '-'));

        return $s !== '' ? $s : 'char';
    }

    private static function hexFromName(string $name): string
    {
        $palette = ['#FFD23F', '#31C6B3', '#FF8A4C', '#F25F5C', '#7B61FF', '#4CC9F0'];
        $h = abs(crc32($name));

        return $palette[$h % count($palette)];
    }

    /** Crop 1 lembar ekspresi karakter (main + 4 ekspresi) menjadi tile siap pakai. */
    private function cropCharacterSheet(string $src, string $slug, string $assetsDir): array
    {
        if (! is_file($src)) {
            return [];
        }
        $data = @file_get_contents($src);
        $img = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $img) {
            return [];
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $regions = [
            'main' => [0.0, 0.0, 0.335, 1.0],
            'neutral' => [0.335, 0.0, 0.315, 0.5],
            'shock' => [0.665, 0.0, 0.33, 0.5],
            'worry' => [0.335, 0.5, 0.315, 0.5],
            'laugh' => [0.665, 0.5, 0.33, 0.5],
        ];
        $out = [];
        foreach ($regions as $expr => [$rx, $ry, $rw, $rh]) {
            $x = (int) round($rx * $w);
            $y = (int) round($ry * $h);
            $cw = max(1, min($w - $x, (int) round($rw * $w)));
            $ch = max(1, min($h - $y, (int) round($rh * $h)));
            $tile = imagecrop($img, ['x' => $x, 'y' => $y, 'width' => $cw, 'height' => $ch]);
            if (! $tile) {
                continue;
            }
            $file = "char_{$slug}_{$expr}.jpg";
            imagejpeg($tile, $assetsDir.'/'.$file, 93);
            imagedestroy($tile);
            $out[$expr] = $file;
        }
        imagedestroy($img);

        return $out;
    }

    public function frameBounds(array $plan): array
    {
        $fps = (int) ($plan['fps'] ?? 30);
        $bounds = [0];
        $cum = 0;
        foreach ($plan['shots'] as $shot) {
            $cum += (int) $shot['ms'];
            $b = (int) round($cum * $fps / 1000.0);
            if ($b <= end($bounds)) {
                $b = end($bounds) + 1;
            }
            $bounds[] = $b;
        }

        return $bounds;
    }

    private static function resolveTime(array $beat, array $lines, float $default = 0.0): float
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

    private static function resolveEnd(array $beat, array $lines, float $t, float $dur): float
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

    /**
     * Render komposisi HyperFrames untuk sebuah proyek artwork.
     * Menghasilkan work/artwork.mp4, cuts.json, render_report.json, hyperframes.zip.
     */
    public function render(VideoProject $project, string $work, array $plan, ?callable $onEvent = null): array
    {
        $avail = $this->available();
        if (! $avail['available']) {
            throw new RuntimeException('HyperFrames tidak tersedia: '.$avail['reason']);
        }
        $cfg = $this->config();
        $work = rtrim($work, '/');
        $hfDir = $work.'/hyperframes';
        $assetsDir = $hfDir.'/assets';
        $compDir = $hfDir.'/compositions';
        self::removeTree($hfDir);
        @mkdir($assetsDir, 0775, true);
        @mkdir($compDir, 0775, true);
        $started = microtime(true);

        $voice = json_decode((string) @file_get_contents($work.'/voice.json'), true) ?: [];
        $voiceLines = collect($voice['lines'] ?? [])->keyBy('id');
        $W = (int) ($plan['width'] ?? 1920);
        $H = (int) ($plan['height'] ?? 1080);
        $fps = (int) ($plan['fps'] ?? 30);
        $totalMs = (int) ($plan['duration_ms'] ?? array_sum(array_column($plan['shots'] ?? [], 'ms')));
        $totalDuration = round($totalMs / 1000.0, 3);
        $bounds = $this->frameBounds($plan);
        $hfOpt = is_array($project->options['artwork']['hyperframes'] ?? null) ? $project->options['artwork']['hyperframes'] : [];
        $scale = $W / 1920.0;

        // GSAP lokal untuk render deterministik (tanpa jaringan).
        $gsapSrc = $cfg['gsap'];
        if (! is_file($gsapSrc)) {
            foreach (glob('/opt/node22/lib/node_modules/hyperframes/dist/vendor/npm/gsap@*/dist/gsap.min.js') ?: [] as $candidate) {
                $gsapSrc = $candidate;
                break;
            }
        }
        if (! is_file($gsapSrc)) {
            throw new RuntimeException('Berkas GSAP lokal HyperFrames tidak ditemukan.');
        }
        copy($gsapSrc, $assetsDir.'/gsap.min.js');

        $project->loadMissing('scenes.characters');
        $scenes = $project->scenes->sortBy('scene_order')->values();

        // Aset gambar scene: mode berlapis (latar + potongan tokoh) atau ilustrasi tunggal.
        $characters = $scenes->flatMap(fn ($s) => $s->characters)->unique('id')->keyBy('name');
        $hfScenes = is_array($hfOpt['scenes'] ?? null) ? $hfOpt['scenes'] : [];
        $sceneImages = [];
        $sceneLayered = [];
        foreach ($scenes as $i => $scene) {
            $sc = $hfScenes[$i] ?? $hfScenes['scene_'.($i + 1)] ?? [];
            $sceneLayered[$i] = null;
            if (is_array($sc) && ! empty($sc['layers']) && is_array($sc['layers'])) {
                $bgSrc = $this->resolveImagePath((string) ($sc['background'] ?? ''));
                if ($bgSrc) {
                    $ext = strtolower(pathinfo($bgSrc, PATHINFO_EXTENSION)) ?: 'jpg';
                    $bgName = sprintf('scene-%02d-bg.%s', $i + 1, in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) ? $ext : 'jpg');
                    copy($bgSrc, $assetsDir.'/'.$bgName);
                    $layers = [];
                    foreach (array_values($sc['layers']) as $li => $layer) {
                        if (! is_array($layer)) {
                            continue;
                        }
                        $layerPath = $this->resolveImagePath((string) ($layer['image'] ?? ''));
                        $layerName = (string) ($layer['name'] ?? '');
                        if (! $layerPath && $layerName !== '' && isset($characters[$layerName])) {
                            $layerPath = $this->resolveImagePath((string) $characters[$layerName]->asset_path);
                        }
                        $dim = $layerPath ? @getimagesize($layerPath) : false;
                        if (! $layerPath || ! $dim) {
                            continue;
                        }
                        $lname = sprintf('layer-s%02d-%d.png', $i + 1, $li + 1);
                        copy($layerPath, $assetsDir.'/'.$lname);
                        $hPct = max(0.15, min(0.95, (float) ($layer['height'] ?? 0.7)));
                        $wPct = $hPct * $H * ($dim[0] / max(1, $dim[1])) / $W;
                        $layers[] = [
                            'name' => $layerName,
                            'file' => $lname, 'x' => max(0.03, min(0.97, (float) ($layer['x'] ?? 0.5))),
                            'bottom' => max(0.0, min(0.5, (float) ($layer['bottom'] ?? 0.02))),
                            'height' => $hPct, 'width' => round($wPct * 100.0, 3),
                            'flip' => ! empty($layer['flip']),
                            'motion_path' => is_array($layer['motion_path'] ?? null) ? $layer['motion_path'] : null,
                            'secondary' => array_values(array_map('strval', (array) ($layer['secondary'] ?? []))),
                            'expression' => (string) ($layer['expression'] ?? 'focused_rushed'),
                            'expression_transition' => is_array($layer['expression_transition'] ?? null) ? $layer['expression_transition'] : null,
                        ];
                    }
                    if ($layers !== []) {
                        $sceneImages[$i] = $bgName;
                        $sceneLayered[$i] = $layers;

                        continue;
                    }
                }
            }
            $src = $scene->illustration_image_path ? NonuStorage::abs($scene->illustration_image_path) : null;
            if (! $src || ! is_file($src)) {
                throw new RuntimeException('Ilustrasi adegan '.($i + 1).' belum tersedia untuk HyperFrames.');
            }
            $img = @imagecreatefromstring((string) file_get_contents($src));
            if (! $img) {
                throw new RuntimeException('Ilustrasi adegan '.($i + 1).' tidak dapat dibaca.');
            }
            $name = sprintf('scene-%02d.jpg', $i + 1);
            imagejpeg($img, $assetsDir.'/'.$name, 93);
            imagedestroy($img);
            $sceneImages[$i] = $name;
        }

        // Tile ekspresi karakter (dari Character Vault / sheet referensi).
        $charTiles = [];
        $charSlug = [];
        $charNames = [];
        foreach ($characters as $name => $char) {
            $path = null;
            if (isset($hfOpt['characters'][$name]['sheet'])) {
                $candidate = (string) $hfOpt['characters'][$name]['sheet'];
                $path = str_starts_with($candidate, '/') ? $candidate : NonuStorage::abs($candidate);
            }
            if (! $path || ! is_file($path)) {
                $path = $char->asset_path ? NonuStorage::abs($char->asset_path) : null;
            }
            if (! $path || ! is_file($path)) {
                continue;
            }
            $slug = self::slug($name);
            $tiles = $this->cropCharacterSheet($path, $slug, $assetsDir);
            if ($tiles !== []) {
                $charTiles[$name] = $tiles;
                $charSlug[$name] = $slug;
                $charNames[] = $name;
            }
        }

        $rootDuration = $totalDuration;
        $sceneHosts = [];
        $sceneMeta = [];
        $cumMs = 0;
        $castNames = [];
        foreach ($plan['cast'] ?? [] as $c) {
            $castNames[$c['id']] = $c['name'] ?? $c['id'];
        }

        foreach ($plan['shots'] as $si => $shot) {
            $ms = (int) $shot['ms'];
            $dur = round($ms / 1000.0, 3);
            $sceneOrder = $si + 1;
            $scCfg = $hfOpt['scenes'][$si] ?? $hfOpt['scenes']['scene_'.$sceneOrder] ?? [];
            $layersCfg = $sceneLayered[$si] ?? null;
            $lines = [];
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
                $lines[$id] = ['start' => $start, 'end' => min($dur, $end),
                    'speaker' => $castNames[$sp['speaker']] ?? ($sp['speaker'] ?? '')];
            }

            $focusMap = [];
            foreach (($scCfg['focus_map'] ?? []) as $name => $pt) {
                if (is_array($pt) && isset($pt[0], $pt[1])) {
                    $focusMap[(string) $name] = [(float) $pt[0], (float) $pt[1]];
                }
            }
            if ($focusMap === [] && is_array($shot['art']['cast'] ?? null)) {
                foreach ($shot['art']['cast'] as $name => $mark) {
                    if (is_array($mark) && isset($mark['x'], $mark['y'])) {
                        $focusMap[(string) $name] = [(float) $mark['x'], (float) $mark['y']];
                    }
                }
            }
            if ($focusMap === [] && is_array($layersCfg)) {
                foreach ($layersCfg as $layer) {
                    $faceY = 1.0 - $layer['bottom'] - $layer['height'] + $layer['height'] * 0.18;
                    $focusMap[$layer['name']] = [$layer['x'], max(0.06, min(0.85, $faceY))];
                }
            }
            $focusScale = (float) ($scCfg['focus_scale'] ?? 1.13);
            $focusScale = max(1.04, min(1.35, $focusScale));

            // Beat kamera dari tiap baris dialog (fokus ke pembicara).
            $cameraBeats = [];
            foreach ($lines as $ln) {
                $sp = $ln['speaker'];
                if (isset($focusMap[$sp])) {
                    [$fx, $fy] = $focusMap[$sp];
                    $cameraBeats[] = ['t' => max(0.0, $ln['start'] - 0.18), 'fx' => $fx, 'fy' => $fy, 'scale' => $focusScale];
                }
            }
            // Beat kustom (bahasa sehari-hari: line/after_line/before_line/between).
            $reactionBeats = [];
            $fxBeats = [];
            $shakeBeats = [];
            foreach (($scCfg['beats'] ?? []) as $beat) {
                if (! is_array($beat)) {
                    continue;
                }
                $type = (string) ($beat['type'] ?? 'fx');
                $t = self::resolveTime($beat, $lines, 0.0);
                if ($type === 'camera') {
                    $fx = $fy = null;
                    if (! empty($beat['character']) && isset($focusMap[$beat['character']])) {
                        [$fx, $fy] = $focusMap[$beat['character']];
                    } elseif (isset($beat['focus'][0], $beat['focus'][1])) {
                        $fx = (float) $beat['focus'][0];
                        $fy = (float) $beat['focus'][1];
                    }
                    if ($fx !== null) {
                        $cameraBeats[] = ['t' => max(0.0, $t), 'fx' => $fx, 'fy' => $fy,
                            'scale' => max(1.03, min(1.4, (float) ($beat['scale'] ?? $focusScale)))];
                    }
                } elseif ($type === 'reaction') {
                    $end = min($dur, self::resolveEnd($beat, $lines, $t, (float) ($beat['duration_ms'] ?? 1400) / 1000.0));
                    $reactionBeats[] = $beat + ['_t' => $t, '_end' => $end];
                } elseif ($type === 'fx') {
                    $end = min($dur, self::resolveEnd($beat, $lines, $t, (float) ($beat['duration_ms'] ?? 1100) / 1000.0));
                    $fxBeats[] = $beat + ['_t' => $t, '_end' => $end];
                } elseif ($type === 'shake') {
                    $d = max(0.15, min(1.2, (float) ($beat['duration_ms'] ?? 450) / 1000.0));
                    $shakeBeats[] = ['t' => $t, 'd' => $d, 'amp' => (float) ($beat['intensity'] ?? 16) * $scale];
                } elseif ($type === 'flash') {
                    $fxBeats[] = ['type' => 'fx', 'text' => '', 'text_mode' => 'flash', 'x' => 0.5, 'y' => 0.5,
                        'size' => 0, 'color' => (string) ($beat['color'] ?? '#ffffff'), '_t' => $t,
                        '_end' => min($dur, $t + max(0.12, (float) ($beat['duration_ms'] ?? 300) / 1000.0))];
                }
            }
            usort($cameraBeats, fn ($a, $b) => $a['t'] <=> $b['t']);
            usort($reactionBeats, fn ($a, $b) => $a['_t'] <=> $b['_t']);
            usort($fxBeats, fn ($a, $b) => $a['_t'] <=> $b['_t']);
            usort($shakeBeats, fn ($a, $b) => $a['t'] <=> $b['t']);

            $sid = 'scene-'.sprintf('%02d', $sceneOrder);
            $elements = [];
            $timeline = [];
            $track = 3;
            $camId = $sid.'-cam';
            $driftId = $sid.'-drift';

            // Background kamera: fokus + drift halus (tidak pernah diam total).
            $timeline[] = sprintf("tl.set('#%s', {scale:1.06, x:0, y:0, transformOrigin:'50%% 50%%'}, 0);", $camId);
            $timeline[] = sprintf("tl.fromTo('#%s', {scale:1.0, x:-%d, y:-%d}, {scale:1.055, x:%d, y:%d, duration:%.3f, ease:'sine.inOut'}, 0);",
                $driftId, (int) round($W * 0.006), (int) round($H * 0.006), (int) round($W * 0.006), (int) round($H * 0.006), $dur);
            $parallaxCfg = is_array($scCfg['parallax'] ?? null) ? $scCfg['parallax'] : [];
            $parallaxDir = (string) ($parallaxCfg['dir'] ?? 'drift');
            $parallaxPx = max(6, (int) round($W * max(0.006, min(0.05, (float) ($parallaxCfg['strength'] ?? 0.018)))));
            if ($parallaxDir === 'left') {
                $timeline[] = sprintf("tl.fromTo('#%s-bg', {x:%d, scale:1.1}, {x:-%d, scale:1.08, duration:%.3f, ease:'sine.inOut'}, 0);", $sid, $parallaxPx, $parallaxPx, $dur);
            } elseif ($parallaxDir === 'right') {
                $timeline[] = sprintf("tl.fromTo('#%s-bg', {x:-%d, scale:1.1}, {x:%d, scale:1.08, duration:%.3f, ease:'sine.inOut'}, 0);", $sid, $parallaxPx, $parallaxPx, $dur);
            } elseif ($parallaxDir === 'push_in') {
                $timeline[] = sprintf("tl.fromTo('#%s-bg', {scale:1.06}, {scale:1.12, duration:%.3f, ease:'sine.inOut'}, 0);", $sid, $dur);
            }
            foreach ($cameraBeats as $cb) {
                $s = max(1.04, (float) $cb['scale']);
                $maxX = ($s - 1.0) * $W / 2.0 * 0.86;
                $maxY = ($s - 1.0) * $H / 2.0 * 0.86;
                $x = max(-$maxX, min($maxX, -($cb['fx'] - 0.5) * $W * 0.66));
                $y = max(-$maxY, min($maxY, -($cb['fy'] - 0.5) * $H * 0.66));
                $timeline[] = sprintf("tl.to('#%s', {x:%.1f, y:%.1f, scale:%.3f, duration:0.8, ease:'power2.inOut'}, %.3f);",
                    $camId, $x, $y, $s, $cb['t']);
            }
            foreach ($shakeBeats as $sh) {
                $amp = max(2.0, (float) $sh['amp']);
                $steps = max(2, (int) round($sh['d'] / 0.055));
                $timeline[] = sprintf("tl.to('#%s', {keyframes:{x:[0,%d,%d,%d,%d,%d,0], y:[0,%d,%d,%d,%d,%d,0], easeEach:'power1.inOut'}, duration:%.3f}, %.3f);",
                    $camId, -$amp, $amp, -$amp * 0.7, $amp * 0.7, -$amp * 0.35, $amp * 0.25,
                    $amp * 0.6, -$amp * 0.6, $amp * 0.45, -$amp * 0.45, $amp * 0.25, -$amp * 0.25,
                    max(0.18, $sh['d']), $sh['t']);
            }

            // Reaksi karakter (kartu ekspresi dari character sheet).
            foreach ($reactionBeats as $ri => $rb) {
                $name = (string) ($rb['character'] ?? '');
                $expr = (string) ($rb['expr'] ?? 'neutral');
                if (! isset($charTiles[$name][$expr])) {
                    $expr = 'neutral';
                }
                if (! isset($charTiles[$name][$expr])) {
                    continue;
                }
                $rid = sprintf('%s-r%d', $sid, $ri + 1);
                $rin = $rid.'-in';
                $size = (float) ($rb['size'] ?? 230) * $scale;
                $nx = (float) ($rb['x'] ?? 0.06);
                $ny = (float) ($rb['y'] ?? 0.07);
                if ($nx > 1.0) {
                    $nx /= 1920.0;
                }
                if ($ny > 1.0) {
                    $ny /= 1080.0;
                }
                $left = $nx * $W;
                $top = $ny * $H;
                $rot = (float) ($rb['rotate'] ?? -5);
                $durEl = max(0.25, $rb['_end'] - $rb['_t']);
                $tone = self::hexFromName($name);
                $tag = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                $img = 'assets/'.$charTiles[$name][$expr];
                $elements[] = sprintf(
                    '<div id="%s" class="clip reaction" data-start="%.3f" data-duration="%.3f" data-track-index="%d" style="left:%.1fpx;top:%.1fpx;width:%.1fpx;height:%.1fpx;">'
                    .'<div id="%s" class="reaction-in"><img src="%s" alt=""><span class="reaction-tag" style="background:%s">%s</span></div></div>',
                    $rid, $rb['_t'], $durEl, $track++, $left, $top, $size, $size, $rin, $img, $tone, $tag);
                $timeline[] = sprintf("tl.fromTo('#%s', {scale:0.25, rotation:%.1f, opacity:0}, {scale:1, rotation:%.1f, opacity:1, duration:0.45, ease:'back.out(2.2)'}, %.3f);",
                    $rin, $rot - 14, $rot, $rb['_t']);
                $timeline[] = sprintf("tl.to('#%s', {opacity:0, scale:0.86, duration:0.16, ease:'power2.in'}, %.3f);",
                    $rin, max($rb['_t'] + 0.2, $rb['_end'] - 0.16));
            }

            // Onomatopoeia / teks aksi komik.
            foreach ($fxBeats as $fi => $fb) {
                $fid = sprintf('%s-f%d', $sid, $fi + 1);
                $fin = $fid.'-in';
                $isFlash = ($fb['text_mode'] ?? '') === 'flash';
                $nx = (float) ($fb['x'] ?? 0.5);
                $ny = (float) ($fb['y'] ?? 0.45);
                if ($nx > 1.0) {
                    $nx /= 1920.0;
                }
                if ($ny > 1.0) {
                    $ny /= 1080.0;
                }
                $rot = (float) ($fb['rotate'] ?? -4);
                $durEl = max(0.2, $fb['_end'] - $fb['_t']);
                if ($isFlash) {
                    $elements[] = sprintf('<div id="%s" class="clip flash" data-start="%.3f" data-duration="%.3f" data-track-index="%d" style="background:%s" data-layout-ignore></div>',
                        $fid, $fb['_t'], $durEl, $track++, htmlspecialchars((string) $fb['color'], ENT_QUOTES, 'UTF-8'));
                    $timeline[] = sprintf("tl.fromTo('#%s', {opacity:0.0}, {opacity:0.72, duration:0.08, ease:'power1.out'}, %.3f);", $fid, $fb['_t']);
                    $timeline[] = sprintf("tl.to('#%s', {opacity:0, duration:0.22, ease:'power1.in'}, %.3f);", $fid, max($fb['_t'] + 0.09, $fb['_end'] - 0.22));

                    continue;
                }
                $text = htmlspecialchars((string) ($fb['text'] ?? ''), ENT_QUOTES, 'UTF-8');
                if ($text === '') {
                    continue;
                }
                $size = (float) ($fb['size'] ?? 140) * $scale;
                $color = htmlspecialchars((string) ($fb['color'] ?? '#FFD23F'), ENT_QUOTES, 'UTF-8');
                $stroke = htmlspecialchars((string) ($fb['stroke'] ?? '#231A12'), ENT_QUOTES, 'UTF-8');
                $kind = preg_replace('/[^a-z0-9_-]/i', '', (string) ($fb['kind'] ?? 'comic')) ?: 'comic';
                $elements[] = sprintf(
                    '<div id="%s" class="clip fx" data-start="%.3f" data-duration="%.3f" data-track-index="%d" data-layout-ignore>'
                    .'<div id="%s" class="fx-in %s" style="left:%.2f%%;top:%.2f%%;font-size:%.1fpx;color:%s;--stroke:%s;--rot:%.1fdeg;">%s</div></div>',
                    $fid, $fb['_t'], $durEl, $track++, $fin, $kind, $nx * 100, $ny * 100, $size, $color, $stroke, $rot, $text);
                $timeline[] = sprintf("tl.fromTo('#%s', {scale:0.25, rotation:%.1f, opacity:0}, {scale:1.08, rotation:%.1f, opacity:1, duration:0.32, ease:'back.out(2.4)'}, %.3f);",
                    $fin, $rot - 10, $rot, $fb['_t']);
                $timeline[] = sprintf("tl.to('#%s', {scale:1.0, duration:0.25, ease:'power2.out'}, %.3f);", $fin, $fb['_t'] + 0.32);
                $timeline[] = sprintf("tl.to('#%s', {scale:1.14, opacity:0, duration:0.22, ease:'power2.in'}, %.3f);",
                    $fin, max($fb['_t'] + 0.45, $fb['_end'] - 0.22));
            }

            $layerPos = [];
            if (is_array($layersCfg)) {
                foreach ($layersCfg as $li => $layer) {
                    $fy = $focusMap[$layer['name']][1] ?? max(0.06, min(0.85, 1.0 - $layer['bottom'] - $layer['height'] + $layer['height'] * 0.18));
                    $layerPos[$layer['name']] = ['x' => $layer['x'], 'y' => $fy, 'base' => sprintf('%s-ch-%d', $sid, $li + 1)];
                }
            }
            $phoneSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8c1.4 2.8 3.8 5.2 6.6 6.6l2.2-2.2c.3-.3.8-.4 1.2-.3 1.3.4 2.7.6 4.2.6.7 0 1.2.5 1.2 1.2v3.5c0 .7-.5 1.2-1.2 1.2C10.6 21.4 2.6 13.4 2.6 3.4 2.6 2.7 3.1 2.2 3.8 2.2h3.5c.7 0 1.2.5 1.2 1.2 0 1.5.2 2.9.6 4.2.1.4 0 .9-.3 1.2l-2.2 2z"/></svg>';
            $handSvg = '<svg viewBox="0 0 120 120"><path d="M18 78 Q10 58 28 52 L62 38 Q74 34 78 44 Q82 54 70 58 L48 66 Q62 64 70 72 Q78 82 66 90 L40 102 Q24 106 18 92 Z" fill="#F3B98B" stroke="#3d2416" stroke-width="6" stroke-linejoin="round"/><path d="M62 30 Q86 18 104 34 Q114 50 100 64 Q84 74 66 62 Q54 48 62 30 Z" fill="#F6B63F" stroke="#3d2416" stroke-width="6"/><path d="M74 34 l6 -5 M86 38 l8 -3 M92 50 l8 2" stroke="#E45B33" stroke-width="5" stroke-linecap="round" fill="none"/><circle cx="78" cy="48" r="3" fill="#3d2416"/><circle cx="90" cy="56" r="3" fill="#3d2416"/></svg>';
            foreach ((is_array($scCfg['actions'] ?? null) ? $scCfg['actions'] : []) as $ai => $act) {
                if (! is_array($act)) {
                    continue;
                }
                $type = (string) ($act['type'] ?? '');
                $t = max(0.0, self::resolveTime($act, $lines, 0.2));
                $want = max(0.25, (float) ($act['duration_ms'] ?? 1500) / 1000.0);
                if ($t + 0.3 > $dur) {
                    $t = max(0.0, $dur - 0.5);
                }
                $aDur = min($want, max(0.25, $dur - $t - 0.02));
                $aid = sprintf('%s-a%d', $sid, $ai + 1);
                if ($type === 'call_split') {
                    $elements[] = sprintf(
                        '<div id="%1$s" class="clip act-call" data-start="%2$.3f" data-duration="%3$.3f" data-track-index="%4$d" data-layout-ignore>'
                        .'<div class="call-panel left"></div><div class="call-panel right"></div>'
                        .'<div class="call-badge left" id="%1$s-bl"><span class="ico">%5$s</span><i class="dot"></i></div>'
                        .'<div class="call-badge right" id="%1$s-br"><span class="ico">%5$s</span><i class="dot"></i></div>'
                        .'<div class="call-mid" id="%1$s-mid"><span class="wave"></span><span class="wave"></span><span class="wave"></span></div>'
                        .'</div>',
                        $aid, $t, $aDur, $track++, $phoneSvg
                    );
                    $timeline[] = sprintf("tl.fromTo('#%s-bl', {y:-70, opacity:0}, {y:0, opacity:1, duration:0.36, ease:'back.out(1.8)'}, %.3f);", $aid, $t);
                    $timeline[] = sprintf("tl.fromTo('#%s-br', {y:-70, opacity:0}, {y:0, opacity:1, duration:0.36, ease:'back.out(1.8)'}, %.3f);", $aid, $t + 0.08);
                    $pulses = max(1, (int) floor($aDur / 0.5));
                    $timeline[] = sprintf("tl.fromTo('#%s-mid .wave', {scale:0.6, opacity:0.35}, {scale:1.15, opacity:1, duration:0.45, repeat:%d, yoyo:true, stagger:0.14, ease:'sine.inOut'}, %.3f);", $aid, max(0, $pulses - 1), $t + 0.15);
                    $timeline[] = sprintf("tl.to('#%s', {opacity:0, duration:0.22}, %.3f);", $aid, max($t + 0.4, $t + $aDur - 0.22));
                } elseif ($type === 'phone_buzz') {
                    $target = (string) ($act['target'] ?? '');
                    $pos = $layerPos[$target] ?? null;
                    $xBase = $pos['x'] ?? 0.5;
                    $yBase = $pos['y'] ?? 0.42;
                    $px = $xBase < 0.55 ? min(0.9, $xBase + 0.16) : max(0.1, $xBase - 0.16);
                    $py = max(0.14, $yBase - 0.07);
                    $elements[] = sprintf(
                        '<div id="%1$s" class="clip act-phone" data-start="%2$.3f" data-duration="%3$.3f" data-track-index="%4$d" data-layout-ignore style="left:%5$.2f%%;top:%6$.2f%%">'
                        .'<div class="phone-box" id="%1$s-box"><span class="phone-shape">%7$s</span><span class="vib"><em></em><em></em><em></em></span></div>'
                        .'</div>',
                        $aid, $t, $aDur, $track++, $px * 100, $py * 100, $phoneSvg
                    );
                    $timeline[] = sprintf("tl.set('#%s', {xPercent:-50, yPercent:-50}, 0);", $aid);
                    $timeline[] = sprintf("tl.fromTo('#%s-box', {scale:0.35, opacity:0, y:24}, {scale:1, opacity:1, y:0, duration:0.28, ease:'back.out(2)'}, %.3f);", $aid, $t);
                    $cycles = max(1, (int) floor($aDur / 0.34));
                    $timeline[] = sprintf("tl.to('#%s-box', {keyframes:{x:[0,-7,7,-6,6,-4,4,0], rotation:[0,-4,4,-3,3,-2,2,0]}, duration:0.34, repeat:%d, ease:'power1.inOut'}, %.3f);", $aid, max(0, $cycles - 1), $t + 0.26);
                    $timeline[] = sprintf("tl.to('#%s', {opacity:0, duration:0.2}, %.3f);", $aid, max($t + 0.4, $t + $aDur - 0.2));
                } elseif ($type === 'eat') {
                    $target = (string) ($act['target'] ?? '');
                    $pos = $layerPos[$target] ?? null;
                    $tx = $pos['x'] ?? 0.8;
                    $ty = $pos['y'] ?? 0.78;
                    $plateX = $tx;
                    $plateY = min(0.92, $ty + 0.115);
                    $mouthY = max(0.12, $ty - 0.01);
                    $dx = round(($tx < 0.5 ? 22 : -22) * $scale, 1);
                    $dy = round(($mouthY - $plateY) * $H, 1);
                    $bites = min(3, max(1, (int) ($act['bites'] ?? 3)));
                    $elements[] = sprintf(
                        '<div id="%1$s" class="clip act-eat" data-start="%2$.3f" data-duration="%3$.3f" data-track-index="%4$d" data-layout-ignore>'
                        .'<div class="eat-plate" id="%1$s-plate" style="left:%5$.2f%%;top:%6$.2f%%"><span class="bite b0"></span><span class="bite b1"></span><span class="bite b2"></span></div>'
                        .'<div class="eat-hand" id="%1$s-hand" style="left:%5$.2f%%;top:%6$.2f%%">%7$s</div>'
                        .'</div>',
                        $aid, $t, $aDur, $track++, $plateX * 100, $plateY * 100, $handSvg
                    );
                    $timeline[] = sprintf("tl.set('#%s-plate, #%s-hand', {xPercent:-50, yPercent:-50}, 0);", $aid, $aid);
                    $timeline[] = sprintf("tl.fromTo('#%s-plate', {scale:0.3, opacity:0, rotation:-8}, {scale:1, opacity:1, rotation:0, duration:0.3, ease:'back.out(1.8)'}, %.3f);", $aid, $t);
                    $timeline[] = sprintf("tl.fromTo('#%s-hand', {opacity:0, rotation:-10, x:0, y:0}, {opacity:1, rotation:-10, duration:0.16}, %.3f);", $aid, $t + 0.12);
                    $cycle = min(0.8, max(0.45, ($aDur - 0.45) / max(1, $bites)));
                    for ($k = 0; $k < $bites; $k++) {
                        $bt = $t + 0.28 + $k * $cycle;
                        $timeline[] = sprintf("tl.to('#%s-hand', {x:%.1f, y:%.1f, rotation:8, duration:%.3f, ease:'power2.inOut'}, %.3f);", $aid, $dx, $dy, $cycle * 0.52, $bt);
                        $timeline[] = sprintf("tl.to('#%s-plate .bite.b%d', {scale:0, opacity:0, duration:0.16, ease:'power1.in'}, %.3f);", $aid, $k % 3, $bt + $cycle * 0.48);
                        $timeline[] = sprintf("tl.to('#%s-hand', {x:0, y:0, rotation:-10, duration:%.3f, ease:'power2.inOut'}, %.3f);", $aid, $cycle * 0.4, $bt + $cycle * 0.56);
                    }
                    $timeline[] = sprintf("tl.to('#%s', {opacity:0, duration:0.22}, %.3f);", $aid, max($t + 0.4, $t + $aDur - 0.22));
                } elseif ($type === 'pay') {
                    $from = (string) ($act['from'] ?? '');
                    $to = (string) ($act['to'] ?? '');
                    $fp = $layerPos[$from] ?? null;
                    $tp = $layerPos[$to] ?? null;
                    $fx = $fp['x'] ?? 0.3;
                    $fy = min(0.9, ($fp['y'] ?? 0.42) + 0.05);
                    $ttx = $tp['x'] ?? 0.7;
                    $tty = min(0.9, ($tp['y'] ?? 0.42) + 0.05);
                    $pdx = round(($ttx - $fx) * $W, 1);
                    $pdy = round(($tty - $fy) * $H, 1);
                    $arc = round($H * 0.1, 1);
                    $coins = '';
                    foreach ([0, 1, 2] as $ci) {
                        $coins .= sprintf('<span class="pay-coin" id="%1$s-c%2$d" style="left:%3$.2f%%;top:%4$.2f%%"><i style="width:34%%;height:34%%;border-radius:50%%;border:2px solid #3d2416;display:block"></i></span>', $aid, $ci, $fx * 100, $fy * 100);
                    }
                    $elements[] = sprintf(
                        '<div id="%1$s" class="clip act-pay" data-start="%2$.3f" data-duration="%3$.3f" data-track-index="%4$d" data-layout-ignore>%5$s</div>',
                        $aid, $t, $aDur, $track++, $coins
                    );
                    foreach ([0, 1, 2] as $ci) {
                        $timeline[] = sprintf("tl.set('#%s-c%d', {xPercent:-50, yPercent:-50}, 0);", $aid, $ci);
                        $timeline[] = sprintf("tl.fromTo('#%s-c%d', {opacity:0, scale:0.4, x:0, y:0}, {opacity:1, scale:1, duration:0.16}, %.3f);", $aid, $ci, $t + 0.08 + $ci * 0.12);
                        $timeline[] = sprintf("tl.to('#%s-c%d', {keyframes:{x:[0, %.1f, %.1f], y:[0, %.1f, %.1f]}, duration:0.72, ease:'power1.inOut'}, %.3f);", $aid, $ci, $pdx * 0.5, $pdx, -$arc, $pdy, $t + 0.14 + $ci * 0.12);
                        $timeline[] = sprintf("tl.to('#%s-c%d', {opacity:0, scale:0.5, duration:0.16}, %.3f);", $aid, $ci, $t + 0.86 + $ci * 0.12);
                    }
                    $timeline[] = sprintf("tl.to('#%s', {opacity:0, duration:0.2}, %.3f);", $aid, max($t + 0.5, $t + $aDur - 0.2));
                } elseif ($type === 'gesture') {
                    // Kebijakan teks: gestur/emosi disampaikan lewat gerak, ekspresi, SFX — tanpa label tulisan.
                    continue;
                }
            }

            $layersHtml = '';
            if (is_array($layersCfg)) {
                foreach ($layersCfg as $li => $layer) {
                    $baseId = sprintf('%s-ch-%d', $sid, $li + 1);
                    $imgClass = 'char'.($layer['flip'] ? ' flip' : '');
                    $layersHtml .= sprintf(
                        '<div class="layer" id="%s" style="left:%.3f%%;bottom:%.3f%%;width:%.3f%%;height:%.3f%%;z-index:%d">'
                        .'<div class="shadow"></div>'
                        .'<div class="idle" id="%s-idle"><div class="talk" id="%s-talk"><img class="%s" src="assets/%s" alt=""></div></div>'
                        .'</div>',
                        $baseId,
                        $layer['x'] * 100, $layer['bottom'] * 100, $layer['width'], $layer['height'] * 100, 10 + $li,
                        $baseId, $baseId, $imgClass, $layer['file']
                    );
                    $enterDelay = 0.04 + $li * 0.06;
                    $timeline[] = sprintf("tl.fromTo('#%s-talk', {opacity:0, scaleX:0.86, scaleY:0.86, y:44}, {opacity:1, scaleX:1, scaleY:1, y:0, duration:0.38, ease:'back.out(1.7)'}, %.3f);", $baseId, $enterDelay);
                    $path = is_array($layer['motion_path'] ?? null) ? array_values($layer['motion_path']) : [];
                    $moving = false;
                    $prevT = 0.0;
                    $firstWp = true;
                    foreach ($path as $wp) {
                        if (! is_array($wp)) {
                            continue;
                        }
                        $wt = max(0.0, min(1.0, (float) ($wp['t'] ?? 0)));
                        $wx = (float) ($wp['x'] ?? $layer['x']);
                        $wy = (float) ($wp['y'] ?? (1.0 - (float) $layer['bottom']));
                        $dx = ($wx - (float) $layer['x']) * $W;
                        $dy = ($wy - (1.0 - (float) $layer['bottom'])) * $H;
                        $ws = is_numeric($wp['scale'] ?? null) ? max(0.4, min(1.8, (float) $wp['scale'])) : 1.0;
                        if (abs($dx) > 4 || abs($dy) > 4) {
                            $moving = true;
                        }
                        if ($firstWp) {
                            $firstWp = false;
                            $prevT = $wt;
                            $timeline[] = sprintf("tl.set('#%s', {xPercent:-50, x:%.1f, y:%.1f, scale:%.3f, transformOrigin:'50%% 100%%'}, 0);", $baseId, $dx, $dy, $ws);

                            continue;
                        }
                        $segDur = max(0.05, ($wt - $prevT) * $dur);
                        if ($wt > $prevT + 0.001) {
                            $timeline[] = sprintf("tl.to('#%s', {x:%.1f, y:%.1f, scale:%.3f, duration:%.3f, ease:'sine.inOut'}, %.3f);", $baseId, $dx, $dy, $ws, $segDur, $prevT * $dur);
                            $prevT = $wt;
                        }
                    }
                    $sec = array_values(array_map('strval', (array) ($layer['secondary'] ?? [])));
                    $bouncy = $moving || in_array('step_bounce', $sec, true) || in_array('arm_swing', $sec, true);
                    $petLike = in_array('tail_flick', $sec, true) || in_array('ear_twitch', $sec, true) || in_array('bell_swing', $sec, true);
                    if ($bouncy) {
                        $bounceCycles = max(1, (int) floor(max(0.3, $dur - 0.2) / 0.34));
                        $timeline[] = sprintf("tl.fromTo('#%s-idle', {y:0, rotation:0}, {y:-14, rotation:%s, duration:0.17, repeat:%d, yoyo:true, ease:'sine.inOut'}, %.3f);",
                            $baseId, $li % 2 ? '-1.4' : '1.4', $bounceCycles * 2 - 1, 0.15 + $li * 0.05);
                    } elseif ($petLike) {
                        $petCycles = max(1, (int) floor(max(0.5, $dur - 0.6) / 0.9));
                        $timeline[] = sprintf("tl.fromTo('#%s-idle', {y:0, rotation:0}, {y:-6, rotation:%s, duration:0.9, repeat:%d, yoyo:true, ease:'sine.inOut'}, %.3f);",
                            $baseId, $li % 2 ? '-1.4' : '1.4', max(0, $petCycles - 1), 0.3 + $li * 0.17);
                    } else {
                        $idleCycles = max(1, (int) floor(max(0.5, $dur - 0.6) / 1.3));
                        $timeline[] = sprintf("tl.fromTo('#%s-idle', {y:0, rotation:0}, {y:-9, rotation:%s, duration:1.3, repeat:%d, yoyo:true, ease:'sine.inOut'}, %.3f);",
                            $baseId, $li % 2 ? '-0.8' : '0.8', max(0, $idleCycles - 1), 0.3 + $li * 0.17);
                    }
                    $exprTrans = is_array($layer['expression_transition'] ?? null) ? $layer['expression_transition'] : null;
                    if ($exprTrans && is_numeric($exprTrans['at_progress'] ?? null)) {
                        $at = max(0.05, min(0.95, (float) $exprTrans['at_progress']));
                        $timeline[] = sprintf("tl.to('#%s-idle', {scale:1.045, duration:0.16, repeat:1, yoyo:true, ease:'sine.out'}, %.3f);", $baseId, $at * $dur);
                    }
                    foreach ($lines as $ln) {
                        if (($ln['speaker'] ?? '') !== $layer['name']) {
                            continue;
                        }
                        $s = max(0.0, (float) $ln['start'] - 0.04);
                        $e = min($dur, max($s + 0.15, (float) $ln['end']));
                        $cycles = max(1, (int) floor(($e - $s) / 0.32));
                        $timeline[] = sprintf("tl.to('#%s-talk', {scaleY:1.045, scaleX:0.975, duration:0.16, repeat:%d, yoyo:true, ease:'sine.inOut'}, %.3f);", $baseId, max(0, $cycles - 1), $s);
                        $timeline[] = sprintf("tl.set('#%s-talk', {scaleX:1, scaleY:1}, %.3f);", $baseId, min($dur - 0.02, $s + 0.32 * $cycles));
                    }
                }
            }

            if (is_array($layersCfg)) {
                $needsTable = ! empty($scCfg['table']);
                if ($needsTable) {
                    $layersHtml .= '<div class="fg-table"><span class="table-top"></span><i class="jar j1"></i><i class="jar j2"></i></div>';
                }
                $split = is_array($scCfg['split_screen'] ?? null) ? $scCfg['split_screen'] : [];
                if (! empty($split['enabled'])) {
                    $verticalDivider = ($split['orientation'] ?? 'left_right') !== 'top_bottom';
                    $layersHtml .= $verticalDivider
                        ? '<div class="split-divider" style="left:50%;top:0;bottom:0;width:6px"></div>'
                        : '<div class="split-divider" style="left:0;right:0;top:50%;height:6px"></div>';
                }
                $layersHtml .= '<div class="ambient"><span class="mote m1"></span><span class="mote m2"></span><span class="mote m3"></span><span class="mote m4"></span><span class="leaf l1"></span><span class="leaf l2"></span></div>';
                $ambCycles = max(1, (int) floor($dur / 2.4));
                foreach ([1, 2, 3, 4] as $mi) {
                    $timeline[] = sprintf("tl.fromTo('#%s .ambient .m%d', {x:0, y:0, opacity:0.15}, {x:%d, y:-%d, opacity:0.65, duration:2.2, repeat:%d, yoyo:true, ease:'sine.inOut'}, %.3f);",
                        $sid, $mi, $mi % 2 ? 28 : -24, 24 + $mi * 8, max(0, $ambCycles - 1), 0.1 * $mi);
                }
                $timeline[] = sprintf("tl.fromTo('#%s .ambient .l1', {x:-40, y:0, rotation:-12}, {x:%d, y:%d, rotation:26, duration:%.3f, ease:'none'}, 0);",
                    $sid, (int) round($W * 0.06), (int) round($H * 0.04), $dur);
                $timeline[] = sprintf("tl.fromTo('#%s .ambient .l2', {x:%d, y:%d, rotation:18}, {x:%d, y:%d, rotation:-20, duration:%.3f, ease:'none'}, 0);",
                    $sid, (int) round($W * 0.03), (int) round(-$H * 0.04), (int) round(-$W * 0.05), (int) round($H * 0.04), $dur);
            }

            $sceneHtml = $this->sceneTemplate($sid, $sceneOrder, $W, $H, $sceneImages[$si], $dur, implode("\n", $elements), implode("\n", $timeline), $layersHtml);
            file_put_contents($compDir.'/'.$sid.'.html', $sceneHtml);
            $sceneHosts[] = sprintf(
                '<div id="%s" data-composition-id="%s" data-composition-src="compositions/%s.html" data-start="%.3f" data-duration="%.3f" data-track-index="1" data-track-kind="graphics" data-width="%d" data-height="%d"></div>',
                $sid, $sid, $sid, $cumMs / 1000.0, $dur, $W, $H);
            $sceneMeta[] = ['scene' => $sceneOrder, 'id' => $sid, 'duration' => $dur, 'lines' => $lines,
                'camera_beats' => count($cameraBeats), 'reaction_beats' => count($reactionBeats), 'fx_beats' => count($fxBeats),
                'layers' => is_array($layersCfg) ? count($layersCfg) : 0, 'focus_map' => $focusMap];
            $cumMs += $ms;
        }

        // Root index.html.
        $rootHtml = $this->rootTemplate($W, $H, $fps, $rootDuration, implode("\n", $sceneHosts));
        file_put_contents($hfDir.'/index.html', $rootHtml);
        file_put_contents($hfDir.'/hyperframes.json', json_encode(['name' => 'nonu-'.$project->id, 'engine' => 'hyperframes', 'version' => self::CLI_VERSION, 'fps' => $fps, 'width' => $W, 'height' => $H], JSON_PRETTY_PRINT));
        file_put_contents($hfDir.'/meta.json', json_encode(['project_id' => $project->id, 'title' => $plan['title'] ?? $project->title, 'engine' => 'hyperframes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // 1) check kontrak HyperFrames
        $check = new Process([$cfg['node'], $cfg['cli'], 'check', '--json'], $hfDir, $this->env());
        $check->setTimeout(180);
        $check->run();
        $checkOut = $check->getOutput();
        $checkErr = $check->getErrorOutput();
        file_put_contents($hfDir.'/check.log', $checkOut."\n".$checkErr);
        file_put_contents($hfDir.'/check.json', $checkOut);
        if (! $check->isSuccessful()) {
            $tail = trim(substr($checkOut."\n".$checkErr, -1200));
            throw new RuntimeException('HyperFrames check gagal: '.$tail);
        }

        // 2) render MP4
        if ($onEvent) {
            $onEvent(['stage' => 'rendering', 'sub' => 'hyperframes', 'done' => 0, 'total' => 100, 'message' => 'Merender animasi 2D HyperFrames…']);
        }
        $render = new Process([$cfg['node'], $cfg['cli'], 'render', '--quality', 'looks', '--fps', (string) $fps, '-o', 'artwork.mp4'], $hfDir, $this->env());
        $render->setTimeout($cfg['timeout']);
        $log = '';
        $lastPct = -1;
        $render->start();
        try {
            $render->wait(function (string $type, string $buffer) use (&$log, &$lastPct, $onEvent): void {
                $log .= $buffer;
                if (strlen($log) > 400000) {
                    $log = substr($log, -200000);
                }
                if ($onEvent && preg_match_all('/@hf-progress\s+(\{[^\n]+\})/', $buffer, $m)) {
                    foreach ($m[1] as $json) {
                        $j = json_decode($json, true);
                        if (is_array($j) && isset($j['pct'])) {
                            $pct = max(0, min(100, (int) $j['pct']));
                            if ($pct !== $lastPct) {
                                $lastPct = $pct;
                                $code = $j['code'] ?? 'render';
                                $label = $code === 'capture' ? 'Mengambil frame animasi HyperFrames' : ($code === 'encode' ? 'Encoding HyperFrames' : ($code === 'assemble' ? 'Merakit video HyperFrames' : 'Merender HyperFrames'));
                                $onEvent(['stage' => 'rendering', 'sub' => 'hyperframes', 'done' => $pct, 'total' => 100,
                                    'message' => $label.'… '.$pct.'%']);
                            }
                        }
                    }
                }
            });
        } catch (\Throwable $e) {
            if ($render->isRunning()) {
                $render->stop(1);
            }
            file_put_contents($hfDir.'/render.log', $log);
            throw $e;
        }
        file_put_contents($hfDir.'/render.log', $log);
        if (! $render->isSuccessful()) {
            $tail = trim(substr($log, -1000));
            throw new RuntimeException('HyperFrames render gagal: '.$tail);
        }
        if (! is_file($hfDir.'/artwork.mp4') || filesize($hfDir.'/artwork.mp4') < 1000) {
            throw new RuntimeException('HyperFrames tidak menghasilkan artwork.mp4.');
        }
        copy($hfDir.'/artwork.mp4', $work.'/artwork.mp4');
        @unlink($hfDir.'/artwork.mp4');

        // 3) probe + laporan untuk mix.py / QA
        $probeProc = new Process(['ffprobe', '-v', 'error', '-count_frames', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height,nb_read_frames,r_frame_rate,codec_name', '-of', 'json', $work.'/artwork.mp4']);
        $probeProc->setTimeout(120);
        $probeProc->run();
        $pinfo = json_decode($probeProc->getOutput(), true)['streams'][0] ?? [];
        $frames = (int) ($pinfo['nb_read_frames'] ?? 0);
        $pw = (int) ($pinfo['width'] ?? $W);
        $ph = (int) ($pinfo['height'] ?? $H);
        $expectedFrames = (int) end($bounds);
        if ($frames !== $expectedFrames || $pw !== $W || $ph !== $H) {
            throw new RuntimeException("HyperFrames output tidak sesuai: {$pw}x{$ph} {$frames} frame (harus {$W}x{$H} {$expectedFrames} frame).");
        }
        $cuts = [];
        foreach ($plan['shots'] as $si => $shot) {
            $cuts[] = ['scene' => $si + 1, 'start' => $bounds[$si], 'end' => $bounds[$si + 1],
                'stills' => false, 'engine' => 'hyperframes', 'width' => $W, 'height' => $H,
                'segments' => [['start' => 0, 'stop' => $bounds[$si + 1] - $bounds[$si], 'length' => $bounds[$si + 1] - $bounds[$si]]]];
        }
        file_put_contents($work.'/cuts.json', json_encode($cuts, JSON_PRETTY_PRINT));
        $report = [
            'version' => '6.3', 'engine' => 'hyperframes', 'fps' => $fps, 'width' => $W, 'height' => $H,
            'frames' => $frames, 'duration_ms' => $totalMs, 'bounds' => $bounds,
            'shots' => array_map(fn ($sh, $i) => ['id' => $sh['id'], 'start_ms' => array_sum(array_column(array_slice($plan['shots'], 0, $i), 'ms')), 'ms' => (int) $sh['ms'], 'start_frame' => $bounds[$i], 'end_exclusive' => $bounds[$i + 1], 'camera' => $sh['camera'] ?? null, 'set' => $sh['set'] ?? null], $plan['shots'], array_keys($plan['shots'])),
            'render_seconds' => round(microtime(true) - $started, 2),
            'gpu' => null, 'face_motion' => [],
            'hyperframes' => [
                'cli_version' => self::CLI_VERSION, 'project_dir' => 'hyperframes', 'archive' => 'hyperframes.zip',
                'html_editable' => true, 'scenes' => array_map(fn ($s) => ['scene' => $s['scene'], 'id' => $s['id'], 'duration' => $s['duration'], 'camera_beats' => $s['camera_beats'], 'reaction_beats' => $s['reaction_beats'], 'fx_beats' => $s['fx_beats']], $sceneMeta),
            ],
        ];
        file_put_contents($work.'/render_report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // 4) arsip proyek HTML HyperFrames agar bisa diedit ulang / diunduh.
        $zipPath = $work.'/hyperframes.zip';
        $zip = new \ZipArchive;
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
            $base = $hfDir;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile()) {
                    continue;
                }
                $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($base))), '/');
                if (str_starts_with($rel, '.hyperframes/') || $rel === 'artwork.mp4') {
                    continue;
                }
                $zip->addFile($file->getPathname(), $rel);
            }
            $zip->close();
        }
        if ($onEvent) {
            $onEvent(['stage' => 'rendering', 'sub' => 'hyperframes', 'done' => 100, 'total' => 100, 'message' => 'Render HyperFrames selesai.']);
        }

        return $report;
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

    private function rootTemplate(int $W, int $H, int $fps, float $duration, string $sceneHosts): string
    {
        return <<<HTML
<!doctype html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width={$W}, height={$H}">
<script src="assets/gsap.min.js"></script>
<style>
  *{box-sizing:border-box}
  html,body{margin:0;padding:0;width:{$W}px;height:{$H}px;overflow:hidden;background:#1b130e}
  #root{position:relative;width:100%;height:100%;overflow:hidden;background:#1b130e}
</style>
</head>
<body>
<div id="root" data-composition-id="main" data-start="0" data-duration="{$duration}" data-width="{$W}" data-height="{$H}" data-fps="{$fps}">
{$sceneHosts}
</div>
<script>
  window.__timelines = window.__timelines || {};
  const mainTl = gsap.timeline({ paused: true });
  window.__timelines["main"] = mainTl;
  mainTl.seek(0);
</script>
</body>
</html>
HTML;
    }

    private function sceneTemplate(string $sid, int $sceneOrder, int $W, int $H, string $image, float $duration, string $elements, string $timeline, string $layersHtml = ''): string
    {
        return <<<HTML
<template>
<style>
  #{$sid}{position:absolute;inset:0;overflow:hidden;background:#f6ead6;font-family:'Nunito',sans-serif}
  #{$sid} .camera,#{$sid} .drift{position:absolute;inset:0}
  #{$sid} .drift{will-change:transform}
  #{$sid} .bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}
  #{$sid} .layer{position:absolute;transform:translateX(-50%);pointer-events:none}
  #{$sid} .layer .shadow{position:absolute;left:8%;right:8%;bottom:-1.4%;height:9%;border-radius:50%;background:radial-gradient(ellipse at center, rgba(38,22,10,.42) 0%, rgba(38,22,10,.2) 48%, rgba(38,22,10,0) 74%);filter:blur(2px)}
  #{$sid} .layer .idle,#{$sid} .layer .talk{position:absolute;inset:0;transform-origin:50% 100%}
  #{$sid} .layer .char{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;object-position:50% 100%;display:block;filter:drop-shadow(0 4px 0 rgba(61,36,22,.16))}
  #{$sid} .layer .char.flip{transform:scaleX(-1)}
  #{$sid} .vignette{position:absolute;inset:0;pointer-events:none;background:radial-gradient(ellipse at center, rgba(0,0,0,0) 55%, rgba(24,13,5,.24) 100%)}
  #{$sid} .reaction{position:absolute;pointer-events:none;z-index:20}
  #{$sid} .reaction-in{position:absolute;inset:0;border-radius:26px;overflow:hidden;background:#fff8ea;border:7px solid #231a12;box-shadow:9px 10px 0 #231a12;transform-origin:50% 60%}
  #{$sid} .reaction-in img{width:100%;height:100%;object-fit:cover;display:block}
  #{$sid} .reaction-tag{position:absolute;left:10px;bottom:10px;padding:5px 14px 6px;border-radius:999px;border:4px solid #231a12;font-family:'Nunito',sans-serif;font-weight:900;font-size:24px;line-height:1;color:#231a12;box-shadow:3px 3px 0 #231a12;white-space:nowrap}
  #{$sid} .fx{position:absolute;inset:0;pointer-events:none;z-index:25}
  #{$sid} .fx-in{position:absolute;transform:translate(-50%,-50%);font-family:'Archivo Black',sans-serif;font-weight:900;letter-spacing:.01em;line-height:.95;text-align:center;white-space:nowrap;color:#FFD23F;-webkit-text-stroke:9px var(--stroke,#231a12);paint-order:stroke fill;text-shadow:8px 9px 0 #231a12;transform-origin:50% 50%}
  #{$sid} .fx-in.bubble{font-family:'Nunito',sans-serif;font-weight:900;font-size:inherit;background:#fff8ea;color:#231a12;border:7px solid #231a12;border-radius:26px;padding:14px 30px 16px;box-shadow:8px 9px 0 #231a12;-webkit-text-stroke:0;text-shadow:none}
  #{$sid} .flash{position:absolute;inset:0;pointer-events:none;z-index:30}
  #{$sid} .act-call{position:absolute;inset:0;pointer-events:none;z-index:17}
  #{$sid} .call-panel{position:absolute;top:1.5%;bottom:1.5%;width:49%;border:5px dashed rgba(255,214,90,.78);border-radius:28px;box-shadow:inset 0 0 0 4px rgba(35,26,18,.16)}
  #{$sid} .call-panel.left{left:0.6%}
  #{$sid} .call-panel.right{right:0.6%}
  #{$sid} .call-badge{position:absolute;top:4.2%;display:flex;align-items:center;gap:10px;padding:9px 20px;border-radius:999px;border:5px solid #2c1a0f;background:#fff7e6;box-shadow:5px 6px 0 #2c1a0f;font-family:'Nunito',sans-serif;font-weight:900;font-size:27px;color:#2c1a0f;line-height:1}
  #{$sid} .call-badge.left{left:3%}
  #{$sid} .call-badge.right{right:3%}
  #{$sid} .call-badge .ico{width:30px;height:30px;display:inline-block}
  #{$sid} .call-badge .ico svg{width:100%;height:100%;fill:#2c1a0f}
  #{$sid} .call-badge .dot{width:14px;height:14px;border-radius:50%;background:#32b36b;border:3px solid #2c1a0f;display:inline-block}
  #{$sid} .call-mid{position:absolute;top:5.8%;left:50%;display:flex;gap:10px;transform:translateX(-50%)}
  #{$sid} .call-mid .wave{width:16px;height:16px;border-radius:50%;background:#ffd23f;border:4px solid #2c1a0f;display:block}
  #{$sid} .act-phone{position:absolute;z-index:24;pointer-events:none}
  #{$sid} .phone-box{display:flex;align-items:center;gap:12px;padding:10px 18px 10px 12px;border-radius:20px;border:6px solid #231a12;background:#fff8ea;box-shadow:6px 7px 0 #231a12;transform-origin:50% 50%}
  #{$sid} .phone-shape{width:42px;height:42px;display:block}
  #{$sid} .phone-shape svg{width:100%;height:100%;fill:#e3523e}
  #{$sid} .phone-txt{display:flex;flex-direction:column;gap:4px;font-family:'Nunito',sans-serif;font-weight:900;font-size:22px;line-height:1;color:#231a12;white-space:nowrap}
  #{$sid} .vib{display:flex;gap:4px;height:10px}
  #{$sid} .vib em{width:8px;height:10px;border-radius:4px;background:#f08a3c;display:block}
  #{$sid} .act-eat{position:absolute;inset:0;pointer-events:none;z-index:19}
  #{$sid} .eat-plate{position:absolute;width:8.4%;aspect-ratio:150/58;border-radius:50%;background:#fffdf5;border:6px solid #3d2416;box-shadow:4px 5px 0 rgba(45,26,12,.28);transform-origin:50% 50%}
  #{$sid} .eat-plate .bite{position:absolute;top:14%;width:22%;aspect-ratio:1/1;border-radius:50%;background:#f6b63f;border:4px solid #3d2416;box-shadow:inset -3px -3px 0 rgba(200,120,30,.35)}
  #{$sid} .eat-plate .bite.b0{left:9%}
  #{$sid} .eat-plate .bite.b1{left:39%}
  #{$sid} .eat-plate .bite.b2{left:69%}
  #{$sid} .eat-hand{position:absolute;width:7.2%;aspect-ratio:1/1;transform-origin:50% 50%}
  #{$sid} .eat-hand svg{width:100%;height:100%;display:block;overflow:visible}
  #{$sid} .eat-note{position:absolute;font-family:'Archivo Black','Nunito',sans-serif;font-weight:900;font-size:52px;color:#ffd23f;-webkit-text-stroke:8px #231a12;paint-order:stroke fill;letter-spacing:1px;white-space:nowrap;text-shadow:4px 5px 0 #231a12;transform-origin:50% 50%}
  #{$sid} .act-pay{position:absolute;inset:0;pointer-events:none;z-index:21}
  #{$sid} .pay-coin{position:absolute;width:3.4%;aspect-ratio:1/1;border-radius:50%;background:#ffd23f;border:5px solid #3d2416;box-shadow:2px 3px 0 #3d2416;display:grid;place-items:center;font-family:'Nunito',sans-serif;font-weight:900;font-size:26px;color:#3d2416;line-height:1}
  #{$sid} .pay-ting{position:absolute;font-family:'Archivo Black','Nunito',sans-serif;font-weight:900;font-size:48px;color:#fff3c4;-webkit-text-stroke:7px #231a12;paint-order:stroke fill;white-space:nowrap;text-shadow:4px 5px 0 #231a12}
  #{$sid} .gesture-tag{position:absolute;z-index:22;pointer-events:none;background:#fff8ea;border:5px solid #231a12;border-radius:16px;padding:7px 16px 8px;font-family:'Archivo Black','Nunito',sans-serif;font-weight:900;font-size:30px;line-height:1;color:#231a12;box-shadow:4px 5px 0 #231a12;white-space:nowrap}
  #{$sid} .gesture-tag.kind-shock{background:#ffd23f;font-size:46px;padding:4px 20px 6px}
  #{$sid} .gesture-tag.kind-laugh{background:#ffe9a6}
  #{$sid} .ambient{position:absolute;inset:0;pointer-events:none;z-index:35;overflow:hidden}
  #{$sid} .ambient .mote{position:absolute;border-radius:50%;background:#fff3c4;box-shadow:0 0 6px rgba(255,240,190,.8);display:block}
  #{$sid} .ambient .m1{left:12%;top:26%;width:9px;height:9px}
  #{$sid} .ambient .m2{left:34%;top:18%;width:6px;height:6px}
  #{$sid} .ambient .m3{left:58%;top:32%;width:8px;height:8px}
  #{$sid} .ambient .m4{left:82%;top:22%;width:7px;height:7px}
  #{$sid} .ambient .leaf{position:absolute;width:26px;height:12px;border-radius:70% 10% 70% 10%;background:#8ec77a;border:3px solid rgba(61,36,22,.65);display:block}
  #{$sid} .ambient .l1{left:8%;top:16%}
  #{$sid} .ambient .l2{left:72%;top:12%}
  #{$sid} .fg-table{position:absolute;left:14%;right:14%;bottom:2.5%;height:14.5%;z-index:45;pointer-events:none;background:linear-gradient(180deg,#d89a58 0%,#b9773f 45%,#9a5f2f 100%);border:6px solid #3d2416;border-radius:22px;box-shadow:0 8px 0 rgba(45,26,12,.25), inset 0 10px 0 rgba(255,225,170,.28)}
  #{$sid} .fg-table .table-top{position:absolute;left:3%;right:3%;top:8%;height:20%;border-radius:12px;background:rgba(255,230,180,.35);display:block}
  #{$sid} .fg-table .jar{position:absolute;bottom:88%;width:5%;aspect-ratio:1/1.1;border-radius:10px 10px 12px 12px;background:#eef8f4;border:5px solid #3d2416;box-shadow:2px 3px 0 rgba(45,26,12,.25);display:block}
  #{$sid} .fg-table .jar.j1{left:8%}
  #{$sid} .fg-table .jar.j2{right:8%}
  #{$sid} .fg-table .jar::after{content:'';position:absolute;left:18%;right:18%;top:35%;bottom:12%;border-radius:4px;background:#ffd76a}
  #{$sid} .split-divider{position:absolute;background:#231a12;opacity:.86;z-index:46;pointer-events:none;box-shadow:0 0 0 2px rgba(255,255,255,.22)}
</style>
<div id="{$sid}" data-composition-id="{$sid}" data-width="{$W}" data-height="{$H}">
  <div id="{$sid}-cam" class="camera">
    <div id="{$sid}-drift" class="drift">
      <img id="{$sid}-bg" class="clip bg" data-start="0" data-duration="{$duration}" data-track-index="0" src="assets/{$image}" alt="">
{$layersHtml}
    </div>
  </div>
  <div class="vignette"></div>
{$elements}
</div>
<script>
  const tl = gsap.timeline({ paused: true });
{$timeline}
  window.__timelines = window.__timelines || {};
  window.__timelines["{$sid}"] = tl;
  tl.seek(0);
</script>
</template>
HTML;
    }
}
