<?php

namespace App\Services\Nonu;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Generator lokasi dinamis KRIUKARTA (CPU, deterministik):
 * - mode existing: memakai latar dasar gang/warung/halaman (atau latar dinamis yang sudah ada);
 * - mode create_new: membuat SVG blueprint berlapis (bg-far, bg-mid, props-detail, motion-paths, anchors)
 *   yang menyesuaikan karakter (character_fit) + fresh_design_twist, lalu merasterisasinya ke PNG 1920×1080.
 */
class KriukartaLocationDesigner
{
    public function __construct(private KriukartaStudio $studio) {}

    /**
     * @param  array<string,mixed>  $locationSystem
     * @return array{location_id:string,archetype:string,mode:string,svg_rel:string,background_rel:string,background_abs:string,generated:bool}
     */
    public function ensure(array $locationSystem, string $fallbackArchetype = 'gang'): array
    {
        $mode = ($locationSystem['mode'] ?? 'existing') === 'create_new' ? 'create_new' : 'existing';
        $archetype = $this->normalizeArchetype((string) ($locationSystem['archetype'] ?? $fallbackArchetype));
        $id = Str::slug(trim((string) ($locationSystem['location_id'] ?? '')), '_');
        if ($id === '') {
            $id = $archetype.'_scene_'.substr(md5((string) ($locationSystem['label'] ?? '')), 0, 6);
        }
        $baseArchetype = $this->baseArchetype($archetype);
        $dynamicRel = 'nonu/kriukarta/bg/dynamic/'.$id.'.png';
        $dynamicAbs = NonuStorage::abs($dynamicRel);
        $defaultDynamicSvgRel = 'nonu/kriukarta/svg/dynamic/'.$id.'.svg';

        if ($mode === 'existing') {
            if (is_file($dynamicAbs) && filesize($dynamicAbs) > 5000) {
                $svgRel = $this->safeSvgRel((string) ($locationSystem['svg_blueprint']['svg_file'] ?? ''), $defaultDynamicSvgRel);

                return [
                    'location_id' => $id, 'archetype' => $archetype, 'mode' => 'existing',
                    'svg_rel' => $svgRel, 'background_rel' => $dynamicRel, 'background_abs' => $dynamicAbs, 'generated' => false,
                ];
            }
            $this->studio->ensureBackgrounds();
            $svgRel = 'nonu/kriukarta/svg/base/'.$baseArchetype.'.svg';
            $this->copyBaseSvg($baseArchetype, $svgRel);
            $bgRel = rtrim((string) config('kriukarta.storage'), '/').'/bg/'.$baseArchetype.'.png';
            $bgAbs = NonuStorage::abs($bgRel);
            if (! is_file($bgAbs)) {
                $this->studio->ensureBackgrounds();
            }

            return [
                'location_id' => $id, 'archetype' => $archetype, 'mode' => 'existing',
                'svg_rel' => $svgRel, 'background_rel' => $bgRel, 'background_abs' => $bgAbs, 'generated' => false,
            ];
        }

        $svgRel = $this->safeSvgRel((string) ($locationSystem['svg_blueprint']['svg_file'] ?? ''), $defaultDynamicSvgRel);
        $svgAbs = NonuStorage::abs($svgRel);
        $force = ! empty($locationSystem['svg_blueprint']['force_regenerate']) || ! empty($locationSystem['svg_blueprint']['regenerate']);
        $generated = false;
        if ($force || ! is_file($svgAbs) || filesize($svgAbs) < 200) {
            $svg = $this->generateSvg($locationSystem, $id, $archetype);
            NonuStorage::ensureDir(dirname($svgAbs));
            file_put_contents($svgAbs, $svg);
            $generated = true;
        }
        $freshPng = is_file($dynamicAbs) && filesize($dynamicAbs) > 5000 && filemtime($dynamicAbs) >= filemtime($svgAbs);
        if ($generated || $force || ! $freshPng) {
            NonuStorage::ensureDir(dirname($dynamicAbs));
            $process = new Process([
                (string) config('animation.ffmpeg', '/usr/bin/ffmpeg'), '-v', 'error', '-y',
                '-i', $svgAbs, '-frames:v', '1', '-vf', 'scale=1920:1080', $dynamicAbs,
            ]);
            $process->setTimeout(120);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($dynamicAbs) || filesize($dynamicAbs) <= 5000) {
                throw new RuntimeException('Gagal merasterisasi lokasi dinamis '.$id.': '.mb_substr(trim($process->getErrorOutput()), 0, 200));
            }
        }

        return [
            'location_id' => $id, 'archetype' => $archetype, 'mode' => 'create_new',
            'svg_rel' => $svgRel, 'background_rel' => $dynamicRel, 'background_abs' => $dynamicAbs, 'generated' => $generated,
        ];
    }

    public function normalizeArchetype(string $value): string
    {
        $v = Str::slug(strtolower(trim($value)), '_');
        if ($v === '') {
            return 'gang';
        }

        return $v;
    }

    /** Archetype dasar yang punya latar SVG bawaan. */
    public function baseArchetype(string $archetype): string
    {
        $a = strtolower($archetype);
        if (preg_match('/halaman|yard|terrace|porch|home_yard|taman_luar/', $a)) {
            return 'halaman';
        }
        if (preg_match('/warung|kedai|stall|kantin|warung_table/', $a) && ! preg_match('/gang|street|alley/', $a)) {
            return 'warung';
        }
        if (preg_match('/dalam_warung|interior_warung/', $a)) {
            return 'warung';
        }
        if (preg_match('/dalam_rumah|interior_home|ruang|kamar|dapur|pos_ronda|ronda/', $a)) {
            return 'halaman';
        }

        return 'gang';
    }

    private function copyBaseSvg(string $archetype, string $rel): void
    {
        $source = resource_path('kriukarta/backgrounds/'.$archetype.'.svg');
        $dest = NonuStorage::abs($rel);
        if (! is_file($source)) {
            return;
        }
        if (! is_file($dest) || filesize($dest) !== filesize($source)) {
            NonuStorage::ensureDir(dirname($dest));
            copy($source, $dest);
        }
    }

    private function safeSvgRel(string $provided, string $fallback): string
    {
        $rel = ltrim(str_replace('\\', '/', trim($provided)), '/');
        if ($rel === '' || ! str_starts_with($rel, 'nonu/') || str_contains($rel, '..') || ! str_ends_with(strtolower($rel), '.svg')) {
            return $fallback;
        }

        return $rel;
    }

    /** @param array<string,mixed> $loc */
    private function generateSvg(array $loc, string $id, string $archetype): string
    {
        $moodText = strtolower(implode(' ', array_filter([
            (string) ($loc['fresh_design_twist']['lighting_mood'] ?? ''),
            (string) ($loc['fresh_design_twist']['new_visual_idea'] ?? ''),
            (string) ($loc['fresh_design_twist']['camera_angle'] ?? ''),
            (string) ($loc['label'] ?? ''),
            (string) ($loc['space_type'] ?? ''),
        ])));
        $time = $this->detectTime($moodText);
        $palette = $this->palette($time);
        $seed = crc32($id) ?: 7;
        $interior = (bool) preg_match('/dalam|interior|indoor|kamar|ruang|pos_ronda|ronda|dapur/', $archetype);
        $isHome = (bool) preg_match('/halaman|yard|terrace|porch/', $archetype);
        $isWarung = (bool) preg_match('/warung|kedai|stall|kantin/', $archetype);

        $bgFar = $interior ? $this->interiorFar($palette, $seed, $isWarung, $archetype) : $this->outdoorFar($palette, $seed, $isHome);
        $bgMid = $interior ? $this->interiorMid($palette, $seed, $isWarung, $archetype) : $this->outdoorMid($palette, $seed, $isHome, $isWarung, $seed % 2 === 0);
        $props = $this->characterFitProps($loc, $palette, $seed, $interior, $isWarung, $isHome);
        $twist = $this->freshTwist($palette, $moodText, $seed, $interior, $time);
        $paths = $this->motionPathLayer($loc);
        $anchors = $this->anchorLayer($loc);
        $label = $this->esc((string) ($loc['label'] ?? $id));
        $desc = $this->esc((string) ($loc['character_fit']['design_adaptation'] ?? ''));
        $ink = $palette['ink'];

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1920" height="1080" viewBox="0 0 1920 1080" data-location-id="{$this->esc($id)}" data-archetype="{$this->esc($archetype)}" data-time="{$time}">
  <title>{$label}</title>
  <desc>{$desc}</desc>
  <defs>
    <linearGradient id="skyGrad" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="{$palette['sky'][0]}"/><stop offset="0.62" stop-color="{$palette['sky'][1]}"/><stop offset="1" stop-color="{$palette['sky'][2]}"/>
    </linearGradient>
    <linearGradient id="groundGrad" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="{$palette['ground'][0]}"/><stop offset="1" stop-color="{$palette['ground'][1]}"/>
    </linearGradient>
    <linearGradient id="wallGrad" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="{$palette['wall'][0]}"/><stop offset="1" stop-color="{$palette['wall'][1]}"/>
    </linearGradient>
    <linearGradient id="floorGrad" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="{$palette['floor'][0]}"/><stop offset="1" stop-color="{$palette['floor'][1]}"/>
    </linearGradient>
    <linearGradient id="roofGrad" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="{$palette['roof'][0]}"/><stop offset="1" stop-color="{$palette['roof'][1]}"/>
    </linearGradient>
    <radialGradient id="glowGrad" cx="50%" cy="50%" r="50%">
      <stop offset="0" stop-color="{$palette['glow']}" stop-opacity="0.55"/><stop offset="1" stop-color="{$palette['glow']}" stop-opacity="0"/>
    </radialGradient>
  </defs>
  <g id="bg-far">
    {$bgFar}
  </g>
  <g id="bg-mid">
    {$bgMid}
  </g>
  <g id="props-detail" stroke="{$ink}" stroke-width="6" stroke-linejoin="round" data-character-fit="{$this->esc(implode(',', (array) ($loc['character_fit']['featured_characters'] ?? [])))}">
    {$props}
  </g>
  <g id="fresh-design-twist" pointer-events="none">
    {$twist}
  </g>
  {$paths}
  {$anchors}
</svg>
SVG;
    }

    private function detectTime(string $text): string
    {
        $t = strtolower($text);
        if (preg_match('/malam|night|gelap|senja_akhir|sunyi|bulan|lantern|lentera/', $t)) {
            return 'night';
        }
        if (preg_match('/sore|sunset|evening|senja|maghrib|golden_hour|keemasan/', $t)) {
            return 'sunset';
        }
        if (preg_match('/pagi|morning|fajar|sunrise|golden/', $t)) {
            return 'morning';
        }
        if (preg_match('/hujan|rain|mendung|overcast|cloudy/', $t)) {
            return 'overcast';
        }

        return 'day';
    }

    /** @return array<string,mixed> */
    private function palette(string $time): array
    {
        $ink = '#3d2416';
        $base = match ($time) {
            'night' => [
                'sky' => ['#14294a', '#254a70', '#3d6486'], 'sun' => '#f4e8b8', 'ground' => ['#373a56', '#25283f'],
                'wall' => ['#7a6262', '#5b4c5c'], 'floor' => ['#5b4b4f', '#3d3440'], 'roof' => ['#6f3a3a', '#43293b'],
                'house' => ['#857070', '#6f6474'], 'window' => '#ffd27a', 'plant' => '#3f6f5f', 'farHill' => '#1d3350', 'glow' => '#ffcf70',
                'shadow' => 'rgba(10,12,30,.35)', 'ambient' => '#0e1a33',
            ],
            'sunset' => [
                'sky' => ['#f39a6b', '#f7c48b', '#ffe6bd'], 'sun' => '#ffb85c', 'ground' => ['#d8a878', '#b9855b'],
                'wall' => ['#fde3bf', '#eac693'], 'floor' => ['#d49b6a', '#b47a52'], 'roof' => ['#c95f45', '#9e4034'],
                'house' => ['#f7d9b1', '#ecc59b'], 'window' => '#bfe6ea', 'plant' => '#6f9f5e', 'farHill' => '#d98967', 'glow' => '#ffb45c',
                'shadow' => 'rgba(90,40,20,.22)', 'ambient' => '#ffb27a',
            ],
            'morning' => [
                'sky' => ['#9bd6e2', '#dff0e6', '#fcebca'], 'sun' => '#ffd76a', 'ground' => ['#ecd5ad', '#d2ad7c'],
                'wall' => ['#fbefd2', '#eed6a6'], 'floor' => ['#e7c99f', '#cfa979'], 'roof' => ['#d4644a', '#ad4130'],
                'house' => ['#f6e4bf', '#f1d9b4'], 'window' => '#bfe6ea', 'plant' => '#6fb36a', 'farHill' => '#b8c2a2', 'glow' => '#ffe29a',
                'shadow' => 'rgba(70,45,20,.16)', 'ambient' => '#ffe8b5',
            ],
            'overcast' => [
                'sky' => ['#aab7bf', '#cfd8da', '#e8e3d3'], 'sun' => '#f0ead8', 'ground' => ['#d3c1a4', '#b29e85'],
                'wall' => ['#e9e0cf', '#d2c3ad'], 'floor' => ['#cfb89b', '#ae9477'], 'roof' => ['#aa6658', '#844c46'],
                'house' => ['#ded4c3', '#cfc0ae'], 'window' => '#c9dde0', 'plant' => '#6c9a70', 'farHill' => '#a9b2ae', 'glow' => '#f4eedc',
                'shadow' => 'rgba(40,40,45,.18)', 'ambient' => '#d9dfe0',
            ],
            default => [
                'sky' => ['#86c7e8', '#c9e8f2', '#f3f0d9'], 'sun' => '#ffe08a', 'ground' => ['#e8cda5', '#caa577'],
                'wall' => ['#fbf0d8', '#ecd5ac'], 'floor' => ['#e5c59c', '#c8a175'], 'roof' => ['#d3684c', '#ab4634'],
                'house' => ['#f8e7c6', '#f2dab6'], 'window' => '#bfe6ea', 'plant' => '#6eb06b', 'farHill' => '#b6c3a4', 'glow' => '#ffe6a3',
                'shadow' => 'rgba(70,45,20,.18)', 'ambient' => '#fff0c9',
            ],
        };
        $base['ink'] = $ink;
        $base['time'] = $time;

        return $base;
    }

    /** @param array<string,mixed> $p */
    private function outdoorFar(array $p, int $seed, bool $isHome): string
    {
        $sx = 1250 + ($seed % 420);
        $sy = 130 + ($seed % 70);
        $cx1 = 200 + ($seed % 260);
        $cx2 = 880 + ($seed % 220);
        $far = $p['farHill'];
        $ink = $p['ink'];

        return <<<SVG
<rect width="1920" height="1080" fill="url(#skyGrad)"/>
<circle cx="{$sx}" cy="{$sy}" r="170" fill="{$p['sun']}" opacity="0.32"/>
<circle cx="{$sx}" cy="{$sy}" r="82" fill="{$p['sun']}"/>
<g fill="#fffaf0" opacity="0.86">
  <g transform="translate({$cx1} 170)"><ellipse rx="98" ry="38"/><ellipse cx="84" cy="-22" rx="72" ry="42"/><ellipse cx="158" cy="4" rx="86" ry="32"/><ellipse cx="58" cy="20" rx="112" ry="26"/></g>
  <g transform="translate({$cx2} 236) scale(.62)"><ellipse rx="98" ry="38"/><ellipse cx="84" cy="-22" rx="72" ry="42"/><ellipse cx="158" cy="4" rx="86" ry="32"/></g>
</g>
<path d="M0 660 Q280 552 600 612 T1220 588 T1920 646 L1920 770 L0 770 Z" fill="{$far}" opacity="0.62"/>
<g stroke="{$ink}" stroke-width="5" stroke-linejoin="round">
  <path d="M760 640 L960 472 L1160 640 Z" fill="url(#roofGrad)"/>
  <rect x="810" y="630" width="300" height="260" fill="{$p['house'][0]}"/>
  <rect x="900" y="700" width="88" height="170" rx="6" fill="#2a8c86"/>
  <rect x="842" y="670" width="46" height="46" rx="5" fill="{$p['window']}"/>
  <rect x="1034" y="670" width="46" height="46" rx="5" fill="{$p['window']}"/>
  <circle cx="1188" cy="646" r="132" fill="{$p['plant']}"/>
  <circle cx="1300" cy="612" r="108" fill="{$p['plant']}" opacity="0.86"/>
</g>
<g stroke="{$ink}" stroke-width="5" fill="none" opacity="0.8">
  <path d="M950 80 Q1200 140 1430 150" stroke-width="4"/>
  <path d="M0 214 Q400 130 720 176" stroke-width="4"/>
</g>
<g stroke="{$ink}" stroke-width="14" stroke-linecap="round">
  <line x1="1450" y1="94" x2="1484" y2="860" stroke="#7a4a26"/>
  <line x1="1364" y1="168" x2="1536" y2="188" stroke="#7a4a26" stroke-width="10"/>
</g>
SVG;
    }

    /** @param array<string,mixed> $p */
    private function outdoorMid(array $p, int $seed, bool $isHome, bool $isWarung, bool $swapSides): string
    {
        $ink = $p['ink'];
        $leftHouse = $swapSides ? $p['house'][1] : $p['house'][0];
        $rightHouse = $swapSides ? $p['house'][0] : $p['house'][1];
        $roof = 'url(#roofGrad)';
        $window = $p['window'];
        $base = '';
        if ($isHome) {
            $treeX = 250 + ($seed % 150);
            $base = <<<SVG
<rect x="0" y="700" width="1920" height="380" fill="url(#groundGrad)"/>
<path d="M0 760 Q360 700 700 740 T1320 720 T1920 760 L1920 1080 L0 1080 Z" fill="{$p['plant']}" opacity="0.32"/>
<g stroke="{$ink}" stroke-width="8" stroke-linejoin="round">
  <rect x="1120" y="392" width="640" height="400" fill="{$rightHouse}"/>
  <path d="M1080 410 L1310 280 L1810 320 L1790 432 Z" fill="{$roof}"/>
  <rect x="1250" y="520" width="130" height="180" rx="8" fill="#f08a3c"/>
  <rect x="1520" y="520" width="150" height="110" rx="8" fill="{$window}"/>
  <rect x="1120" y="792" width="720" height="46" fill="#d9b482"/>
  <rect x="1190" y="838" width="30" height="150" fill="#c98a4e"/>
  <rect x="1700" y="838" width="30" height="150" fill="#c98a4e"/>
  <rect x="120" y="760" width="520" height="280" fill="#f4e0bc" opacity="0.9"/>
  <rect x="120" y="742" width="540" height="26" fill="#c8573c"/>
  <line x1="{$treeX}" y1="880" x2="{$treeX}" y2="420" stroke="#7a4a26" stroke-width="28" stroke-linecap="round"/>
  <circle cx="{$treeX}" cy="330" r="150" fill="{$p['plant']}"/>
  <circle cx="{$treeX}" cy="330" r="120" fill="{$p['plant']}" opacity="0.85"/>
  <circle cx="{$treeX}" cy="330" r="80" fill="{$p['plant']}" opacity="0.85"/>
  <rect x="820" y="850" width="26" height="170" fill="#c98a4e"/>
  <rect x="1010" y="850" width="26" height="170" fill="#c98a4e"/>
  <rect x="800" y="890" width="260" height="20" fill="#c98a4e"/>
</g>
<path d="M780 1080 Q960 780 1180 760 L1340 760 Q1140 820 1080 1080 Z" fill="#f0dcb8" opacity="0.72"/>
SVG;
        } else {
            $awning = $isWarung ? '<path d="M-30 690 L470 680 L440 770 L-30 780 Z" fill="#2a8c86"/><rect x="-30" y="770" width="470" height="120" fill="#d9b07c"/>' : '<path d="M-20 700 L420 690 L398 762 L-20 772 Z" fill="#2a8c86"/><rect x="-20" y="762" width="420" height="100" fill="#d9b07c"/>';
            $stall = $isWarung ? '<g stroke="'.$ink.'" stroke-width="6"><rect x="700" y="640" width="520" height="250" fill="#f7e3ba"/><path d="M670 650 L960 540 L1250 650 Z" fill="'.$roof.'"/><rect x="760" y="720" width="400" height="86" rx="8" fill="#d89a58"/><rect x="790" y="760" width="340" height="30" fill="#f3d7a4"/><rect x="760" y="650" width="400" height="34" fill="#e3523e"/><circle cx="820" cy="700" r="24" fill="#ffd76a"/><circle cx="960" cy="700" r="24" fill="#ffd76a"/><circle cx="1100" cy="700" r="24" fill="#ffd76a"/></g>' : '';
            $base = <<<SVG
<path d="M0 1080 L0 760 L760 760 L960 620 L1160 760 L1920 760 L1920 1080 Z" fill="url(#groundGrad)"/>
<path d="M960 620 L640 1080 L1280 1080 Z" fill="#f0dcb8" opacity="0.82"/>
<g stroke="#bf9c6e" stroke-width="4" opacity="0.62" fill="none">
  <path d="M960 640 L760 1080"/><path d="M960 640 L1160 1080"/>
  <path d="M880 760 L1080 1050"/><path d="M1040 760 L840 1050"/>
  <path d="M760 820 L1160 820"/><path d="M690 920 L1230 920"/><path d="M600 1020 L1320 1020"/>
</g>
<g stroke="{$ink}" stroke-width="8" stroke-linejoin="round">
  <rect x="-30" y="330" width="420" height="520" fill="{$leftHouse}"/>
  <path d="M-40 350 L120 230 L470 280 L420 380 L-40 380 Z" fill="{$roof}"/>
  <rect x="60" y="480" width="150" height="220" rx="10" fill="#f08a3c"/>
  <rect x="82" y="506" width="106" height="80" rx="8" fill="{$window}"/>
  <circle cx="190" cy="640" r="10" fill="#f6c445"/>
  {$awning}
  <rect x="380" y="430" width="330" height="360" fill="{$rightHouse}"/>
  <path d="M350 440 L470 320 L750 350 L730 450 Z" fill="{$roof}"/>
  <rect x="450" y="530" width="100" height="170" rx="8" fill="#8c62c9"/>
  <rect x="590" y="540" width="90" height="80" rx="8" fill="{$window}"/>
  <rect x="1530" y="330" width="420" height="520" fill="{$rightHouse}"/>
  <path d="M1480 330 L1660 220 L1950 250 L1950 380 L1530 380 Z" fill="{$roof}"/>
  <rect x="1640" y="470" width="140" height="200" rx="10" fill="#2a8c86"/>
  <rect x="1664" y="496" width="92" height="72" rx="8" fill="{$window}"/>
  <circle cx="1660" cy="620" r="10" fill="#f6c445"/>
  <path d="M1560 700 L1950 690 L1950 770 L1580 762 Z" fill="#f6c445"/>
  <rect x="1110" y="420" width="350" height="370" fill="{$leftHouse}"/>
  <path d="M1090 430 L1200 320 L1510 350 L1470 440 Z" fill="{$roof}"/>
  <rect x="1180" y="520" width="96" height="170" rx="8" fill="#e3523e"/>
  <rect x="1320" y="530" width="90" height="82" rx="8" fill="{$window}"/>
</g>
{$stall}
<g stroke="{$ink}" stroke-width="7" stroke-linejoin="round">
  <path d="M250 120 Q960 300 1670 110" fill="none" stroke-width="6"/>
  <path d="M430 178 L505 200 L480 330 L415 310 Z" fill="#e3523e"/>
  <path d="M620 222 L700 240 L682 372 L612 356 Z" fill="#f6c445"/>
  <path d="M840 252 L916 260 L906 392 L838 386 Z" fill="#2a8c86"/>
  <path d="M1080 250 L1150 242 L1166 374 L1096 384 Z" fill="#8c62c9"/>
</g>
SVG;
        }

        return $base;
    }

    /** @param array<string,mixed> $p */
    private function interiorFar(array $p, int $seed, bool $isWarung, string $archetype): string
    {
        $ink = $p['ink'];
        $winX = 1180 + ($seed % 180);
        $isPos = str_contains($archetype, 'pos') || str_contains($archetype, 'ronda');
        $windowBg = $p['sky'][0];
        $wall = 'url(#wallGrad)';
        $winR = $winX + 430;
        $winMid = $winX + 215;
        $winSun = $winX + 330;
        $winLeaf = 'M'.($winX + 40).' 580 Q'.($winX + 160).' 500 '.($winX + 300).' 580 Z';
        $board = $isPos
            ? '<rect x="250" y="300" width="360" height="230" rx="10" fill="#2f5d50"/><rect x="270" y="320" width="140" height="86" rx="6" fill="#f7e9c7"/><rect x="430" y="320" width="150" height="60" rx="6" fill="#f3d36b"/><rect x="430" y="396" width="110" height="40" rx="6" fill="#f2b6a0"/>'
            : '<rect x="260" y="300" width="300" height="200" rx="10" fill="'.$p['wall'][1].'"/><rect x="286" y="326" width="110" height="132" rx="6" fill="'.$p['window'].'"/><rect x="420" y="342" width="108" height="90" rx="6" fill="'.$p['glow'].'"/>';

        return <<<SVG
<rect width="1920" height="1080" fill="{$wall}"/>
<rect x="0" y="712" width="1920" height="26" fill="{$p['roof'][1]}"/>
<rect x="0" y="738" width="1920" height="342" fill="url(#floorGrad)"/>
<g stroke="{$ink}" stroke-width="8" stroke-linejoin="round">
  <rect x="{$winX}" y="150" width="430" height="430" rx="14" fill="{$windowBg}"/>
  <rect x="{$winX}" y="150" width="430" height="430" rx="14" fill="none" stroke-width="16"/>
  <line x1="{$winX}" y1="365" x2="{$winR}" y2="365" stroke-width="12"/>
  <line x1="{$winMid}" y1="150" x2="{$winMid}" y2="580" stroke-width="12"/>
  <circle cx="{$winSun}" cy="250" r="60" fill="{$p['sun']}" opacity="0.8"/>
  <path d="{$winLeaf}" fill="{$p['plant']}" opacity="0.85"/>
  <rect x="160" y="600" width="220" height="140" rx="8" fill="{$p['roof'][0]}" opacity="0.9"/>
  {$board}
  <rect x="1670" y="360" width="170" height="380" rx="10" fill="{$p['floor'][1]}"/>
  <circle cx="1706" cy="556" r="10" fill="{$p['glow']}"/>
</g>
<g stroke="{$ink}" stroke-width="3" opacity="0.35" fill="none">
  <path d="M0 820 L1920 820"/><path d="M0 900 L1920 900"/><path d="M0 990 L1920 990"/>
  <path d="M480 738 L240 1080"/><path d="M960 738 L960 1080"/><path d="M1440 738 L1680 1080"/>
</g>
<rect x="0" y="0" width="1920" height="1080" fill="{$p['ambient']}" opacity="0.08"/>
SVG;
    }

    /** @param array<string,mixed> $p */
    private function interiorMid(array $p, int $seed, bool $isWarung, string $archetype): string
    {
        $ink = $p['ink'];
        $isPos = str_contains($archetype, 'pos') || str_contains($archetype, 'ronda');
        if ($isPos) {
            return <<<SVG
<g stroke="{$ink}" stroke-width="8" stroke-linejoin="round">
  <rect x="520" y="690" width="760" height="90" rx="12" fill="#b9773f"/>
  <rect x="560" y="780" width="46" height="180" fill="#8a5a2f"/>
  <rect x="1190" y="780" width="46" height="180" fill="#8a5a2f"/>
  <rect x="620" y="640" width="150" height="60" rx="8" fill="#3a3a4a"/>
  <rect x="820" y="600" width="100" height="100" rx="8" fill="#f6c445"/>
  <circle cx="870" cy="650" r="26" fill="#fff3c4" stroke-width="5"/>
  <rect x="1040" y="620" width="170" height="80" rx="10" fill="#2a8c86"/>
  <rect x="1500" y="620" width="180" height="250" rx="12" fill="#e3523e" opacity="0.85"/>
  <rect x="1540" y="660" width="100" height="90" rx="8" fill="#f7e3ba"/>
</g>
<ellipse cx="960" cy="940" rx="420" ry="58" fill="#7a4a36" opacity="0.22"/>
SVG;
        }
        if ($isWarung) {
            return <<<SVG
<g stroke="{$ink}" stroke-width="8" stroke-linejoin="round">
  <rect x="120" y="640" width="700" height="96" rx="12" fill="#d89a58"/>
  <rect x="120" y="736" width="700" height="180" fill="#b9773f"/>
  <rect x="160" y="712" width="620" height="22" fill="#f3d7a4"/>
  <rect x="220" y="580" width="90" height="60" rx="8" fill="#eef8f4"/>
  <rect x="360" y="560" width="100" height="80" rx="8" fill="#eef8f4"/>
  <rect x="540" y="586" width="84" height="54" rx="8" fill="#eef8f4"/>
  <rect x="230" y="596" width="70" height="34" fill="#ffd76a"/>
  <rect x="372" y="578" width="76" height="44" fill="#ffd76a"/>
  <rect x="552" y="598" width="60" height="30" fill="#ffd76a"/>
  <rect x="1120" y="700" width="430" height="74" rx="10" fill="#e0a55f"/>
  <rect x="1150" y="774" width="38" height="150" fill="#9a5f2f"/>
  <rect x="1482" y="774" width="38" height="150" fill="#9a5f2f"/>
  <rect x="1280" y="630" width="200" height="70" rx="10" fill="#f6c445"/>
  <path d="M1080 640 L1335 560 L1600 640 Z" fill="#e3523e" opacity="0.9"/>
  <rect x="1560" y="360" width="220" height="380" rx="10" fill="#f3ddb4"/>
  <rect x="1590" y="400" width="160" height="120" rx="8" fill="{$p['window']}"/>
  <rect x="1590" y="560" width="160" height="140" rx="8" fill="#c98a4e"/>
</g>
<ellipse cx="960" cy="952" rx="460" ry="54" fill="#7a4a36" opacity="0.2"/>
SVG;
        }

        return <<<SVG
<g stroke="{$ink}" stroke-width="8" stroke-linejoin="round">
  <rect x="220" y="690" width="640" height="140" rx="26" fill="#8c62c9"/>
  <rect x="250" y="640" width="580" height="90" rx="26" fill="#a979cd"/>
  <rect x="270" y="690" width="120" height="130" rx="18" fill="#8c62c9"/>
  <rect x="730" y="690" width="120" height="130" rx="18" fill="#8c62c9"/>
  <rect x="460" y="706" width="120" height="76" rx="12" fill="#f7e3ba"/>
  <rect x="520" y="846" width="620" height="66" rx="12" fill="#d89a58"/>
  <rect x="560" y="912" width="34" height="90" fill="#8a5a2f"/>
  <rect x="1066" y="912" width="34" height="90" fill="#8a5a2f"/>
  <rect x="590" y="810" width="60" height="36" rx="6" fill="#eef8f4"/>
  <rect x="980" y="800" width="120" height="46" rx="8" fill="#f6c445"/>
  <rect x="1360" y="620" width="330" height="300" rx="12" fill="#b9773f"/>
  <rect x="1390" y="650" width="270" height="170" rx="8" fill="#2a3145"/>
  <rect x="1390" y="840" width="270" height="50" fill="#9a5f2f"/>
  <rect x="1560" y="400" width="230" height="190" rx="10" fill="{$p['wall'][0]}" stroke-width="6"/>
  <rect x="1584" y="424" width="182" height="142" rx="6" fill="{$p['window']}"/>
</g>
<ellipse cx="960" cy="980" rx="500" ry="46" fill="#7a4a36" opacity="0.2"/>
SVG;
    }

    /**
     * @param  array<string,mixed>  $loc
     * @param  array<string,mixed>  $p
     */
    private function characterFitProps(array $loc, array $p, int $seed, bool $interior, bool $isWarung, bool $isHome): string
    {
        $ink = $p['ink'];
        $chars = array_values(array_map('strval', (array) ($loc['character_fit']['featured_characters'] ?? [])));
        $zones = (array) ($loc['svg_blueprint']['denah']['zones'] ?? []);
        $zoneText = strtolower(implode(' ', array_map(fn ($z) => is_array($z) ? (string) ($z['type'] ?? '') : '', $zones)));
        $all = strtolower(implode(' ', $chars).' '.$zoneText);
        $parts = [];
        $has = fn (string $needle) => str_contains($all, $needle);

        // Base pots & detail
        $potColor = $seed % 2 === 0 ? '#d4644a' : '#2a8c86';
        for ($i = 0; $i < 2; $i++) {
            $px = 640 + $i * 620 + ($seed % 60);
            $parts[] = '<g><path d="M'.$px.' 1000 L'.($px + 74).' 1000 L'.($px + 58).' 1080 L'.($px + 14).' 1080 Z" fill="'.$potColor.'"/>'
                .'<path d="M'.($px + 36).' 1002 Q'.($px - 24).' 930 '.($px - 52).' 872 Q'.($px + 16).' 900 '.($px + 44).' 980 Z" fill="'.$p['plant'].'"/>'
                .'<path d="M'.($px + 36).' 1002 Q'.($px + 90).' 922 '.($px + 130).' 876 Q'.($px + 98).' 952 '.($px + 48).' 998 Z" fill="'.$p['plant'].'"/>'
                .'<path d="M'.($px + 36).' 1002 Q'.($px + 10).' 904 '.($px + 32).' 832 Q'.($px + 60).' 910 '.($px + 46).' 998 Z" fill="'.$p['plant'].'"/></g>';
        }

        // Bangku santai / sofa untuk Cak Murdi atau area duduk
        if ($has('cak_murdi') || $has('sitting_spot') || $has('sit_relaxed') || $has('sitting')) {
            $bx = $interior ? 150 : 240 + ($seed % 80);
            $by = $interior ? 640 : 790;
            $parts[] = '<g><rect x="'.$bx.'" y="'.$by.'" width="330" height="46" rx="10" fill="#b9773f"/>'
                .'<rect x="'.($bx + 8).'" y="'.($by - 70).'" width="52" height="120" rx="10" fill="#d89a58"/>'
                .'<rect x="'.($bx + 270).'" y="'.($by - 70).'" width="52" height="120" rx="10" fill="#d89a58"/>'
                .'<rect x="'.($bx + 54).'" y="'.($by - 38).'" width="220" height="50" rx="8" fill="#e0a55f"/>'
                .'<rect x="'.($bx + 22).'" y="'.($by + 44).'" width="20" height="86" fill="#7a4a26"/>'
                .'<rect x="'.($bx + 288).'" y="'.($by + 44).'" width="20" height="86" fill="#7a4a26"/>'
                .'</g>';
            if ($has('cak_murdi')) {
                $parts[] = '<g transform="translate('.($bx + 370).' '.($by + 44).')"><rect width="110" height="58" rx="8" fill="#2856AE"/><rect x="12" y="10" width="86" height="10" rx="4" fill="#f6c445"/><circle cx="84" cy="38" r="8" fill="#f6c445"/><path d="M22 36 L52 36" stroke="#f7e3ba" stroke-width="7" stroke-linecap="round"/></g>';
            }
        }

        // Meja & toples untuk Bu Taktik / warung
        if ($isWarung || $has('bu_taktik') || $has('table') || $has('meja')) {
            $tx = $interior ? ($isWarung ? 1060 : 560) : 720;
            $ty = $interior ? 690 : 876;
            $parts[] = '<g><rect x="'.$tx.'" y="'.$ty.'" width="360" height="38" rx="10" fill="#d89a58"/>'
                .'<rect x="'.($tx + 28).'" y="'.($ty + 38).'" width="26" height="104" fill="#9a5f2f"/>'
                .'<rect x="'.($tx + 306).'" y="'.($ty + 38).'" width="26" height="104" fill="#9a5f2f"/>'
                .'<rect x="'.($tx + 54).'" y="'.($ty - 52).'" width="58" height="52" rx="8" fill="#eef8f4"/>'
                .'<rect x="'.($tx + 68).'" y="'.($ty - 34).'" width="30" height="26" fill="#ffd76a"/>'
                .'<rect x="'.($tx + 250).'" y="'.($ty - 46).'" width="48" height="46" rx="8" fill="#eef8f4"/>'
                .'<rect x="'.($tx + 260).'" y="'.($ty - 30).'" width="28" height="22" fill="#ffd76a"/></g>';
        }

        // Sudut Kasbon: alas duduk rendah + mangkuk
        if ($has('kasbon') || $has('mascot') || $has('sitting_alert')) {
            $kx = $interior ? 1560 : 1510 + ($seed % 90);
            $ky = $interior ? 900 : 900;
            $parts[] = '<g><ellipse cx="'.$kx.'" cy="'.$ky.'" rx="112" ry="34" fill="#e3523e" opacity="0.85"/>'
                .'<ellipse cx="'.$kx.'" cy="'.$ky.'" rx="74" ry="20" fill="#f7e3ba" opacity="0.7"/>'
                .'<path d="M'.($kx - 130).' '.($ky - 6).' L'.($kx - 80).' '.($ky - 6).' L'.($kx - 90).' '.($ky + 32).' L'.($kx - 120).' '.($ky + 32).' Z" fill="#2a8c86"/>'
                .'<ellipse cx="'.($kx - 105).'" cy="'.($ky - 6).'" rx="25" ry="7" fill="#bfe6ea"/></g>';
        }

        // Nala: rak buku; Pipit: buku catatan; Jebri: petir kecil di tiang; lainnya properti ringan.
        if ($has('nala_nalar') || $has('nala')) {
            $parts[] = '<g><rect x="170" y="860" width="150" height="30" rx="6" fill="#f6c445"/><rect x="176" y="830" width="130" height="26" rx="5" fill="#e3523e"/><rect x="184" y="800" width="118" height="26" rx="5" fill="#2a8c86"/></g>';
        }
        if ($has('pipit')) {
            $parts[] = '<g transform="translate(900 980) rotate(-6)"><rect width="110" height="74" rx="6" fill="#f7e3ba"/><line x1="18" y1="22" x2="90" y2="22" stroke="#a979cd" stroke-width="5"/><line x1="18" y1="40" x2="78" y2="40" stroke="#a979cd" stroke-width="5"/><line x1="18" y1="58" x2="62" y2="58" stroke="#a979cd" stroke-width="5"/></g>';
        }
        if ($has('jebri')) {
            $parts[] = '<g transform="translate(148 560)"><rect width="54" height="74" rx="8" fill="#f6c445"/><path d="M30 12 L14 40 L26 40 L20 64 L42 32 L29 32 Z" fill="#e3523e" stroke="none"/></g>';
        }
        if ($has('pak_rapatno') || $has('rapatno')) {
            $parts[] = '<g><rect x="1580" y="470" width="180" height="120" rx="8" fill="#f3ddb4"/><rect x="1596" y="486" width="70" height="52" rx="4" fill="#2a8c86"/><rect x="1678" y="486" width="66" height="40" rx="4" fill="#f6c445"/><rect x="1678" y="536" width="50" height="30" rx="4" fill="#e3523e"/></g>';
        }

        return implode("\n    ", array_slice($parts, 0, 12));
    }

    /** @param array<string,mixed> $p */
    private function freshTwist(array $p, string $mood, int $seed, bool $interior, string $time): string
    {
        $layers = [];
        if ($time === 'night' || str_contains($mood, 'lantern') || str_contains($mood, 'lentera')) {
            $lx = 480 + ($seed % 800);
            $layers[] = '<circle cx="'.$lx.'" cy="320" r="260" fill="url(#glowGrad)"/>';
            $layers[] = '<rect x="0" y="0" width="1920" height="1080" fill="#0e1a33" opacity="0.16"/>';
        }
        if ($interior && preg_match('/tirai|curtain|warung/', $mood)) {
            $layers[] = '<g fill="#e3523e" opacity="0.86"><path d="M1180 140 L1320 140 Q1290 360 1320 600 L1180 600 Z"/><path d="M1460 140 L1600 140 L1600 600 L1460 600 Q1490 360 1460 140 Z"/></g>'
                .'<g fill="#f6c445" opacity="0.55"><circle cx="1240" cy="220" r="26"/><circle cx="1540" cy="260" r="22"/></g>';
        }
        if (preg_match('/bayangan|dappled|leaf|daun|sunbeam|sinar/', $mood) || $time === 'morning' || $time === 'day') {
            $layers[] = '<g opacity="0.42"><polygon points="0,0 420,0 980,1080 300,1080" fill="#fff2c4"/><polygon points="1120,0 1420,0 1920,760 1920,1080 1640,1080" fill="#fff2c4" opacity="0.6"/></g>';
            $layers[] = '<g fill="'.$p['plant'].'" opacity="0.26">';
            for ($i = 0; $i < 6; $i++) {
                $ex = 120 + (($seed + $i * 277) % 1650);
                $ey = 760 + (($seed + $i * 131) % 250);
                $layers[] = '<ellipse cx="'.$ex.'" cy="'.$ey.'" rx="'.(58 + ($i * 17) % 70).'" ry="18" transform="rotate('.(-18 + ($i * 23) % 36).' '.$ex.' '.$ey.')"/>';
            }
            $layers[] = '</g>';
        }
        if (preg_match('/hujan|rain/', $mood)) {
            $layers[] = '<g stroke="#dbeafe" stroke-width="3" opacity="0.4">';
            for ($i = 0; $i < 8; $i++) {
                $x = 140 + $i * 220 + ($seed % 60);
                $layers[] = '<line x1="'.$x.'" y1="0" x2="'.($x - 60).'" y2="1080"/>';
            }
            $layers[] = '</g>';
        }
        // Aksen daun/burung kecil / butiran debu untuk variasi desain.
        $layers[] = '<g fill="'.$p['plant'].'" opacity="0.7"><path d="M140 190 Q172 164 206 190 Q172 214 140 190 Z"/><path d="M300 250 Q326 230 356 250 Q326 272 300 250 Z"/></g>';
        if ($extras = $this->twistAccent($mood, $seed, $interior)) {
            $layers[] = $extras;
        }

        return implode("\n    ", $layers);
    }

    private function twistAccent(string $mood, int $seed, bool $interior): string
    {
        if (str_contains($mood, 'burung') || str_contains($mood, 'bird') || str_contains($mood, 'pagi')) {
            return '<g stroke="#3d2416" stroke-width="4" fill="none" opacity="0.65"><path d="M430 150 q16 -18 32 0 q16 -18 32 0"/><path d="M1180 116 q14 -15 28 0 q14 -15 28 0"/></g>';
        }
        if ($interior) {
            return '<g opacity="0.5"><rect x="60" y="180" width="90" height="120" rx="8" fill="'.$this->palette('day')['glow'].'"/><rect x="76" y="196" width="58" height="88" fill="#fff3c4"/></g>';
        }
        if ($seed % 3 === 0) {
            return '<g stroke="#3d2416" stroke-width="4" stroke-linecap="round" fill="none" opacity="0.5"><path d="M760 100 q20 -22 40 0"/><path d="M820 130 q16 -18 32 0"/></g>';
        }

        return '';
    }

    /** @param array<string,mixed> $loc */
    private function motionPathLayer(array $loc): string
    {
        $paths = (array) ($loc['svg_blueprint']['denah']['paths'] ?? []);
        $els = [];
        foreach ($paths as $path) {
            if (! is_array($path)) {
                continue;
            }
            $pts = [];
            foreach ((array) ($path['points'] ?? []) as $pt) {
                if (! is_array($pt) || ! is_numeric($pt['x'] ?? null) || ! is_numeric($pt['y'] ?? null)) {
                    continue;
                }
                $pts[] = [(float) $pt['x'] / 100 * 1920, (float) $pt['y'] / 100 * 1080];
            }
            if (count($pts) < 2) {
                continue;
            }
            $d = 'M'.round($pts[0][0], 1).' '.round($pts[0][1], 1);
            for ($i = 1; $i < count($pts); $i++) {
                $d .= ' L'.round($pts[$i][0], 1).' '.round($pts[$i][1], 1);
            }
            $els[] = '<path d="'.$d.'" fill="none" stroke="#ffd23f" stroke-width="8" stroke-dasharray="18 16" stroke-linecap="round"/>';
        }
        if ($els === []) {
            return '<g id="motion-paths" visibility="hidden" opacity="0"></g>';
        }

        return '<g id="motion-paths" visibility="hidden" opacity="0">'."\n".implode("\n", $els)."\n</g>";
    }

    /** @param array<string,mixed> $loc */
    private function anchorLayer(array $loc): string
    {
        $zones = (array) ($loc['svg_blueprint']['denah']['zones'] ?? []);
        $els = [];
        foreach ($zones as $name => $zone) {
            if (! is_array($zone) || ! is_numeric($zone['x'] ?? null) || ! is_numeric($zone['y'] ?? null)) {
                continue;
            }
            $cx = (float) $zone['x'] / 100 * 1920;
            $cy = (float) $zone['y'] / 100 * 1080;
            $label = $this->esc((string) $name);
            $els[] = '<g><circle cx="'.$cx.'" cy="'.$cy.'" r="18" fill="#ffd23f" stroke="#3d2416" stroke-width="6"/><text x="'.($cx + 26).'" y="'.($cy + 8).'" font-family="sans-serif" font-size="28" fill="#3d2416">'.$label.'</text></g>';
        }
        if ($els === []) {
            return '<g id="anchors" visibility="hidden" opacity="0"></g>';
        }

        return '<g id="anchors" visibility="hidden" opacity="0">'."\n".implode("\n", $els)."\n</g>";
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
