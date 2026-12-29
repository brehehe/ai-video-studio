<?php

namespace App\Services\Nonu;

use App\Jobs\RunKriukartaConceptJob;
use App\Models\KriukartaEpisode;
use App\Models\User;
use App\Models\VideoProject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mesin format JSON episode KRIUKARTA:
 * - Master Bible disimpan sekali per episode (identitas & suara 15 tokoh terkunci,
 *   kamus ekspresi, lokasi dasar, aturan teks, izin generasi dinamis).
 * - Tiap scene membawa aksi lengkap: continuity, beat_and_rhythm, location_system
 *   (mode existing/create_new + svg_blueprint + character_fit + fresh_design_twist),
 *   layout (split_screen + camera), characters (pose, ekspresi + transisi + facial cues,
 *   anchors, keyframes, motion_path, secondary_motion, dialog), audio (backsound,
 *   ambience, SFX, voiceover), prompts, status draft|locked.
 * - Normalisasi mengisi field standar (35–45 dtk, 5–6 scene @5–8 dtk), lalu
 *   menurunkan rencana render Remotion → HyperFrames.
 */
class KriukartaEpisodeEngine
{
    public function __construct(
        private KriukartaStudio $studio,
        private KriukartaConcept $concept,
        private KriukartaChoreography $choreography,
        private ConceptDirector $director,
        private KriukartaBible $bible,
        private KriukartaAudioDesigner $audioDesigner,
    ) {}

    /** @return array<string,mixed> */
    public function bible(): array
    {
        return $this->bible->master();
    }

    /** @return array<string,array<string,mixed>> */
    private function characterIndex(): array
    {
        $index = [];
        $extra = [
            'bu_taktik' => ['bu_tatik', 'tatik', 'ibu_taktik'],
            'pak_rapatno' => ['pak_rt', 'ketua_rt', 'rapatno'],
            'mbah_sepoi' => ['mbah', 'sepoi'],
            'pak_rawito' => ['pak_wito', 'wito', 'rawito'],
            'dik_sidik' => ['sidik'],
            'pipit_poin' => ['pipit'],
            'mas_antarjo' => ['mas_jo', 'antarjo'],
            'bang_gongso' => ['gongso'],
        ];
        foreach ($this->studio->catalog() as $row) {
            $slug = Str::slug($row['name'], '_');
            $keys = [
                $slug, Str::slug($row['name']), Str::slug($row['name'], '-'),
                strtolower((string) $row['code']), Str::slug((string) $row['code'], '_'),
                Str::slug((string) ($row['nickname'] ?? ''), '_'),
            ];
            foreach ($extra[$slug] ?? [] as $alias) {
                $keys[] = $alias;
            }
            foreach (array_unique(array_filter($keys)) as $key) {
                $index[$key] = $row;
            }
        }

        return $index;
    }

    /**
     * Validasi & normalkan JSON episode. Menerima scenes[], scene tunggal,
     * format episode/episode_meta, atau scene JSON mentah.
     *
     * @param  array<string,mixed>  $raw
     * @return array{episode:array<string,mixed>,warnings:array<int,string>}
     */
    public function normalize(array $raw): array
    {
        $index = $this->characterIndex();
        $warnings = [];
        $epIn = is_array($raw['episode'] ?? null) ? $raw['episode'] : (is_array($raw['episode_meta'] ?? null) ? $raw['episode_meta'] : []);

        $rawScenes = [];
        if (isset($raw['scenes']) && is_array($raw['scenes']) && $raw['scenes'] !== []) {
            $rawScenes = array_values($raw['scenes']);
        } elseif (isset($raw['scene']) && is_array($raw['scene'])) {
            $rawScenes = [$raw['scene']];
            $warnings[] = 'Input memakai "scene" tunggal; dinormalkan menjadi "scenes": [...].';
        } elseif (isset($epIn['scenes']) && is_array($epIn['scenes']) && $epIn['scenes'] !== []) {
            $rawScenes = array_values($epIn['scenes']);
        } elseif (isset($epIn['scene']) && is_array($epIn['scene'])) {
            $rawScenes = [$epIn['scene']];
            $warnings[] = 'Input memakai "scene" tunggal; dinormalkan menjadi "scenes": [...].';
        } elseif (isset($raw['scenes']) && is_array($raw['scenes'])) {
            $rawScenes = array_values($raw['scenes']);
        } elseif (isset($raw['characters']) && is_array($raw['characters'])) {
            $rawScenes = [$raw];
            $warnings[] = 'Input berupa satu scene; dinormalkan menjadi episode dengan "scenes": [...].';
        }
        $hasEpisodeShape = array_key_exists('episode', $raw) || array_key_exists('episode_meta', $raw) || array_key_exists('scenes', $raw) || array_key_exists('scene', $raw) || array_key_exists('characters', $raw);
        if ($rawScenes === []) {
            if (! $hasEpisodeShape) {
                throw ValidationException::withMessages(['scenes' => 'JSON episode harus memiliki minimal 1 scene (scenes: [...] atau scene: {...}).']);
            }
            $warnings[] = 'Episode belum memiliki scene. Tambahkan minimal 1 scene; scene 1 (pembuka) wajib menampilkan karakter.';
        }
        if (count($rawScenes) > 20) {
            throw ValidationException::withMessages(['scenes' => 'Maksimal 20 scene per episode.']);
        }
        $ratio = (string) ($epIn['aspect_ratio'] ?? $raw['aspect_ratio'] ?? '9:16');
        if (! in_array($ratio, ['9:16', '16:9', '1:1'], true)) {
            $ratio = '9:16';
            $warnings[] = 'aspect_ratio tidak dikenal; memakai 9:16.';
        }

        // ---------- Master Bible ----------
        $master = $this->bible->master();
        $bibleIn = is_array($raw['master_bible'] ?? null) ? $raw['master_bible'] : (is_array($raw['bible'] ?? null) ? $raw['bible'] : []);
        if ($bibleIn !== []) {
            foreach (['tagline', 'style', 'visual_stage', 'genre', 'notes'] as $key) {
                if (isset($bibleIn[$key]) && is_string($bibleIn[$key]) && trim($bibleIn[$key]) !== '') {
                    $master[$key] = trim($bibleIn[$key]);
                }
            }
            if (isset($bibleIn['text_policy']) && is_array($bibleIn['text_policy'])) {
                $master['text_policy'] = array_replace($master['text_policy'], $bibleIn['text_policy']);
            }
            if (isset($bibleIn['scene_plan']) && is_array($bibleIn['scene_plan'])) {
                $master['scene_plan'] = array_replace($master['scene_plan'], $bibleIn['scene_plan']);
            }
        }
        $tagline = trim((string) ($epIn['tagline'] ?? $raw['tagline'] ?? $master['tagline'])) ?: (string) $master['tagline'];
        $master['tagline'] = $tagline;
        $genre = trim((string) ($epIn['genre'] ?? $raw['genre'] ?? $master['genre'] ?? 'komedi_kehidupan_sehari_hari')) ?: 'komedi_kehidupan_sehari_hari';
        $master['genre'] = $genre;

        // ---------- Kunci tetap vs dinamis ----------
        $locksIn = [];
        foreach ([
            $raw['locks_and_generation_rules'] ?? null,
            $epIn['locks_and_generation_rules'] ?? null,
            $bibleIn['locks_and_generation_rules'] ?? null,
        ] as $source) {
            if (is_array($source)) {
                $locksIn = array_replace($locksIn, $source);
            }
        }
        $allowNewLocations = (bool) ($locksIn['allow_new_locations'] ?? $locksIn['allow_new_locations_and_denah'] ?? true);
        $allowFitDesign = (bool) ($locksIn['allow_character_fit_design'] ?? $allowNewLocations);
        $allowNewBacksound = (bool) ($locksIn['allow_new_backsound'] ?? $locksIn['allow_new_backsound_and_sfx'] ?? $locksIn['allow_new_audio_and_backsound'] ?? true);
        $allowNewSfx = (bool) ($locksIn['allow_new_sfx'] ?? $locksIn['allow_new_backsound_and_sfx'] ?? $locksIn['allow_new_audio_and_backsound'] ?? true);
        $titleAllowed = (string) ($locksIn['title_overlay_allowed'] ?? 'opening_or_closing_only');
        if (! in_array($titleAllowed, ['opening_or_closing_only', 'opening_only', 'none'], true)) {
            $titleAllowed = 'opening_or_closing_only';
        }
        $locks = [
            'character_identity_locked' => true,
            'character_voice_locked' => true,
            'allow_new_characters' => false,
            'allow_new_locations' => $allowNewLocations,
            'allow_character_fit_design' => $allowFitDesign,
            'allow_new_backsound' => $allowNewBacksound,
            'allow_new_sfx' => $allowNewSfx,
            'text_overlays_for_action_or_emotion' => false,
            'title_overlay_allowed' => $titleAllowed,
        ];
        $master['character_lock'] = [
            'allow_new_characters' => false,
            'keep_voice_consistent' => true,
            'allow_identity_change' => false,
            'note' => 'Karakter dan suara karakter memakai profil tetap; hanya pose, ekspresi, jalur gerak, dan dialog per scene yang berubah.',
        ];
        $master['dynamic_generation'] = [
            'locations' => [
                'allow_new' => $allowNewLocations,
                'reuse_existing_first' => true,
                'generate_denah_and_bg' => $allowNewLocations,
                'character_fit_design' => $allowFitDesign,
            ],
            'audio' => [
                'allow_new_backsound' => $allowNewBacksound,
                'allow_new_sfx' => $allowNewSfx,
                'cache_by_hash' => true,
                'ducking_enabled' => true,
            ],
        ];
        $master['text_policy']['allow_action_text_overlays'] = false;
        if ($titleAllowed === 'none') {
            $master['text_policy']['title_position'] = 'none';
        }

        // ---------- Metadata episode ----------
        $episodeId = trim((string) ($epIn['episode_id'] ?? $raw['episode_id'] ?? 'kriukarta-ep'.str_pad((string) count($rawScenes), 2, '0', STR_PAD_LEFT)));
        if ($episodeId === '') {
            $episodeId = 'kriukarta-ep01';
        }
        $episodeNumber = is_numeric($epIn['episode_number'] ?? $raw['episode_number'] ?? null)
            ? (int) ($epIn['episode_number'] ?? $raw['episode_number'])
            : ((int) preg_match('/(\d+)$/', $episodeId, $mm) ? (int) $mm[1] : 1);
        $title = trim((string) ($epIn['title'] ?? $raw['title'] ?? 'Episode Kriukarta')) ?: 'Episode Kriukarta';
        $brand = trim((string) ($epIn['brand'] ?? $raw['brand'] ?? 'NONU Studio')) ?: 'NONU Studio';
        $saga = trim((string) ($epIn['saga'] ?? $raw['project'] ?? 'KRIUKARTA')) ?: 'KRIUKARTA';
        $master['saga'] = $saga;
        $master['brand'] = $brand;

        $planIn = is_array($epIn['duration_plan_sec'] ?? null) ? $epIn['duration_plan_sec'] : (is_array($raw['duration_plan_sec'] ?? null) ? $raw['duration_plan_sec'] : []);
        $targetRaw = $planIn['ideal_total'] ?? $epIn['ideal_duration_sec'] ?? $raw['ideal_duration_sec'] ?? $raw['target_episode_duration_sec'] ?? 40;
        $target = is_numeric($targetRaw) ? (int) round((float) $targetRaw) : 40;
        if ($target < 35 || $target > 45) {
            $warnings[] = 'Durasi target episode '.$target.' dtk disesuaikan ke standar 35–45 dtk.';
            $target = max(35, min(45, $target));
        }
        $sceneRange = [5, 8];
        if (is_array($planIn['scene_range'] ?? null) && count($planIn['scene_range']) === 2) {
            $lo = (int) ($planIn['scene_range'][0] ?? 5);
            $hi = (int) ($planIn['scene_range'][1] ?? 8);
            if ($lo >= 3 && $hi <= 15 && $lo <= $hi) {
                $sceneRange = [$lo, $hi];
            }
        }
        $durationPlan = ['min_total' => 35, 'max_total' => 45, 'ideal_total' => $target, 'scene_range' => $sceneRange];

        $visIn = is_array($epIn['visual_progression'] ?? null) ? $epIn['visual_progression'] : [];
        $visualStage = trim((string) ($epIn['visual_stage'] ?? $visIn['current_stage'] ?? $raw['visual_stage'] ?? $master['visual_stage']));
        if ($visualStage === '') {
            $visualStage = '2D_cartoon_motion_comic_to_3D_stylized_cartoon';
        }
        $master['visual_stage'] = $visualStage;
        $visualProgression = [
            'initial_stage' => trim((string) ($visIn['initial_stage'] ?? '2D_cartoon_motion_comic')) ?: '2D_cartoon_motion_comic',
            'target_stage' => trim((string) ($visIn['target_stage'] ?? '3D_stylized_cartoon')) ?: '3D_stylized_cartoon',
            'current_stage' => $visualStage,
            'anti_flat_style' => (bool) ($visIn['anti_flat_style'] ?? true),
        ];
        $castIn = is_array($epIn['cast_universe'] ?? null) ? $epIn['cast_universe'] : [];
        $coreChars = array_values(array_filter(array_map('strval', (array) ($castIn['core_characters'] ?? []))));
        if ($coreChars === []) {
            $coreChars = ['jebri_kilat', 'nala_nalar', 'bu_taktik', 'cak_murdi', 'kasbon'];
        }
        $castUniverse = ['total_characters' => 15, 'core_characters' => $coreChars];

        // ---------- Scenes ----------
        $scenes = [];
        $total = 0.0;
        foreach ($rawScenes as $i => $rawScene) {
            if (! is_array($rawScene)) {
                throw ValidationException::withMessages(['scenes' => 'Scene ke-'.($i + 1).' harus berupa objek.']);
            }
            $scene = $this->normalizeScene($rawScene, $i, $index, $warnings, $master, $locks);
            $scenes[] = $scene;
            $total += (float) $scene['duration_sec'];
        }
        // Rantai kontinuitas antar scene.
        $sceneCount = count($scenes);
        foreach ($scenes as $i => &$sc) {
            if ($sc['continuity']['from_prev_scene'] === null && $i > 0) {
                $sc['continuity']['from_prev_scene'] = $scenes[$i - 1]['scene_id'];
            }
            if ($sc['continuity']['to_next_scene'] === '' && $i < $sceneCount - 1) {
                $next = $scenes[$i + 1];
                $sc['continuity']['to_next_scene'] = 'Scene '.$next['scene_id'].': '.mb_substr((string) $next['purpose'], 0, 180);
            }
            if ($sc['continuity']['to_next_scene'] === '' && $i === $sceneCount - 1) {
                $sc['continuity']['to_next_scene'] = 'Penutup episode — payoff/punchline selesai.';
            }
        }
        unset($sc);
        if ($total > 120) {
            $warnings[] = sprintf('Total durasi %.1f dtk melebihi batas pipeline 120 dtk; kurangi durasi atau jumlah scene.', $total);
        }

        $episodeMeta = [
            'episode_number' => $episodeNumber,
            'episode_id' => $episodeId,
            'saga' => $saga,
            'brand' => $brand,
            'title' => $title,
            'tagline' => $tagline,
            'genre' => $genre,
            'aspect_ratio' => $ratio,
            'duration_plan_sec' => $durationPlan,
            'ideal_duration_sec' => $target,
            'visual_progression' => $visualProgression,
            'cast_universe' => $castUniverse,
            'locks_and_generation_rules' => $locks,
        ];

        $episode = [
            'episode' => $episodeMeta,
            'episode_id' => $episodeId,
            'project' => $saga,
            'brand' => $brand,
            'title' => $title,
            'tagline' => $tagline,
            'genre' => $genre,
            'aspect_ratio' => $ratio,
            'target_episode_duration_sec' => $target,
            'ideal_duration_sec' => $target,
            'duration_plan_sec' => $durationPlan,
            'visual_stage' => $visualStage,
            'visual_progression' => $visualProgression,
            'cast_universe' => $castUniverse,
            'locks_and_generation_rules' => $locks,
            'master_bible' => $master,
            'scenes' => $scenes,
        ];

        return ['episode' => $episode, 'warnings' => $warnings];
    }

    /**
     * @param  array<string,mixed>  $raw
     * @param  array<string,array<string,mixed>>  $index
     * @param  array<int,string>  $warnings
     * @param  array<string,mixed>  $master
     * @param  array<string,mixed>  $locks
     * @return array<string,mixed>
     */
    private function normalizeScene(array $raw, int $idx, array $index, array &$warnings, array $master, array $locks): array
    {
        $num = $idx + 1;
        $title = trim((string) ($raw['title'] ?? 'Scene '.$num)) ?: 'Scene '.$num;
        $purpose = trim((string) ($raw['purpose'] ?? ''));
        $layoutIn = is_array($raw['layout'] ?? null) ? $raw['layout'] : [];
        $envIn = is_array($raw['environment'] ?? null) ? $raw['environment'] : [];
        $promptsIn = is_array($raw['prompts'] ?? null) ? $raw['prompts'] : [];
        $beatIn = is_array($raw['beat_and_rhythm'] ?? null) ? $raw['beat_and_rhythm'] : [];
        $contIn = is_array($raw['continuity'] ?? null) ? $raw['continuity'] : [];
        $locIn = is_array($raw['location_system'] ?? null) ? $raw['location_system'] : [];
        $bpIn = is_array($locIn['svg_blueprint'] ?? null) ? $locIn['svg_blueprint'] : [];
        $denahIn = is_array($bpIn['denah'] ?? null) ? $bpIn['denah'] : (is_array($raw['denah'] ?? null) ? $raw['denah'] : []);
        if ($purpose === '') {
            $purpose = trim((string) ($promptsIn['visual_prompt'] ?? $promptsIn['visual_render_prompt'] ?? $title));
            $warnings[] = 'Scene '.$num.': purpose kosong, diisi dari visual_prompt/judul.';
        }
        $duration = is_numeric($raw['duration_sec'] ?? null) ? (float) $raw['duration_sec'] : 7.0;
        if ($duration < 5 || $duration > 8) {
            $warnings[] = 'Scene '.$num.': durasi '.$duration.' dtk disesuaikan ke rentang standar 5–8 dtk.';
            $duration = max(5.0, min(8.0, $duration));
        }
        $rawStatus = strtolower(trim((string) ($raw['status'] ?? 'draft')));
        $status = in_array($rawStatus, ['locked', 'lock', 'final', 'ready', 'approved'], true) ? 'locked' : 'draft';

        // ---------- Layout + split screen + camera ----------
        $layoutType = trim((string) ($layoutIn['type'] ?? 'single_pov')) ?: 'single_pov';
        $splitIn = is_array($layoutIn['split_screen'] ?? null) ? $layoutIn['split_screen'] : [];
        $splitScreen = [
            'enabled' => (bool) ($splitIn['enabled'] ?? false),
            'orientation' => in_array($splitIn['orientation'] ?? '', ['left_right', 'top_bottom'], true) ? (string) $splitIn['orientation'] : 'left_right',
            'left_character' => isset($splitIn['left_character']) && is_string($splitIn['left_character']) && trim($splitIn['left_character']) !== '' ? trim($splitIn['left_character']) : null,
            'right_character' => isset($splitIn['right_character']) && is_string($splitIn['right_character']) && trim($splitIn['right_character']) !== '' ? trim($splitIn['right_character']) : null,
            'divider_style' => trim((string) ($splitIn['divider_style'] ?? 'clean_vertical_line')) ?: 'clean_vertical_line',
        ];
        if ($splitScreen['enabled'] && $layoutType === 'single_pov') {
            $layoutType = 'split_screen';
        }
        $camIn = is_array($layoutIn['camera'] ?? null) ? $layoutIn['camera'] : [];
        $camera = array_merge([
            'shot' => 'wide', 'motion' => 'steady', 'parallax_strength' => 'medium', 'no_text_overlays' => true, 'parallax' => true,
        ], $camIn);
        $camera['no_text_overlays'] = true;
        $camera['parallax'] = (bool) ($camIn['parallax'] ?? true);
        if (! is_string($camera['parallax_strength']) && ! is_numeric($camera['parallax_strength'])) {
            $camera['parallax_strength'] = 'medium';
        }
        $layout = ['type' => $layoutType, 'location' => trim((string) ($layoutIn['location'] ?? '')), 'split_screen' => $splitScreen, 'camera' => $camera];

        // ---------- Archetype lokasi ----------
        $archetypeSource = trim((string) ($locIn['archetype'] ?? ''));
        if ($archetypeSource === '') {
            $archetypeSource = trim(($layoutIn['location'] ?? '').' '.json_encode($envIn, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).' '.implode(' ', array_map('strval', (array) ($envIn['street_and_houses'] ?? []))));
        }
        if ($locIn !== [] && ! empty($locIn['archetype'])) {
            $archetype = $this->normalizeArchetypeName((string) $locIn['archetype']);
        } else {
            $archetype = $this->archetypeFromText($archetypeSource);
        }
        $baseArchetype = $this->baseArchetypeFor($archetype);
        $bibleLocations = (array) ($master['locations'] ?? []);
        $baseLocRow = is_array($bibleLocations[$baseArchetype] ?? null) ? $bibleLocations[$baseArchetype] : null;

        // ---------- Environment ----------
        $environment = $envIn;
        if (! isset($environment['time_of_day']) || ! is_string($environment['time_of_day']) || trim($environment['time_of_day']) === '') {
            $environment['time_of_day'] = $this->detectTimeOfDay((string) ($locIn['fresh_design_twist']['lighting_mood'] ?? '').' '.$purpose);
        }
        if (isset($environment['street_and_houses']) && ! is_array($environment['street_and_houses'])) {
            $environment['street_and_houses'] = [(string) $environment['street_and_houses']];
        }
        $localEnvDefaults = $baseArchetype === 'warung'
            ? ['curtain_wind', 'dust_motes']
            : ['leaves_wind', 'dust_motes'];
        $environment['secondary_motion'] = $this->normalizeSecondaryList($environment['secondary_motion'] ?? null, $localEnvDefaults);

        // ---------- Props ----------
        $props = [];
        $rawProps = is_array($raw['props'] ?? null) ? $raw['props'] : (is_array($layoutIn['props'] ?? null) ? $layoutIn['props'] : []);
        foreach ($rawProps as $prop) {
            if (! is_string($prop)) {
                continue;
            }
            $propClean = mb_strtolower(trim($prop));
            if ($propClean !== '' && mb_strlen($propClean) <= 30 && ! in_array($propClean, $props, true)) {
                $props[] = $propClean;
            }
            if (count($props) >= 8) {
                break;
            }
        }

        // ---------- Denah zones & paths (dari blueprint) ----------
        $zones = $this->normalizeZones($denahIn['zones'] ?? ($locIn['zones'] ?? []));
        $paths = $this->normalizePaths($denahIn['paths'] ?? []);

        // ---------- Location system identity ----------
        $modeIn = strtolower(trim((string) ($locIn['mode'] ?? '')));
        $mode = in_array($modeIn, ['create_new', 'new', 'dynamic', 'generate_new'], true) ? 'create_new' : 'existing';
        $locationId = trim((string) ($locIn['location_id'] ?? $locIn['id'] ?? ''));
        if ($locationId === '') {
            if ($mode === 'create_new') {
                $locationId = $this->slugLocationId($archetype.'_'.Str::slug($title, '_').'_'.$num);
            } elseif (trim((string) ($layoutIn['location'] ?? '')) !== '') {
                $locationId = trim((string) $layoutIn['location']);
            } elseif ($baseLocRow) {
                $locationId = (string) ($baseLocRow['location'] ?? 'kriukarta_gang');
            } else {
                $locationId = 'kriukarta_'.$archetype;
            }
        } else {
            $locationId = $this->slugLocationId($locationId);
        }
        $label = trim((string) ($locIn['label'] ?? ''));
        if ($label === '') {
            $label = (string) ($baseLocRow['label'] ?? $title);
            if ($mode === 'create_new') {
                $label = trim($label.' · '.$title);
            }
        }
        $spaceType = trim((string) ($locIn['space_type'] ?? ''));
        if ($spaceType === '') {
            $spaceType = $archetype.'_scene';
        }
        if ($mode === 'create_new') {
            $layout['location'] = $locationId;
        } elseif (trim((string) ($layoutIn['location'] ?? '')) === '') {
            $layout['location'] = $locationId;
        }

        // ---------- Characters ----------
        $rawChars = is_array($raw['characters'] ?? null) ? array_values($raw['characters']) : [];
        if ($rawChars === []) {
            $prefix = $num === 1 ? 'Scene 1 (pembuka) wajib menampilkan karakter' : "Scene $num tidak memiliki characters";
            throw ValidationException::withMessages(['characters' => $prefix.'. Tambahkan minimal 1 tokoh Kriukarta.']);
        }
        $masterChars = [];
        foreach ((array) ($master['characters'] ?? []) as $mc) {
            if (is_array($mc) && isset($mc['id'])) {
                $masterChars[(string) $mc['id']] = $mc;
            }
        }
        $characters = [];
        $seen = [];
        foreach ($rawChars as $rc) {
            if (! is_array($rc)) {
                continue;
            }
            $rawId = trim((string) ($rc['id'] ?? $rc['name'] ?? ''));
            $key = Str::slug($rawId, '_');
            $row = $index[$key] ?? $index[Str::slug($rawId)] ?? null;
            if (! $row) {
                throw ValidationException::withMessages(['characters' => "Scene $num: karakter \"$rawId\" tidak dikenal. Gunakan id seperti jebri_kilat, nala_nalar, bu_taktik, cak_murdi, kasbon."]);
            }
            $slug = Str::slug($row['name'], '_');
            if (isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;

            // Posture + motion terstruktur
            $posture = trim((string) ($rc['posture'] ?? 'standing')) ?: 'standing';
            $motionIn = $rc['motion'] ?? [];
            $secondaryRaw = $rc['secondary_motion'] ?? null;
            $primaryMotion = '';
            $propAction = null;
            if (is_string($motionIn)) {
                $primaryMotion = trim($motionIn);
            } elseif (is_array($motionIn)) {
                if (array_key_exists('primary', $motionIn) || array_key_exists('secondary', $motionIn) || array_key_exists('prop_action', $motionIn)) {
                    $primaryMotion = trim((string) ($motionIn['primary'] ?? ''));
                    if (array_key_exists('secondary', $motionIn)) {
                        $secondaryRaw = $motionIn['secondary'];
                    }
                    if (isset($motionIn['prop_action']) && is_string($motionIn['prop_action']) && trim($motionIn['prop_action']) !== '') {
                        $propAction = trim($motionIn['prop_action']);
                    }
                } else {
                    $primaryMotion = trim((string) ($motionIn['locomotion'] ?? $motionIn['description'] ?? ''));
                    $parts = [];
                    foreach ($motionIn as $mk => $mv) {
                        if (is_string($mv) && trim($mv) !== '' && ! in_array($mk, ['description', 'locomotion'], true)) {
                            $parts[] = $mk.': '.trim($mv);
                        }
                    }
                    if ($primaryMotion === '' && $parts !== []) {
                        $primaryMotion = implode('; ', $parts);
                    } elseif ($parts !== []) {
                        $primaryMotion .= '; '.implode('; ', $parts);
                    }
                }
            }
            if ($primaryMotion === '') {
                $primaryMotion = $this->defaultPrimaryMotion($posture);
            }
            $motionText = $primaryMotion.' '.implode(' ', is_array($secondaryRaw) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $secondaryRaw) : [(string) $secondaryRaw]);
            $walking = $this->isWalkingPosture($posture, ['primary' => $primaryMotion, 'locomotion' => (string) ($motionIn['locomotion'] ?? '')]);
            $sitting = $this->isSittingPosture($posture);

            // Dialog
            $dialogue = $this->normalizeDialogue($rc['dialogue'] ?? null);
            $dialogueText = $dialogue['line'] ?? '';

            // Ekspresi + transisi + facial cues
            $expressionContext = $purpose.' '.$motionText.' '.$dialogueText.' '.$posture;
            $exprIn = trim((string) ($rc['expression'] ?? $rc['ekspresi'] ?? ''));
            $expression = $this->canonicalExpression($exprIn, $expressionContext, $master);
            $transIn = is_array($rc['expression_transition'] ?? null) ? $rc['expression_transition'] : [];
            $exprFrom = $this->canonicalExpression((string) ($transIn['from'] ?? $expression), '', $master);
            $exprTo = $this->canonicalExpression((string) ($transIn['to'] ?? $expression), '', $master);
            $atProgress = is_numeric($transIn['at_progress'] ?? null) ? round(max(0.05, min(0.95, (float) $transIn['at_progress'])), 2) : 0.65;
            $exprDefaultCues = (array) ($master['expression_cues'][$expression] ?? []);
            $facial = [];
            foreach ((is_array($rc['facial_cues'] ?? null) ? $rc['facial_cues'] : []) as $fk => $fv) {
                if (is_string($fk) && (is_string($fv) || is_numeric($fv))) {
                    $facial[Str::slug($fk, '_')] = trim((string) $fv);
                }
            }
            $facial = $facial === [] ? $exprDefaultCues : array_replace($exprDefaultCues, $facial);
            if ($facial === []) {
                $facial = ['brows' => 'natural', 'eyes' => 'natural', 'mouth' => 'natural'];
            }

            // Secondary motion (dari motion.secondary / secondary_motion / default)
            $defaultSecondary = $this->defaultSecondary($slug === 'kasbon', $walking, $sitting, $dialogue['enabled']);
            $secondary = $this->normalizeSecondaryList($secondaryRaw, $defaultSecondary);

            // Posisi + anchor + path dari blueprint
            $posIn = is_array($rc['position'] ?? null) ? $rc['position'] : [];
            $anchorStart = trim((string) ($rc['anchor_start'] ?? ''));
            $anchorEnd = trim((string) ($rc['anchor_end'] ?? ''));
            $zoneStart = $anchorStart !== '' && isset($zones[$anchorStart]) ? $zones[$anchorStart] : null;
            $zoneEnd = $anchorEnd !== '' && isset($zones[$anchorEnd]) ? $zones[$anchorEnd] : null;
            $matchedPath = $this->matchPathForCharacter($paths, $slug, $walking, count($characters) === 0);
            $xIn = $posIn['x'] ?? null;
            $yIn = $posIn['y'] ?? null;
            $defaultX = 50.0;
            $defaultY = 85.0;
            if ($matchedPath !== null) {
                $mid = $this->pathMidPoint($matchedPath['points']);
                $defaultX = (float) $mid['x'];
                $defaultY = (float) $mid['y'];
            } elseif ($zoneStart && $zoneEnd) {
                $defaultX = ((float) $zoneStart['x'] + (float) $zoneEnd['x']) / 2;
                $defaultY = ((float) $zoneStart['y'] + (float) $zoneEnd['y']) / 2;
            } elseif ($zoneStart) {
                $defaultX = (float) $zoneStart['x'];
                $defaultY = (float) $zoneStart['y'];
            } elseif ($zoneEnd) {
                $defaultX = (float) $zoneEnd['x'];
                $defaultY = (float) $zoneEnd['y'];
            }
            $x = is_numeric($xIn) ? max(0.0, min(100.0, (float) $xIn)) : $defaultX;
            $y = is_numeric($yIn) ? max(0.0, min(100.0, (float) $yIn)) : $defaultY;

            $rcProfile = $rc;
            $hasExplicitPath = is_array($rc['motion_path'] ?? null) && count($rc['motion_path']) >= 2;
            if (! $hasExplicitPath && $matchedPath !== null) {
                $rcProfile['motion_path'] = $matchedPath['points'];
            }
            $kfProvided = is_array($rc['keyframes'] ?? null) || is_array($rc['start'] ?? null) || is_array($rc['end'] ?? null);
            if (! $kfProvided && ($zoneStart || $zoneEnd)) {
                $startZone = $zoneStart ?? $zoneEnd;
                $endZone = $zoneEnd ?? $zoneStart;
                $startKf = ['x' => $startZone['x'], 'y' => $startZone['y'], 'zone' => $anchorStart ?: null];
                $endKf = ['x' => $endZone['x'], 'y' => $endZone['y'], 'zone' => $anchorEnd ?: null];
                if (isset($startZone['scale'])) {
                    $startKf['scale'] = (float) $startZone['scale'];
                }
                if (isset($endZone['scale'])) {
                    $endKf['scale'] = (float) $endZone['scale'];
                }
                $rcProfile['keyframes'] = ['start' => $startKf, 'end' => $endKf];
            }
            $profile = $this->motionProfile($rcProfile, $posIn, $x, $y, $posture, $expression, $walking, $anchorStart, $anchorEnd);
            if ($zones !== []) {
                if ($anchorStart === '') {
                    $anchorStart = $this->nearestZone($zones, $profile['start']) ?? '';
                }
                if ($anchorEnd === '') {
                    $anchorEnd = $this->nearestZone($zones, $profile['end']) ?? '';
                }
                if ($anchorStart !== '') {
                    $profile['start']['zone'] = $anchorStart;
                }
                if ($anchorEnd !== '') {
                    $profile['end']['zone'] = $anchorEnd;
                }
            }

            $voice = $this->canonicalVoiceProfile((array) ($masterChars[$slug]['voice'] ?? []), $slug);
            $characters[] = [
                'id' => $slug,
                'name' => $row['name'],
                'role' => trim((string) ($rc['role'] ?? $row['role'] ?? '')) ?: $row['role'],
                'locked_identity' => true,
                'locked_voice' => true,
                'voice_profile' => $voice,
                'posture' => $posture,
                'anchor_start' => $anchorStart !== '' ? $anchorStart : null,
                'anchor_end' => $anchorEnd !== '' ? $anchorEnd : null,
                'expression' => $expression,
                'expression_transition' => ['from' => $exprFrom, 'to' => $exprTo, 'at_progress' => $atProgress],
                'facial_cues' => $facial,
                'position' => array_merge(['x' => round($x, 1), 'y' => round($y, 1)], $posIn, ['x' => round($x, 1), 'y' => round($y, 1)]),
                'keyframes' => ['start' => $profile['start'], 'end' => $profile['end']],
                'motion_path' => $profile['path'],
                'motion' => ['primary' => $primaryMotion, 'secondary' => $secondary, 'prop_action' => $propAction],
                'secondary_motion' => $secondary,
                'dialogue' => $dialogue,
            ];
        }
        if ($characters === []) {
            throw ValidationException::withMessages(['characters' => "Scene $num tidak memiliki karakter yang valid."]);
        }

        // ---------- Location system canonical ----------
        $featuredIn = array_values(array_filter(array_map('strval', (array) ($locIn['character_fit']['featured_characters'] ?? []))));
        $charIds = array_column($characters, 'id');
        $featured = $featuredIn !== [] ? array_values(array_intersect($featuredIn, $charIds)) : $charIds;
        if ($featured === []) {
            $featured = $charIds;
        }
        $designAdaptation = trim((string) ($locIn['character_fit']['design_adaptation'] ?? ''));
        if ($designAdaptation === '') {
            $designAdaptation = $this->defaultCharacterFit($label, $characters, $archetype);
        }
        $timeOfDay = (string) $environment['time_of_day'];
        $twist = $this->normalizeFreshTwist(
            is_array($locIn['fresh_design_twist'] ?? null) ? $locIn['fresh_design_twist'] : [],
            $archetype,
            $timeOfDay,
            $idx,
            $camera,
            $label
        );
        $svgDefault = $mode === 'create_new'
            ? 'nonu/kriukarta/svg/dynamic/'.$this->slugLocationId($locationId).'.svg'
            : 'nonu/kriukarta/svg/base/'.$baseArchetype.'.svg';
        $svgFile = $this->safeSvgRel((string) ($bpIn['svg_file'] ?? ''), $svgDefault);
        $generateSvg = (bool) ($bpIn['generate_svg_if_missing'] ?? ($mode === 'create_new'));
        if (array_key_exists('generate_svg_if_missing', $locIn) && is_bool($locIn['generate_svg_if_missing'])) {
            $generateSvg = $locIn['generate_svg_if_missing'];
        }
        $viewBox = trim((string) ($bpIn['viewBox'] ?? ($mode === 'create_new' ? '0 0 1080 1920' : '0 0 1920 1080'))) ?: '0 0 1080 1920';
        $layoutStyle = trim((string) ($bpIn['layout_style'] ?? ''));
        if ($layoutStyle === '') {
            $layoutStyle = preg_match('/dalam|interior|indoor/', $archetype) ? 'interior_cutaway_and_zones' : 'layered_zone_and_route_map';
        }
        $layers = $this->normalizeSvgLayers($bpIn['layers'] ?? [], $archetype);
        $denahSummary = trim((string) ($denahIn['summary'] ?? $denahIn['ringkasan'] ?? ''));
        if ($denahSummary === '') {
            $denahSummary = $this->defaultDenahSummary($label, $locationId, $characters, $zones, $archetype);
        }
        // table intent juga mencakup denah/location_system
        $intentText = $purpose.' '.($promptsIn['visual_prompt'] ?? $promptsIn['visual_render_prompt'] ?? '').' '.json_encode($environment, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).' '.$layout['location'].' '.$archetype.' '.$denahSummary.' '.$label;
        if (preg_match('/\b(di meja|at the table|at table|behind the table|meja makan|meja warung|duduk.{0,20}meja|seated.{0,20}table|warung_table|table_warung)\b/iu', $intentText) && ! in_array('meja', $props, true)) {
            $props[] = 'meja';
        }
        $locationSystem = [
            'mode' => $mode,
            'archetype' => $archetype,
            'location_id' => $locationId,
            'label' => $label,
            'space_type' => $spaceType,
            'character_fit' => [
                'featured_characters' => $featured,
                'design_adaptation' => $designAdaptation,
            ],
            'svg_blueprint' => [
                'svg_file' => $svgFile,
                'generate_svg_if_missing' => $generateSvg,
                'viewBox' => $viewBox,
                'layout_style' => $layoutStyle,
                'layers' => $layers,
                'denah' => [
                    'summary' => mb_substr($denahSummary, 0, 500),
                    'zones' => $zones,
                    'paths' => $paths,
                ],
            ],
            'fresh_design_twist' => $twist,
        ];
        $denah = [
            'location' => $layout['location'],
            'setting' => $archetype,
            'summary' => mb_substr($denahSummary, 0, 500),
            'props' => $props,
            'zones' => $zones,
            'paths' => $paths,
        ];

        // ---------- Audio ----------
        $audioIn = is_array($raw['audio'] ?? null) ? $raw['audio'] : [];
        $allowBacksound = (bool) ($locks['allow_new_backsound'] ?? true) && (bool) ($audioIn['allow_new_backsound'] ?? $audioIn['allow_new_generation'] ?? true);
        $allowSfx = (bool) ($locks['allow_new_sfx'] ?? true) && (bool) ($audioIn['allow_new_sfx'] ?? $audioIn['allow_new_generation'] ?? true);
        $sfx = [];
        foreach ((array) ($audioIn['sfx'] ?? []) as $sfxRow) {
            if (is_array($sfxRow)) {
                $id = trim((string) ($sfxRow['id'] ?? ''));
                $desc = trim((string) ($sfxRow['description'] ?? ''));
                if ($id === '' && $desc === '') {
                    continue;
                }
                if ($id === '') {
                    $id = Str::slug($desc, '_');
                }
                if ($desc === '') {
                    $desc = $id;
                }
                $syncTo = trim((string) ($sfxRow['sync_to'] ?? $sfxRow['sync'] ?? $sfxRow['sync_with'] ?? ''));
                $rowNorm = [
                    'id' => $id,
                    'description' => $desc,
                    'sync_to' => $syncTo,
                ];
                if (! empty($sfxRow['timing']) && is_string($sfxRow['timing'])) {
                    $rowNorm['timing'] = trim($sfxRow['timing']);
                }
                $sound = $this->audioDesigner->soundFor($rowNorm + ['description' => $desc.' '.$syncTo]);
                if ($sound !== null) {
                    $rowNorm['resolved_sound'] = $sound;
                }
                $sfx[] = $rowNorm;
            } elseif (is_string($sfxRow) && trim($sfxRow) !== '') {
                $rowNorm = ['id' => Str::slug($sfxRow, '_'), 'description' => trim($sfxRow), 'sync_to' => ''];
                $sound = $this->audioDesigner->soundFor($rowNorm);
                if ($sound !== null) {
                    $rowNorm['resolved_sound'] = $sound;
                }
                $sfx[] = $rowNorm;
            }
        }
        if ($sfx === [] && ! empty($beatIn['trigger'])) {
            // biarkan kosong; prompt audio menjelaskan ambience/backsound.
        }
        $anyLipSync = false;
        foreach ($characters as $ch) {
            if (! empty($ch['dialogue']['lip_sync']) && ! empty($ch['dialogue']['enabled'])) {
                $anyLipSync = true;
                break;
            }
        }
        $voices = [];
        foreach ($characters as $ch) {
            $voices[] = ['character_id' => $ch['id'], 'voice_id' => $ch['voice_profile']['voice_id'], 'locked' => true];
        }
        $backsound = $this->audioDesigner->normalizeBacksound($audioIn['backsound'] ?? null, $this->audioDesigner->defaultBacksoundPrompt($label, $timeOfDay, $idx));
        $ambience = $this->audioDesigner->normalizeAmbience($audioIn['ambience'] ?? null, $this->audioDesigner->defaultAmbiencePrompt($label, $archetype, $timeOfDay));
        if (! $allowBacksound) {
            $backsound['mode'] = $backsound['mode'] === 'off' ? 'off' : 'reuse';
        }
        if (! $allowBacksound) {
            $ambience['mode'] = $ambience['mode'] === 'off' ? 'off' : 'reuse';
        }
        $audio = [
            'allow_new_generation' => $allowBacksound || $allowSfx,
            'allow_new_backsound' => $allowBacksound,
            'allow_new_sfx' => $allowSfx,
            'voiceover' => $audioIn['voiceover'] ?? null,
            'lip_sync' => (bool) ($audioIn['lip_sync'] ?? $anyLipSync),
            'backsound' => $backsound,
            'ambience' => $ambience,
            'sfx' => $sfx,
            'voice_locks' => $voices,
        ];

        // ---------- Beat & rhythm ----------
        $hasWalkMotion = false;
        foreach ($characters as $ch) {
            if (preg_match('/walk|jog|run|lari|jalan/i', (string) ($ch['motion']['primary'] ?? ''))) {
                $hasWalkMotion = true;
                break;
            }
        }
        $pacing = trim((string) ($beatIn['pacing'] ?? ''));
        if ($pacing === '') {
            $pacing = $hasWalkMotion ? 'brisk_flow' : ($idx === 0 ? 'brisk_morning_flow' : 'conversational_to_payoff');
        }
        $anticipationSec = is_numeric($beatIn['anticipation_sec'] ?? null) ? round(max(0.0, min(2.0, (float) $beatIn['anticipation_sec'])), 2) : 0.4;
        $microPause = is_numeric($beatIn['micro_pause_sec'] ?? null) ? round(max(0.0, min(1.5, (float) $beatIn['micro_pause_sec'])), 2) : 0.2;
        $beat = [
            'trigger' => trim((string) ($beatIn['trigger'] ?? '')) ?: $purpose,
            'anticipation_sec' => $anticipationSec,
            'anticipation' => trim((string) ($beatIn['anticipation'] ?? '')) ?: 'Jeda singkat: tokoh menoleh/mengangkat tangan atau mengubah ekspresi sebelum aksi utama.',
            'main_action' => trim((string) ($beatIn['main_action'] ?? '')) ?: $purpose,
            'follow_through_and_payoff' => trim((string) ($beatIn['follow_through_and_payoff'] ?? $beatIn['payoff_to_next'] ?? '')) ?: 'Follow-through gerak melambat dan ekspresi akhir menjadi titik sambung ke scene berikutnya.',
            'micro_pause_sec' => $microPause,
            'pacing' => $pacing,
            'camera_variety_note' => trim((string) ($beatIn['camera_variety_note'] ?? '')) ?: 'Gunakan '.($camera['shot'] ?: 'medium').' dengan gerak kamera '.($camera['motion'] ?: 'steady').' dan framing berbeda dari scene sebelumnya.',
        ];

        // ---------- Continuity ----------
        $fromPrev = $contIn['from_prev_scene'] ?? $contIn['from_scene_id'] ?? null;
        $carry = $contIn['carry_over_state'] ?? null;
        if (! is_array($carry) || $carry === []) {
            $carry = [];
            foreach ($characters as $ch) {
                $carry[$ch['id']] = [
                    'end_posture' => (string) ($ch['keyframes']['end']['posture'] ?? $ch['posture']),
                    'end_expression' => (string) ($ch['expression_transition']['to'] ?? $ch['expression']),
                    'holding_prop' => $ch['motion']['prop_action'] ?? null,
                    'end_zone' => $ch['anchor_end'] ?? null,
                ];
            }
        }
        $continuity = [
            'from_prev_scene' => is_numeric($fromPrev) ? (int) $fromPrev : (is_string($fromPrev) && trim($fromPrev) !== '' ? trim($fromPrev) : null),
            'to_next_scene' => trim((string) ($contIn['to_next_scene'] ?? '')),
            'carry_over_state' => $carry,
        ];

        // ---------- Prompts ----------
        $svgPrompt = trim((string) ($promptsIn['svg_generation_prompt'] ?? ''));
        if ($svgPrompt === '') {
            $layerNames = implode(', ', array_map(fn ($l) => (string) ($l['id'] ?? ''), $layers));
            $zoneNames = implode(', ', array_keys($zones));
            $names = implode(', ', array_map(fn ($c) => $c['name'], $characters));
            $svgPrompt = 'Create a clean layered SVG blueprint/scene map for \''.$locationId.'\' ('.$label.') in KRIUKARTA (2D cartoon motion comic evolving toward 3D stylized cartoon). '
                .'Include <g> layers: '.$layerNames.'. '
                .'Denah: '.$denahSummary.' '
                .'Anchors: '.($zoneNames !== '' ? $zoneNames : 'entry, mid, interaction, mascot').'. '
                .'Character-fit untuk '.$names.': '.$designAdaptation.'. '
                .'Design twist: '.$twist['camera_angle'].', '.$twist['lighting_mood'].', '.$twist['new_visual_idea'];
        }
        $visualPrompt = trim((string) ($promptsIn['visual_render_prompt'] ?? $promptsIn['visual_prompt'] ?? ''));
        if ($visualPrompt === '') {
            $charLines = [];
            foreach ($characters as $ch) {
                $exprLine = $ch['expression'];
                $tr = $ch['expression_transition'];
                if (($tr['to'] ?? $exprLine) !== $exprLine) {
                    $exprLine .= ' → '.$tr['to'].' ('.$tr['at_progress'].')';
                }
                $cues = [];
                foreach ((array) $ch['facial_cues'] as $ck => $cv) {
                    if (is_string($cv) && $cv !== '') {
                        $cues[] = $ck.'='.$cv;
                    }
                }
                $charLines[] = $ch['name'].' (locked identity & voice): posture '.$ch['posture'].', ekspresi '.$exprLine
                    .($cues !== [] ? ' ['.implode(', ', array_slice($cues, 0, 4)).']' : '')
                    .', gerak '.$ch['motion']['primary'].' + '.implode(', ', (array) $ch['motion']['secondary']);
            }
            $visualPrompt = $purpose
                .' | Lokasi: '.$label.' ('.$archetype.', '.$twist['camera_angle'].', '.$twist['lighting_mood'].').'
                .' | Ide visual: '.$twist['new_visual_idea'].'.'
                .' | Karakter: '.implode('; ', $charLines).'.'
                .' | Gaya: 2D cartoon motion comic → 3D stylized cartoon, latar berlapis dengan parallax; tanpa teks tempelan aksi/emosi; identitas & suara mengikuti master_bible.';
        }
        $audioPrompt = trim((string) ($promptsIn['audio_generation_prompt'] ?? ''));
        if ($audioPrompt === '') {
            $sfxLines = array_map(fn ($s) => $s['id'].' → '.($s['sync_to'] ?: ($s['description'] ?? '')).(isset($s['timing']) ? ' @'.$s['timing'] : ''), $sfx);
            $audioPrompt = 'Backsound: '.$backsound['prompt_hint'].' (ducking '.($backsound['ducking_enabled'] ? 'aktif' : 'nonaktif').', cache '.$backsound['cache_key'].'). '
                .'Ambience: '.$ambience['prompt_hint'].' (cache '.$ambience['cache_key'].'). '
                .($sfxLines !== [] ? 'SFX: '.implode('; ', $sfxLines).'.' : 'SFX: gunakan ambience & aksi gerak untuk menguatkan adegan.')
                .($audio['lip_sync'] ? ' Dialog/VO: gunakan lip-sync & intonasi karakter terkunci.' : ' Tanpa dialog/VO (foley + ambience + backsound).');
        }
        $audioNote = trim((string) ($promptsIn['audio_motion_note'] ?? ''));
        if ($audioNote === '') {
            $notes = array_values(array_filter(array_map(fn ($s) => trim((string) ($s['description'] ?? '')), $sfx)));
            $audioNote = $notes !== [] ? implode('; ', array_slice($notes, 0, 3)) : $backsound['prompt_hint'];
        }
        $prompts = [
            'svg_generation_prompt' => $svgPrompt,
            'visual_render_prompt' => $visualPrompt,
            'visual_prompt' => $visualPrompt,
            'audio_generation_prompt' => $audioPrompt,
            'audio_motion_note' => $audioNote,
        ];

        return [
            'scene_id' => is_numeric($raw['scene_id'] ?? null) ? (int) $raw['scene_id'] : $num,
            'scene_number' => is_numeric($raw['scene_number'] ?? null) ? (int) $raw['scene_number'] : $num,
            'title' => $title,
            'purpose' => $purpose,
            'duration_sec' => round($duration, 1),
            'status' => $status,
            'continuity' => $continuity,
            'beat_and_rhythm' => $beat,
            'location_system' => $locationSystem,
            'denah' => $denah,
            'layout' => $layout,
            'environment' => $environment,
            'props' => $props,
            'characters' => $characters,
            'audio' => $audio,
            'prompts' => $prompts,
            'fx' => isset($raw['fx']) ? mb_strtoupper(mb_substr(trim((string) $raw['fx']), 0, 16)) : '',
        ];
    }

    /** @param array<string,mixed> $master */
    private function canonicalExpression(string $value, string $context, array $master): string
    {
        $valid = array_keys((array) ($master['expressions'] ?? []));
        if ($valid === []) {
            $valid = ['smile', 'happy_joyful', 'sad', 'angry', 'curious', 'surprised', 'annoyed_teasing', 'focused_rushed', 'alert_watchful'];
        }
        $raw = strtolower(trim($value));
        $snake = Str::slug($raw, '_');
        if ($raw !== '' && in_array($snake, $valid, true)) {
            return $snake;
        }
        $map = [
            'senyum' => 'smile', 'ramah' => 'smile', 'lega' => 'smile', 'smile' => 'smile',
            'ceria' => 'happy_joyful', 'gembira' => 'happy_joyful', 'happy' => 'happy_joyful', 'joyful' => 'happy_joyful',
            'sedih' => 'sad', 'pasrah' => 'sad', 'sad' => 'sad',
            'marah' => 'angry', 'angry' => 'angry',
            'kesal' => 'annoyed_teasing', 'curiga' => 'annoyed_teasing', 'teasing' => 'annoyed_teasing', 'menahan_tawa' => 'annoyed_teasing',
            'penasaran' => 'curious', 'curious' => 'curious',
            'kaget' => 'surprised', 'terkejut' => 'surprised', 'bingung' => 'surprised', 'shock' => 'surprised', 'surprised' => 'surprised',
            'fokus' => 'focused_rushed', 'rushed' => 'focused_rushed', 'focused' => 'focused_rushed',
            'waspada' => 'alert_watchful', 'alert' => 'alert_watchful', 'watchful' => 'alert_watchful',
        ];
        if ($raw !== '' && isset($map[$snake])) {
            return $map[$snake];
        }
        if ($raw !== '') {
            foreach ($map as $needle => $canon) {
                if ($needle !== '' && str_contains($snake, $needle)) {
                    return $canon;
                }
            }
        }

        return $this->deriveExpression($value.' '.$context, '');
    }

    private function deriveExpression(string $text, string $posture): string
    {
        $t = strtolower($text.' '.$posture);
        if (preg_match('/penasaran|curious/', $t)) {
            return 'curious';
        }
        if (preg_match('/kaget|terkejut|shock|melotot|terbelalak|bingung/', $t)) {
            return 'surprised';
        }
        if (preg_match('/tertawa|laugh|ngakak|terkekeh|gembira|happy|ceria|seru/', $t)) {
            return 'happy_joyful';
        }
        if (preg_match('/senyum|smil|ramah|lega/', $t)) {
            return 'smile';
        }
        if (preg_match('/kesal|marah|jengkel|kesel|judes|curiga|sinis|skeptis|teasing/', $t)) {
            return 'annoyed_teasing';
        }
        if (preg_match('/sedih|prihatin|pasrah|lemas|salah tingkah/', $t)) {
            return 'sad';
        }
        if (preg_match('/waspada|alert|awas|watchful/', $t)) {
            return 'alert_watchful';
        }

        return 'focused_rushed';
    }

    private function isSittingPosture(string $posture): bool
    {
        return (bool) preg_match('/sit|duduk|seated/', strtolower($posture));
    }

    /** @param array<string,mixed> $motionIn */
    private function isWalkingPosture(string $posture, array $motionIn = []): bool
    {
        if ($this->isSittingPosture($posture)) {
            return false;
        }
        if (preg_match('/walk|jog|run\b|lari|jalan/', strtolower($posture))) {
            return true;
        }
        $probe = strtolower((string) ($motionIn['locomotion'] ?? '').' '.(string) ($motionIn['primary'] ?? ''));

        return $probe !== '' && (bool) preg_match('/walk|jog|run|lari|jalan/', $probe);
    }

    private function defaultPrimaryMotion(string $posture): string
    {
        $p = strtolower($posture);
        if (preg_match('/light_jog|jog/', $p)) {
            return 'light_jog_forward_along_path';
        }
        if (preg_match('/walk|jalan/', $p)) {
            return 'walk_forward_along_path';
        }
        if (preg_match('/sit|duduk|seated/', $p)) {
            return str_contains($p, 'table') ? 'sit_at_table_and_react' : 'sit_relaxed_and_react';
        }
        if (preg_match('/talk|bicara/', $p)) {
            return 'stand_and_talk_with_gesture';
        }

        return 'stand_and_react';
    }

    /**
     * @return array{enabled:bool,line:?string,lip_sync:bool}
     */
    private function normalizeDialogue(mixed $dialogue): array
    {
        $enabled = true;
        $lineRaw = null;
        $lipSync = true;
        if (is_array($dialogue)) {
            if (array_key_exists('enabled', $dialogue) || array_key_exists('line', $dialogue)) {
                $enabled = array_key_exists('enabled', $dialogue) ? (bool) $dialogue['enabled'] : true;
                $lineRaw = $dialogue['line'] ?? $dialogue['text'] ?? $dialogue['words'] ?? null;
                $lipSync = array_key_exists('lip_sync', $dialogue) ? (bool) $dialogue['lip_sync'] : $enabled;
            } else {
                $lineRaw = $this->dialogueString($dialogue);
                $lipSync = $lineRaw !== '';
            }
        } elseif (is_string($dialogue)) {
            $lineRaw = trim($dialogue);
            $lipSync = $lineRaw !== '';
        }
        $line = is_string($lineRaw) ? trim($lineRaw) : (is_array($lineRaw) ? trim($this->dialogueString($lineRaw)) : '');
        if ($line === '') {
            $line = null;
        }
        $active = $enabled && $line !== null;

        return ['enabled' => $active, 'line' => $line, 'lip_sync' => $active && $lipSync];
    }

    private function dialogueString(mixed $dialogue): string
    {
        if (is_string($dialogue)) {
            return trim($dialogue);
        }
        if (! is_array($dialogue)) {
            return '';
        }
        if (array_key_exists('enabled', $dialogue) && $dialogue['enabled'] === false) {
            return '';
        }
        $parts = [];
        $line = $dialogue['line'] ?? $dialogue['text'] ?? $dialogue['words'] ?? null;
        if (is_string($line)) {
            $parts[] = $line;
        } elseif (is_array($line)) {
            foreach ($line as $item) {
                if (is_string($item)) {
                    $parts[] = $item;
                } elseif (is_array($item)) {
                    $parts[] = (string) ($item['text'] ?? $item['words'] ?? $item['line'] ?? '');
                }
            }
        } else {
            foreach ($dialogue as $item) {
                if (is_string($item)) {
                    $parts[] = $item;
                } elseif (is_array($item)) {
                    $parts[] = (string) ($item['text'] ?? $item['words'] ?? $item['line'] ?? '');
                }
            }
        }

        return trim(implode(' ', array_filter($parts)));
    }

    /**
     * Titik awal/akhir + waypoint gerak per karakter (persen kanvas 0–100).
     *
     * @param  array<string,mixed>  $rc
     * @param  array<string,mixed>  $posIn
     * @return array{start:array<string,mixed>,end:array<string,mixed>,path:array<int,array<string,mixed>>}
     */
    private function motionProfile(array $rc, array $posIn, float $x, float $y, string $posture, string $expression, bool $walking, string $anchorStart = '', string $anchorEnd = ''): array
    {
        $clamp = fn (float $v, float $min, float $max): float => max($min, min($max, $v));
        $kfIn = is_array($rc['keyframes'] ?? null) ? $rc['keyframes'] : [];
        $startIn = is_array($kfIn['start'] ?? null) ? $kfIn['start'] : (is_array($rc['start'] ?? null) ? $rc['start'] : []);
        $endIn = is_array($kfIn['end'] ?? null) ? $kfIn['end'] : (is_array($rc['end'] ?? null) ? $rc['end'] : []);

        $rawPath = [];
        foreach ((array) ($rc['motion_path'] ?? []) as $wp) {
            if (! is_array($wp)) {
                continue;
            }
            if (array_is_list($wp)) {
                if (count($wp) < 2 || ! is_numeric($wp[0]) || ! is_numeric($wp[1])) {
                    continue;
                }
                $wp = ['x' => (float) $wp[0], 'y' => (float) $wp[1], 't' => isset($wp[2]) && is_numeric($wp[2]) ? (float) $wp[2] : null];
            }
            if (! is_numeric($wp['x'] ?? null) || ! is_numeric($wp['y'] ?? null)) {
                continue;
            }
            $rawPath[] = [
                't' => isset($wp['t']) && is_numeric($wp['t']) ? $clamp((float) $wp['t'], 0, 1) : null,
                'x' => $clamp((float) $wp['x'], 0, 100),
                'y' => $clamp((float) $wp['y'], 0, 100),
                'scale' => isset($wp['scale']) && is_numeric($wp['scale']) ? $clamp((float) $wp['scale'], 0.4, 1.8) : null,
                'action' => isset($wp['action']) && is_string($wp['action']) ? trim($wp['action']) : '',
            ];
        }

        $direction = '';
        $dirText = strtolower(implode(' ', array_filter([
            is_string($rc['facing'] ?? null) ? $rc['facing'] : '',
            is_string($rc['direction'] ?? null) ? $rc['direction'] : '',
            is_string($posIn['target'] ?? null) ? $posIn['target'] : '',
        ])));
        if (preg_match('/(^|[_\s-])(kanan|right|east)([_\s-]|$)/u', $dirText)) {
            $direction = 'right';
        } elseif (preg_match('/(^|[_\s-])(kiri|left|west)([_\s-]|$)/u', $dirText)) {
            $direction = 'left';
        }
        if ($direction === '') {
            $direction = $walking ? ($x <= 50 ? 'right' : 'left') : 'front';
        }
        if ($walking) {
            $sign = $direction === 'left' ? -1.0 : 1.0;
            $defSx = $clamp($x - $sign * 16.0, 8, 92);
            $defEx = $clamp($x + $sign * 16.0, 8, 92);
        } else {
            $defSx = $x;
            $defEx = $x;
        }
        $first = $rawPath[0] ?? [];
        $last = $rawPath[count($rawPath) - 1] ?? [];
        $sx = is_numeric($startIn['x'] ?? null) ? $clamp((float) $startIn['x'], 0, 100) : (isset($first['x']) ? $first['x'] : $defSx);
        $sy = is_numeric($startIn['y'] ?? null) ? $clamp((float) $startIn['y'], 0, 100) : (isset($first['y']) ? $first['y'] : $y);
        $ex = is_numeric($endIn['x'] ?? null) ? $clamp((float) $endIn['x'], 0, 100) : (isset($last['x']) ? $last['x'] : $defEx);
        $ey = is_numeric($endIn['y'] ?? null) ? $clamp((float) $endIn['y'], 0, 100) : (isset($last['y']) ? $last['y'] : $y);
        $startScale = is_numeric($startIn['scale'] ?? null) ? $clamp((float) $startIn['scale'], 0.4, 1.8) : (isset($first['scale']) && is_numeric($first['scale']) ? $clamp((float) $first['scale'], 0.4, 1.8) : 1.0);
        $endScale = is_numeric($endIn['scale'] ?? null) ? $clamp((float) $endIn['scale'], 0.4, 1.8) : (isset($last['scale']) && is_numeric($last['scale']) ? $clamp((float) $last['scale'], 0.4, 1.8) : 1.0);
        $facingDefault = $ex > $sx + 0.5 ? 'right' : ($ex < $sx - 0.5 ? 'left' : ($direction !== 'front' ? $direction : 'front'));
        $startFacing = trim((string) ($startIn['facing'] ?? $startIn['direction'] ?? '')) ?: $facingDefault;
        $endFacing = trim((string) ($endIn['facing'] ?? $endIn['direction'] ?? '')) ?: $facingDefault;
        $startZone = trim((string) ($startIn['zone'] ?? '')) ?: ($anchorStart !== '' ? $anchorStart : null);
        $endZone = trim((string) ($endIn['zone'] ?? '')) ?: ($anchorEnd !== '' ? $anchorEnd : null);

        $start = [
            'x' => round($sx, 1), 'y' => round($sy, 1),
            'posture' => trim((string) ($startIn['posture'] ?? '')) ?: $posture,
            'facing' => $startFacing,
            'expression' => trim((string) ($startIn['expression'] ?? '')) ?: $expression,
            'scale' => round($startScale, 2),
            'zone' => $startZone,
        ];
        $end = [
            'x' => round($ex, 1), 'y' => round($ey, 1),
            'posture' => trim((string) ($endIn['posture'] ?? '')) ?: $posture,
            'facing' => $endFacing,
            'expression' => trim((string) ($endIn['expression'] ?? '')) ?: $expression,
            'scale' => round($endScale, 2),
            'zone' => $endZone,
        ];

        if ($rawPath !== [] && count($rawPath) >= 2) {
            foreach ($rawPath as $k => &$pt) {
                if ($pt['t'] === null) {
                    $pt['t'] = $k / max(1, count($rawPath) - 1);
                }
            }
            unset($pt);
            usort($rawPath, fn ($a, $b) => $a['t'] <=> $b['t']);
            $rawPath[0]['t'] = 0.0;
            $rawPath[0]['x'] = $start['x'];
            $rawPath[0]['y'] = $start['y'];
            if (! is_numeric($startIn['scale'] ?? null) && $rawPath[0]['scale'] !== null) {
                $start['scale'] = round($rawPath[0]['scale'], 2);
            }
            $rawPath[0]['scale'] = $start['scale'];
            $lastIdx = count($rawPath) - 1;
            $rawPath[$lastIdx]['t'] = 1.0;
            $rawPath[$lastIdx]['x'] = $end['x'];
            $rawPath[$lastIdx]['y'] = $end['y'];
            if (! is_numeric($endIn['scale'] ?? null) && $rawPath[$lastIdx]['scale'] !== null) {
                $end['scale'] = round($rawPath[$lastIdx]['scale'], 2);
            }
            $rawPath[$lastIdx]['scale'] = $end['scale'];
            $path = [];
            foreach ($rawPath as $p) {
                $row = [
                    't' => round((float) $p['t'], 3),
                    'x' => round((float) $p['x'], 1),
                    'y' => round((float) $p['y'], 1),
                    'scale' => round((float) ($p['scale'] ?? 1.0), 2),
                ];
                if (($p['action'] ?? '') !== '') {
                    $row['action'] = (string) $p['action'];
                }
                $path[] = $row;
            }
        } elseif (abs($start['x'] - $end['x']) < 0.5 && abs($start['y'] - $end['y']) < 0.5 && abs($start['scale'] - $end['scale']) < 0.01) {
            $path = [
                ['t' => 0.0, 'x' => $start['x'], 'y' => $start['y'], 'scale' => $start['scale']],
                ['t' => 1.0, 'x' => $end['x'], 'y' => $end['y'], 'scale' => $end['scale']],
            ];
        } else {
            $path = [
                ['t' => 0.0, 'x' => $start['x'], 'y' => $start['y'], 'scale' => $start['scale']],
                ['t' => 0.5, 'x' => round($x, 1), 'y' => round($y, 1), 'scale' => round(($start['scale'] + $end['scale']) / 2, 2)],
                ['t' => 1.0, 'x' => $end['x'], 'y' => $end['y'], 'scale' => $end['scale']],
            ];
        }

        return ['start' => $start, 'end' => $end, 'path' => $path];
    }

    /** @return array<int,string> */
    private function normalizeSecondaryList(mixed $in, array $defaults): array
    {
        $raw = [];
        if (is_string($in)) {
            $raw = preg_split('/[\s,;]+/', $in) ?: [];
        } elseif (is_array($in)) {
            $raw = $in;
        }
        $out = [];
        foreach ($raw as $item) {
            if (! is_string($item)) {
                continue;
            }
            $token = Str::slug(trim($item), '_');
            if ($token === '') {
                continue;
            }
            if (in_array($token, ['blink_and_breathe', 'breathe_and_blink', 'blink_breathe'], true)) {
                foreach (['breathe', 'blink'] as $expanded) {
                    if (! in_array($expanded, $out, true)) {
                        $out[] = $expanded;
                    }
                }
            } elseif (! in_array($token, $out, true)) {
                $out[] = $token;
            }
            if (count($out) >= 10) {
                break;
            }
        }

        return $out !== [] ? $out : array_values(array_unique(array_slice($defaults, 0, 8)));
    }

    /** @return array<int,string> */
    private function defaultSecondary(bool $cat, bool $walking, bool $sitting, bool $hasDialogue): array
    {
        if ($walking) {
            $sec = ['step_bounce', 'arm_swing', 'body_sway', 'head_bob'];
        } elseif ($sitting) {
            $sec = ['breathe', 'head_turn', 'blink'];
        } else {
            $sec = ['breathe', 'body_sway', 'blink'];
        }
        if ($cat) {
            $sec = array_merge($sec, ['tail_flick', 'ear_twitch', 'bell_swing']);
        }
        if ($hasDialogue) {
            $sec[] = 'talk_bob';
        }

        return array_values(array_unique($sec));
    }

    /** @return array<string,array{x:float,y:float,type:string,scale?:float}> */
    private function normalizeZones(mixed $in): array
    {
        $zones = [];
        if (! is_array($in)) {
            return $zones;
        }
        foreach ($in as $key => $zone) {
            if (! is_array($zone)) {
                continue;
            }
            $name = Str::slug((string) $key, '_');
            if ($name === '' || ! is_numeric($zone['x'] ?? null) || ! is_numeric($zone['y'] ?? null)) {
                continue;
            }
            $row = [
                'x' => round(max(0.0, min(100.0, (float) $zone['x'])), 1),
                'y' => round(max(0.0, min(100.0, (float) $zone['y'])), 1),
                'type' => trim((string) ($zone['type'] ?? 'zone')) ?: 'zone',
            ];
            if (is_numeric($zone['scale'] ?? null)) {
                $row['scale'] = round(max(0.4, min(1.8, (float) $zone['scale'])), 2);
            }
            $zones[$name] = $row;
        }

        return $zones;
    }

    /** @return array<int,array<string,mixed>> */
    private function normalizePaths(mixed $in): array
    {
        $paths = [];
        if (! is_array($in)) {
            return $paths;
        }
        foreach ($in as $pIdx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $pts = [];
            $hasT = false;
            foreach ((array) ($row['points'] ?? []) as $pt) {
                if (! is_array($pt) || ! is_numeric($pt['x'] ?? null) || ! is_numeric($pt['y'] ?? null)) {
                    continue;
                }
                $tVal = isset($pt['t']) && is_numeric($pt['t']) ? round(max(0.0, min(1.0, (float) $pt['t'])), 3) : null;
                if ($tVal !== null) {
                    $hasT = true;
                }
                $ptRow = [
                    't' => $tVal,
                    'x' => round(max(0.0, min(100.0, (float) $pt['x'])), 1),
                    'y' => round(max(0.0, min(100.0, (float) $pt['y'])), 1),
                    'scale' => is_numeric($pt['scale'] ?? null) ? round(max(0.4, min(1.8, (float) $pt['scale'])), 2) : 1.0,
                ];
                if (isset($pt['action']) && is_string($pt['action']) && trim($pt['action']) !== '') {
                    $ptRow['action'] = trim($pt['action']);
                }
                $pts[] = $ptRow;
            }
            if (count($pts) < 2) {
                continue;
            }
            $count = count($pts);
            if (! $hasT) {
                foreach ($pts as $k => &$p) {
                    $p['t'] = round($k / max(1, $count - 1), 3);
                }
                unset($p);
            } else {
                foreach ($pts as $k => &$p) {
                    if ($p['t'] === null) {
                        $p['t'] = round($k / max(1, $count - 1), 3);
                    }
                }
                unset($p);
                usort($pts, fn ($a, $b) => $a['t'] <=> $b['t']);
            }
            $pts[0]['t'] = 0.0;
            $pts[count($pts) - 1]['t'] = 1.0;
            $pid = Str::slug((string) ($row['path_id'] ?? ('path_'.($pIdx + 1))), '_');
            $pathRow = [
                'path_id' => $pid !== '' ? $pid : 'path_'.($pIdx + 1),
                'curve' => trim((string) ($row['curve'] ?? 'smooth_ease_in_out')) ?: 'smooth_ease_in_out',
                'points' => $pts,
            ];
            if (isset($row['character']) && is_string($row['character']) && trim($row['character']) !== '') {
                $pathRow['character'] = Str::slug($row['character'], '_');
            }
            $paths[] = $pathRow;
        }

        return $paths;
    }

    /** @param array<int,array<string,mixed>> $paths */
    private function matchPathForCharacter(array $paths, string $slug, bool $walking, bool $isFirstCharacter): ?array
    {
        $firstToken = explode('_', $slug)[0] ?? $slug;
        foreach ($paths as $path) {
            $pid = strtolower((string) ($path['path_id'] ?? ''));
            if (($path['character'] ?? '') === $slug || str_contains($pid, $slug) || ($firstToken !== '' && preg_match('/(^|_)'.preg_quote($firstToken, '/').'($|_)/', $pid))) {
                return $path;
            }
        }
        if ($walking && $isFirstCharacter && count($paths) === 1) {
            return $paths[0];
        }

        return null;
    }

    /** @param array<int,array<string,mixed>> $points @return array<string,mixed> */
    private function pathMidPoint(array $points): array
    {
        if ($points === []) {
            return ['x' => 50.0, 'y' => 85.0];
        }
        $best = $points[0];
        $bestDist = 10.0;
        foreach ($points as $pt) {
            $d = abs((float) ($pt['t'] ?? 0) - 0.5);
            if ($d < $bestDist) {
                $bestDist = $d;
                $best = $pt;
            }
        }

        return $best;
    }

    /** @param array<string,array<string,mixed>> $zones */
    private function nearestZone(array $zones, array $point): ?string
    {
        $best = null;
        $bestDist = PHP_FLOAT_MAX;
        foreach ($zones as $name => $zone) {
            $dx = (float) $zone['x'] - (float) ($point['x'] ?? 50);
            $dy = (float) $zone['y'] - (float) ($point['y'] ?? 85);
            $d = $dx * $dx + $dy * $dy;
            if ($d < $bestDist) {
                $bestDist = $d;
                $best = (string) $name;
            }
        }

        return $best;
    }

    /** @param array<string,mixed> $voice */
    private function canonicalVoiceProfile(array $voice, string $slug): array
    {
        $isCat = $slug === 'kasbon';

        return [
            'voice_id' => (string) ($voice['voice_id'] ?? $slug.'_vo_fixed'),
            'locked' => true,
            'style' => (string) ($voice['style'] ?? ($isCat ? 'cat_sfx_and_expressive_cues' : 'natural_indonesian_comedy')),
            'provider' => (string) ($voice['provider'] ?? ($isCat ? 'studio' : 'elevenlabs')),
            'type' => (string) ($voice['type'] ?? ($isCat ? 'sfx' : 'tts')),
            'eleven_voice_id' => $voice['eleven_voice_id'] ?? null,
            'voice_name' => $voice['voice_name'] ?? null,
            'model_id' => $voice['model_id'] ?? null,
            'settings' => is_array($voice['settings'] ?? null) ? $voice['settings'] : [],
            'sounds' => is_array($voice['sounds'] ?? null) ? $voice['sounds'] : [],
            'local_voice' => $voice['local_voice'] ?? null,
        ];
    }

    private function normalizeArchetypeName(string $value): string
    {
        $slug = Str::slug(strtolower(trim($value)), '_');

        return $slug !== '' ? $slug : 'gang';
    }

    private function archetypeFromText(string $text): string
    {
        $t = strtolower($text);
        if (preg_match('/dalam_warung|interior_warung|kedai_dalam|warung_interior/', $t)) {
            return 'dalam_warung';
        }
        if (preg_match('/dalam_rumah|interior_home|ruang_tamu|kamar|dapur\b/', $t)) {
            return 'dalam_rumah';
        }
        if (preg_match('/pos_ronda|pos_kamtibmas|pos\b|ronda/', $t)) {
            return 'pos_ronda';
        }
        if (preg_match('/halaman|yard|terrace|porch|home_yard/', $t)) {
            return 'halaman';
        }
        if (preg_match('/warung|stall|kedai|kantin|meja|table/', $t) && ! preg_match('/gang|street|alley/', $t)) {
            return 'warung';
        }
        if (preg_match('/gang_samping|gang|street|alley|jalan|road|corner|pojok/', $t)) {
            return 'gang';
        }
        if (preg_match('/warung|stall|kedai|meja|table/', $t)) {
            return 'warung';
        }

        return 'gang';
    }

    private function baseArchetypeFor(string $archetype): string
    {
        $a = strtolower($archetype);
        if (preg_match('/halaman|yard|terrace|porch|dalam_rumah|interior_home|ruang|kamar|dapur|pos_ronda|ronda/', $a)) {
            return 'halaman';
        }
        if (preg_match('/warung|kedai|stall|kantin/', $a)) {
            return 'warung';
        }

        return 'gang';
    }

    private function detectTimeOfDay(string $text): string
    {
        $t = strtolower($text);
        if (preg_match('/malam|night|gelap|senja_akhir/', $t)) {
            return 'night';
        }
        if (preg_match('/sore|sunset|evening|senja|maghrib|golden_hour/', $t)) {
            return 'sunset_evening';
        }
        if (preg_match('/pagi|morning|fajar|sunrise/', $t)) {
            return 'morning_golden_light';
        }

        return 'daytime';
    }

    private function slugLocationId(string $value): string
    {
        $slug = Str::slug(strtolower(trim($value)), '_');
        if ($slug === '') {
            $slug = 'lokasi_'.substr(md5($value), 0, 6);
        }

        return mb_substr($slug, 0, 80);
    }

    private function safeSvgRel(string $provided, string $fallback): string
    {
        $rel = ltrim(str_replace('\\', '/', trim($provided)), '/');
        if ($rel === '' || ! str_starts_with($rel, 'nonu/') || str_contains($rel, '..') || ! str_ends_with(strtolower($rel), '.svg')) {
            return $fallback;
        }

        return $rel;
    }

    /** @param array<int,mixed> $layersIn @return array<int,array{id:string,desc:string,visible:bool}> */
    private function normalizeSvgLayers(mixed $layersIn, string $archetype): array
    {
        $out = [];
        foreach ((array) $layersIn as $layer) {
            if (! is_array($layer)) {
                continue;
            }
            $id = trim(strtolower((string) ($layer['id'] ?? '')));
            $id = preg_replace('/[^a-z0-9\-_]/', '', $id) ?? '';
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'desc' => trim((string) ($layer['desc'] ?? $layer['description'] ?? '')) ?: $id,
                'visible' => (bool) ($layer['visible'] ?? true),
            ];
        }
        if ($out !== []) {
            return $out;
        }
        $interior = (bool) preg_match('/dalam|interior|indoor/', $archetype);

        return [
            ['id' => 'bg-far', 'desc' => $interior ? 'Dinding, jendela, pintu, dan kedalaman ruang' : 'Rumah warga, atap, pagar, dan cahaya berlapis kedalaman', 'visible' => true],
            ['id' => 'bg-mid', 'desc' => $interior ? 'Lantai, meja/kursi utama, rak, dan zona interaksi' : 'Jalur/area tengah, batas ruang, dan transisi menuju area interaksi', 'visible' => true],
            ['id' => 'props-detail', 'desc' => 'Properti spesifik scene dan penyesuaian karakter (character_fit)', 'visible' => true],
            ['id' => 'motion-paths', 'desc' => 'Jalur gerak karakter dan lintasan kamera', 'visible' => false],
            ['id' => 'anchors', 'desc' => 'Titik koordinat gerak, duduk, berdiri, dan posisi maskot', 'visible' => false],
        ];
    }

    /** @param array<int,array<string,mixed>> $characters */
    private function defaultCharacterFit(string $label, array $characters, string $archetype): string
    {
        $names = implode(', ', array_map(fn ($c) => $c['name'], $characters));
        $sitting = array_filter($characters, fn ($c) => $this->isSittingPosture((string) $c['posture']));
        $bits = [];
        if ($sitting !== []) {
            $bits[] = 'area duduk/titik tumpu yang jelas untuk '.implode(', ', array_map(fn ($c) => $c['name'], $sitting));
        }
        $bits[] = 'ruang gerak & jalur interaksi untuk '.$names;
        $bits[] = 'properti pendukung khas '.$label.' yang selaras dengan '.$archetype;

        return 'Tata letak '.$label.' disesuaikan: '.implode('; ', $bits).'.';
    }

    /** @param array<int,array<string,mixed>> $characters @param array<string,array<string,mixed>> $zones */
    private function defaultDenahSummary(string $label, string $locationId, array $characters, array $zones, string $archetype): string
    {
        if ($zones !== []) {
            $zoneText = implode('; ', array_map(fn ($name, $z) => sprintf('%s (x%d,y%d,%s)', $name, (int) round($z['x']), (int) round($z['y']), $z['type']), array_keys($zones), array_values($zones)));
            $charText = implode('; ', array_map(fn ($c) => sprintf('%s di %s/%s', $c['name'], $c['anchor_start'] ?? $c['position']['x'].'%', $c['anchor_end'] ?? $c['position']['y'].'%'), $characters));

            return $label.' ('.$locationId.', '.$archetype.'): zona '.$zoneText.'; karakter '.$charText.'.';
        }
        $charText = implode('; ', array_map(fn ($c) => sprintf('%s di x%d/y%d (%s)', $c['name'], (int) round((float) $c['position']['x']), (int) round((float) $c['position']['y']), $c['posture']), $characters));

        return $label.' ('.$locationId.', '.$archetype.'): '.$charText.'.';
    }

    /**
     * @param  array<string,mixed>  $in
     * @param  array<string,mixed>  $camera
     * @return array{camera_angle:string,lighting_mood:string,new_visual_idea:string}
     */
    private function normalizeFreshTwist(array $in, string $archetype, string $timeOfDay, int $idx, array $camera, string $label): array
    {
        $camAngles = [
            'wide_to_medium_tracking_with_depth_parallax',
            'medium_two_shot_eye_level',
            'close_reaction_with_soft_push_in',
            'three_quarter_low_to_eye_level_with_depth_parallax',
            'medium_wide_follow_with_layered_depth',
            'medium_close_punchline_with_gentle_push_in',
        ];
        $cameraAngle = trim((string) ($in['camera_angle'] ?? ''));
        if ($cameraAngle === '') {
            $cameraAngle = $camAngles[$idx % count($camAngles)];
        }
        $lighting = trim((string) ($in['lighting_mood'] ?? ''));
        if ($lighting === '') {
            $lighting = match (true) {
                str_contains($timeOfDay, 'night') => 'warm_lantern_glow_with_cool_night_contrast',
                str_contains($timeOfDay, 'sunset') || str_contains($timeOfDay, 'evening') => 'golden_sunset_rim_light_with_soft_shadows',
                str_contains($timeOfDay, 'morning') => 'warm_morning_sun_with_dappled_leaf_shadows',
                default => 'bright_daylight_with_soft_depth_shadows',
            };
        }
        $ideas = [
            'Bayangan daun dan tirai bergerak pelan di lantai/jalan sebagai penanda waktu dan kedalaman ruang tanpa teks.',
            'Lapisan parallax latar depan-tengah-belakang bergeser halus mengikuti langkah dan arah pandang karakter.',
            'Cahaya hangat menyorot area interaksi; properti kecil bergetar/miring halus saat karakter bergerak.',
            'Sudut kamera sedikit lebih rendah memperkuat kedalaman ruang dan membuat gerak tubuh karakter lebih terbaca.',
            'Bidikan lebih dekat ke reaksi wajah dan tangan saat momen penting, lalu melebar mengikuti arah gerak.',
            'Komposisi asimetris dengan area duduk dan jalur gerak yang jelas agar alur mata mengikuti aksi.',
        ];
        $idea = trim((string) ($in['new_visual_idea'] ?? ''));
        if ($idea === '') {
            $idea = $ideas[$idx % count($ideas)];
        }

        return ['camera_angle' => $cameraAngle, 'lighting_mood' => $lighting, 'new_visual_idea' => $idea];
    }

    /**
     * Ubah JSON episode menjadi rencana internal yang dipakai pipeline Kriukarta.
     *
     * @param  array<string,mixed>  $episode
     * @return array{plan:array<string,mixed>,scenes:array<int,array<string,mixed>>}
     */
    public function toPlan(array $episode): array
    {
        $index = $this->characterIndex();
        $allowFxText = (bool) ($episode['master_bible']['text_policy']['allow_fx_text'] ?? false);
        $planScenes = [];
        $sum = 0.0;
        foreach ($episode['scenes'] as $i => $scene) {
            $converted = $this->sceneToPlan($scene, $i, $index, $allowFxText);
            $planScenes[] = $converted;
            $sum += (float) $converted['duration_sec'];
        }
        $ratio = in_array($episode['aspect_ratio'] ?? '9:16', ['16:9', '9:16', '1:1'], true) ? (string) $episode['aspect_ratio'] : '9:16';
        $plan = [
            'title' => (string) ($episode['title'] ?? 'Episode Kriukarta'),
            'concept' => (string) ($episode['tagline'] ?? ''),
            'logline' => (string) ($episode['tagline'] ?? ''),
            'source' => 'episode-json', 'style' => (string) ($episode['master_bible']['style'] ?? config('kriukarta.style')), 'slogan' => (string) ($episode['tagline'] ?? config('kriukarta.slogan')),
            'duration_sec' => (int) round($sum), 'ratio' => $ratio, 'scenes' => $planScenes,
            'master_bible' => $episode['master_bible'] ?? $this->bible->master(),
            'locks_and_generation_rules' => $episode['locks_and_generation_rules'] ?? [],
        ];

        return ['plan' => $plan, 'scenes' => $planScenes];
    }

    /**
     * @param  array<string,mixed>  $scene
     * @param  array<string,array<string,mixed>>  $index
     * @return array<string,mixed>
     */
    private function sceneToPlan(array $scene, int $idx, array $index, bool $allowFxText = false): array
    {
        $cast = [];
        $blocking = [];
        $bySlug = [];
        $motionText = [];
        $motionPaths = [];
        $keyframes = [];
        $secondaries = [];
        $expressions = [];
        $expressionTransitions = [];
        $propActions = [];
        $flipMap = [];
        foreach ($scene['characters'] as $ch) {
            $name = (string) $ch['name'];
            $cast[] = $name;
            $bySlug[$ch['id']] = $name;
            $x = (float) ($ch['position']['x'] ?? 50) / 100.0;
            $y = (float) ($ch['position']['y'] ?? 85) / 100.0;
            $poseText = strtolower((string) ($ch['posture'] ?? 'standing'));
            $pose = preg_match('/sit|duduk|sitting|seated/', $poseText) ? 'duduk' : 'berdiri';
            $blocking[] = [
                'name' => $name,
                'posisi' => $x < 0.36 ? 'kiri' : ($x > 0.64 ? 'kanan' : 'tengah'),
                'pose' => $pose, 'x' => round($x, 3), 'y' => round($y, 3),
            ];
            $motionText[] = is_array($ch['motion'] ?? null) ? (string) ($ch['motion']['primary'] ?? '') : (string) ($ch['motion'] ?? '');
            $path = [];
            foreach ((array) ($ch['motion_path'] ?? []) as $wp) {
                if (! is_array($wp)) {
                    continue;
                }
                $row = [
                    't' => round(max(0.0, min(1.0, (float) ($wp['t'] ?? 0))), 3),
                    'x' => round(max(0.0, min(1.0, ((float) ($wp['x'] ?? $ch['position']['x'] ?? 50)) / 100.0)), 4),
                    'y' => round(max(0.0, min(1.0, ((float) ($wp['y'] ?? $ch['position']['y'] ?? 85)) / 100.0)), 4),
                    'scale' => round(max(0.4, min(1.8, (float) ($wp['scale'] ?? 1.0))), 3),
                ];
                if (isset($wp['action']) && is_string($wp['action']) && $wp['action'] !== '') {
                    $row['action'] = $wp['action'];
                }
                $path[] = $row;
            }
            if ($path !== []) {
                $motionPaths[$name] = $path;
            }
            if (is_array($ch['keyframes'] ?? null)) {
                $keyframes[$name] = $ch['keyframes'];
            }
            $secondaries[$name] = array_values(array_map('strval', (array) ($ch['secondary_motion'] ?? [])));
            $expressions[$name] = (string) ($ch['expression'] ?? 'focused_rushed');
            $expressionTransitions[$name] = is_array($ch['expression_transition'] ?? null) ? $ch['expression_transition'] : null;
            $propActions[$name] = is_array($ch['motion'] ?? null) ? ($ch['motion']['prop_action'] ?? null) : null;
            $endFacing = strtolower((string) ($ch['keyframes']['end']['facing'] ?? ''));
            $flipMap[$name] = $endFacing === 'left';
        }
        $cast = array_values(array_unique($cast));
        $lines = $this->linesForScene($scene, $bySlug, $index);
        $archetype = (string) ($scene['denah']['setting'] ?? $scene['location_system']['archetype'] ?? 'gang');
        $setting = $this->baseArchetypeFor($archetype);
        $purpose = (string) ($scene['purpose'] ?? '');
        $visual = (string) ($scene['prompts']['visual_render_prompt'] ?? $scene['prompts']['visual_prompt'] ?? '');
        $envJson = json_encode($scene['environment'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        $layoutText = strtolower(implode(' ', [
            (string) ($scene['layout']['location'] ?? ''), (string) ($scene['layout']['type'] ?? ''),
            (string) ($archetype),
            implode(' ', array_map('strval', (array) ($scene['environment']['street_and_houses'] ?? []))),
        ]));
        $tableIntent = preg_match('/\b(di meja|at the table|at table|behind the table|table setting|meja makan|meja warung|duduk.{0,20}meja|seated.{0,20}table|warung_table|table_warung)\b/iu', $purpose.' '.$visual.' '.$layoutText.' '.$envJson);
        $props = array_values(array_unique(array_filter(array_map(
            fn ($p) => is_string($p) ? mb_strtolower(trim($p)) : '',
            array_merge((array) ($scene['props'] ?? []), $tableIntent ? ['meja'] : [])
        ))));
        $extraSfx = $this->extraSfx($scene);
        $denahText = is_array($scene['denah'] ?? null) ? (string) ($scene['denah']['summary'] ?? '') : (string) ($scene['denah'] ?? '');
        if ($denahText === '') {
            $positions = collect($blocking)->map(fn ($b) => sprintf('%s x%d y%d %s', $b['name'], (int) round($b['x'] * 100), (int) round($b['y'] * 100), $b['pose']))->implode('; ');
            $denahText = trim(($scene['layout']['location'] ?? '').' · '.$positions);
        }

        $envMotion = array_values(array_map('strval', (array) ($scene['environment']['secondary_motion'] ?? [])));
        $camText = strtolower((string) ($scene['layout']['camera']['motion'] ?? '').' '.(string) ($scene['layout']['camera']['shot'] ?? ''));
        $leadDir = null;
        foreach ($scene['characters'] as $ch) {
            $startX = (float) ($ch['keyframes']['start']['x'] ?? $ch['position']['x'] ?? 50);
            $endX = (float) ($ch['keyframes']['end']['x'] ?? $ch['position']['x'] ?? 50);
            if (abs($endX - $startX) > 2) {
                $leadDir = $endX > $startX ? 'right' : 'left';
                break;
            }
        }
        $strengthIn = $scene['layout']['camera']['parallax_strength'] ?? 'medium';
        $strength = is_numeric($strengthIn)
            ? max(0.004, min(0.06, (float) $strengthIn))
            : match (strtolower((string) $strengthIn)) {
                'low', 'kecil', 'rendah' => 0.012,
                'high', 'tinggi', 'strong' => 0.03,
                default => 0.02,
            };
        $parallaxEnabled = (bool) ($scene['layout']['camera']['parallax'] ?? true);
        if (! $parallaxEnabled) {
            $parallax = ['dir' => 'drift', 'strength' => 0.008];
        } elseif (preg_match('/push_in|zoom|dolly/', $camText)) {
            $parallax = ['dir' => 'push_in', 'strength' => $strength];
        } elseif ($leadDir === 'right' || preg_match('/track|follow|pan|forward/', $camText)) {
            $parallax = ['dir' => 'left', 'strength' => $strength];
        } elseif ($leadDir === 'left') {
            $parallax = ['dir' => 'right', 'strength' => $strength];
        } else {
            $parallax = ['dir' => 'drift', 'strength' => $strength * 0.7];
        }

        return [
            'title' => (string) ($scene['title'] ?? 'Scene '.($idx + 1)),
            'setting' => $setting,
            'archetype' => $archetype,
            'action' => trim($purpose.' '.implode(' ', array_filter($motionText))),
            'cast' => $cast,
            'lines' => $lines,
            'fx' => $allowFxText ? (string) ($scene['fx'] ?? '') : '',
            'duration_sec' => (float) ($scene['duration_sec'] ?? 7),
            'denah' => mb_substr($denahText, 0, 200),
            'denah_full' => $scene['denah'] ?? [],
            'location_system' => $scene['location_system'] ?? null,
            'props' => $props,
            'blocking' => $blocking,
            'extra_sfx' => $extraSfx,
            'scene_id' => $scene['scene_id'] ?? ($idx + 1),
            'status' => $scene['status'] ?? 'draft',
            'visual_prompt' => $visual,
            'motion_paths' => $motionPaths,
            'keyframes' => $keyframes,
            'secondary_motion' => $secondaries,
            'expressions' => $expressions,
            'expression_transitions' => $expressionTransitions,
            'prop_actions' => $propActions,
            'environment_motion' => $envMotion,
            'parallax' => $parallax,
            'flip_map' => $flipMap,
            'split_screen' => $scene['layout']['split_screen'] ?? ['enabled' => false],
            'camera' => $scene['layout']['camera'] ?? [],
            'audio' => $scene['audio'] ?? [],
            'beat' => $scene['beat_and_rhythm'] ?? [],
            'continuity' => $scene['continuity'] ?? [],
            'prompts' => $scene['prompts'] ?? [],
        ];
    }

    /**
     * @param  array<string,mixed>  $scene
     * @param  array<string,string>  $bySlug
     * @param  array<string,array<string,mixed>>  $index
     * @return array<int,array{speaker:string,words:string}>
     */
    private function linesForScene(array $scene, array $bySlug, array $index): array
    {
        $lines = [];
        $resolve = function (string $who) use ($bySlug, $index): ?string {
            $key = Str::slug($who, '_');
            if (isset($bySlug[$key])) {
                return $bySlug[$key];
            }
            $row = $index[$key] ?? $index[Str::slug($who)] ?? null;

            return $row ? (string) $row['name'] : null;
        };
        $add = function (string $speaker, string $words) use (&$lines): void {
            $words = trim(preg_replace('/\s+/u', ' ', $words) ?? '');
            $words = trim($words, " \t\n\r\0\x0B\"“”");
            if ($words === '') {
                return;
            }
            $pieces = preg_split('/(?<=[.!?…])\s+/u', $words) ?: [$words];
            $buf = '';
            foreach ($pieces as $piece) {
                $cand = trim($buf.' '.$piece);
                if ($buf !== '' && mb_strlen($cand) > 140) {
                    $lines[] = ['speaker' => $speaker, 'words' => mb_substr($buf, 0, 150)];
                    $buf = $piece;
                } else {
                    $buf = $cand;
                }
            }
            if ($buf !== '') {
                $lines[] = ['speaker' => $speaker, 'words' => mb_substr($buf, 0, 150)];
            }
        };
        foreach ($scene['characters'] as $ch) {
            $name = (string) $ch['name'];
            $dialogue = $ch['dialogue'] ?? null;
            if (is_string($dialogue)) {
                $add($name, $dialogue);
            } elseif (is_array($dialogue)) {
                if (array_key_exists('enabled', $dialogue) && $dialogue['enabled'] === false) {
                    continue;
                }
                if (array_key_exists('line', $dialogue) || array_key_exists('text', $dialogue) || array_key_exists('words', $dialogue)) {
                    $lineVal = $dialogue['line'] ?? $dialogue['text'] ?? $dialogue['words'] ?? '';
                    if (is_array($lineVal)) {
                        foreach ($lineVal as $item) {
                            if (is_string($item)) {
                                $add($name, $item);
                            } elseif (is_array($item)) {
                                $sp = $resolve((string) ($item['speaker'] ?? '')) ?? $name;
                                $add($sp, (string) ($item['text'] ?? $item['words'] ?? $item['line'] ?? ''));
                            }
                        }
                    } else {
                        $sp = $resolve((string) ($dialogue['speaker'] ?? '')) ?? $name;
                        $add($sp, (string) $lineVal);
                    }
                } else {
                    foreach ($dialogue as $item) {
                        if (is_string($item)) {
                            $add($name, $item);
                        } elseif (is_array($item)) {
                            $sp = $resolve((string) ($item['speaker'] ?? '')) ?? $name;
                            $add($sp, (string) ($item['text'] ?? $item['words'] ?? $item['line'] ?? ''));
                        }
                    }
                }
            }
        }
        $voiceover = $scene['audio']['voiceover'] ?? null;
        if (is_string($voiceover) && trim($voiceover) !== '' && $lines === []) {
            $first = (string) ($scene['characters'][0]['name'] ?? '');
            if ($first !== '') {
                $add($first, $voiceover);
            }
        } elseif (is_array($voiceover)) {
            $text = (string) ($voiceover['text'] ?? $voiceover['words'] ?? $voiceover['line'] ?? '');
            if ($text !== '') {
                $sp = $resolve((string) ($voiceover['speaker'] ?? '')) ?? (string) ($scene['characters'][0]['name'] ?? '');
                if ($sp !== '') {
                    $add($sp, $text);
                }
            }
        }

        return array_slice($lines, 0, 12);
    }

    private function settingForScene(array $scene): string
    {
        $loc = strtolower((string) ($scene['layout']['location'] ?? ''));
        $env = strtolower(json_encode($scene['environment'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        $text = $loc.' '.$env;
        if (preg_match('/halaman|yard|terrace|porch|halaman_rumah|rumah_warga/', $text) && ! preg_match('/gang|street|alley/', $loc)) {
            return 'halaman';
        }
        if (preg_match('/warung|stall|kedai|food_stall|table|meja/', $loc) && ! preg_match('/gang|street|alley|jalan/', $loc)) {
            return 'warung';
        }
        if (preg_match('/gang|street|alley|jalan|road|corner|pojok/', $text)) {
            return 'gang';
        }
        if (preg_match('/warung|stall|kedai|meja|table/', $text)) {
            return 'warung';
        }

        return 'gang';
    }

    /**
     * Terjemahkan audio.sfx / resolved_sound menjadi SFX pipeline.
     *
     * @param  array<string,mixed>  $scene
     * @return array<int,string>
     */
    private function extraSfx(array $scene): array
    {
        $sounds = [];
        $sfxRows = (array) ($scene['audio']['sfx'] ?? []);
        foreach ($sfxRows as $row) {
            if (is_array($row) && ! empty($row['resolved_sound']) && is_string($row['resolved_sound'])) {
                $sound = $row['resolved_sound'];
            } else {
                $sound = $this->audioDesigner->soundFor(is_array($row) || is_string($row) ? $row : '');
            }
            if ($sound !== null && ! in_array($sound, $sounds, true)) {
                $sounds[] = $sound;
            }
        }

        return array_slice($sounds, 0, 6);
    }

    /**
     * Ubah rencana inti hasil Qwen menjadi JSON episode format lengkap.
     * Karakter + suara mengikuti Master Bible; lokasi/denah/SVG, backsound, SFX,
     * ekspresi, dan gerak dibuat spesifik per scene.
     *
     * @param  array<string,mixed>  $plan
     * @param  array<string,mixed>  $meta
     * @return array<string,mixed>
     */
    public function fromPlan(array $plan, array $meta): array
    {
        $rows = collect($this->studio->catalog())->keyBy('name');
        $ratio = in_array($meta['aspect_ratio'] ?? '9:16', ['9:16', '16:9', '1:1'], true) ? (string) $meta['aspect_ratio'] : '9:16';
        $targetDuration = max(35, min(45, (int) round((float) ($meta['duration_sec'] ?? 40))));
        $planScenes = array_values((array) ($plan['scenes'] ?? []));
        $defaultDuration = $planScenes !== [] ? round($targetDuration / count($planScenes), 1) : 7.0;
        $episodeId = (string) ($meta['episode_id'] ?? ('kriukarta-ep'.date('ymd-His')));
        $bibleLocations = $this->bible->master()['locations'] ?? [];
        $scenes = [];
        foreach ($planScenes as $i => $scene) {
            $setting = in_array($scene['setting'] ?? '', ['warung', 'gang', 'halaman'], true) ? (string) $scene['setting'] : 'warung';
            $sceneTitle = (string) ($scene['title'] ?? 'Scene '.($i + 1));
            $walkingScene = false;
            $duration = max(5.0, min(8.0, (float) ($scene['duration_sec'] ?? $defaultDuration)));
            $action = trim((string) ($scene['action'] ?? ''));
            $cast = array_values(array_unique(array_map('strval', (array) ($scene['cast'] ?? []))));
            $lines = is_array($scene['lines'] ?? null) ? array_values($scene['lines']) : [];
            $text = $action.' '.implode(' ', array_column($lines, 'words'));
            $speakers = array_values(array_unique(array_column($lines, 'speaker')));
            $blockingPose = [];
            foreach ($cast as $name) {
                $pose = 'berdiri';
                $quoted = preg_quote($name, '/');
                if (preg_match('/\b'.$quoted.'\b[^.]{0,35}\b(?:duduk|sitting)\b|\b(?:duduk|sitting)\b[^.]{0,35}\b'.$quoted.'\b/iu', $text)) {
                    $pose = 'duduk';
                } elseif (str_contains(strtolower($name), 'kasbon') && preg_match('/makan|bakwan|piring|santap|nyam/iu', $text)) {
                    $pose = 'duduk';
                } elseif ($setting === 'warung' && in_array($name, array_slice($speakers, 0, 2), true) && preg_match('/meja|makan|minum|bayar|kasbon/iu', $text)) {
                    $pose = 'duduk';
                }
                if ($pose === 'duduk') {
                    $blockingPose[] = ['name' => $name, 'posisi' => '', 'pose' => 'duduk'];
                }
            }
            $props = (preg_match('/\bmeja\b/iu', $text) || ($setting === 'warung' && $blockingPose !== [])) ? ['meja'] : [];
            $layers = collect($this->studio->layout($cast, $ratio, $blockingPose, $props))->keyBy('name');
            $details = $this->choreography->enrich([
                'title' => (string) ($scene['title'] ?? 'Scene '.($i + 1)), 'setting' => $setting, 'action' => $action,
                'cast' => $cast, 'lines' => $lines, 'fx' => '', 'duration_sec' => $duration,
            ], $i)['details'] ?? [];
            $sfx = [];
            $sfxMap = ['call_split' => ['phone_call_ring', 'Nada telepon kiri-kanan', 'phone_call'], 'phone_buzz' => ['phone_vibrate', 'HP bergetar', 'phone_vibration'], 'eat' => ['bakwan_bite', 'Gigitan bakwan kriuk', 'bakwan_eating'], 'pay' => ['coin_payment', 'Koin pembayaran', 'coin_handover']];
            foreach ($details as $detail) {
                $t = (string) ($detail['type'] ?? '');
                if (isset($sfxMap[$t])) {
                    $sfx[$sfxMap[$t][0]] = ['id' => $sfxMap[$t][0], 'description' => $sfxMap[$t][1], 'sync_to' => $sfxMap[$t][2]];
                }
            }
            if (preg_match('/jalan|berlari|lari|jalan cepat|walk|jog/iu', $text)) {
                $sfx['brisk_footsteps'] = ['id' => 'brisk_footsteps', 'description' => 'Langkah kaki di jalan', 'sync_to' => 'walking_character'];
            }
            if (in_array('Kasbon', $cast, true) && ! isset($sfx['bakwan_bite'])) {
                $sfx['bell_on_turn'] = ['id' => 'bell_on_turn', 'description' => 'Gemerincing lonceng Kasbon saat menoleh', 'sync_to' => 'kasbon_head_turn'];
            }
            $timeOfDay = preg_match('/pagi|morning/iu', ($meta['title'] ?? '').' '.($plan['title'] ?? '')) ? 'morning_golden_light' : (preg_match('/malam|night/iu', (string) ($plan['title'] ?? '')) ? 'night' : 'daytime');
            $locLabel = (string) ($bibleLocations[$setting]['label'] ?? ucfirst($setting)).' · '.$sceneTitle;
            $locationId = $this->slugLocationId($setting.'_'.Str::slug($sceneTitle, '_').'_ep'.$i);
            $zones = [];
            $paths = [];
            $characters = [];
            $jebriLikeWalk = (bool) preg_match('/jalan|berlari|lari|walk|jog/iu', $action);
            $featured = [];
            foreach ($cast as $name) {
                $row = $rows->get($name);
                $layer = $layers->get($name);
                if (! $row || ! $layer) {
                    continue;
                }
                $slug = Str::slug($name, '_');
                $featured[] = $slug;
                $mine = array_values(array_filter($lines, fn ($l) => ($l['speaker'] ?? '') === $name));
                $lineText = $mine === [] ? null : implode(' ', array_map(fn ($l) => (string) ($l['words'] ?? ''), $mine));
                if ($layer['posture'] === 'duduk') {
                    $posture = in_array('meja', $props, true) ? 'sitting_at_table' : 'sitting_alert';
                } elseif ($jebriLikeWalk && $name === ($speakers[0] ?? $cast[0] ?? '')) {
                    $posture = 'light_jog';
                } else {
                    $posture = 'standing';
                }
                $px = round($layer['x'] * 100, 1);
                $py = round((1.0 - $layer['bottom']) * 100, 1);
                $walking = $posture === 'light_jog';
                if ($walking) {
                    $walkingScene = true;
                }
                $zoneStart = 'zone_start_'.$slug;
                $zoneEnd = 'zone_end_'.$slug;
                if ($walking) {
                    $dir = $px <= 50 ? 1 : -1;
                    $sx = round(max(8.0, min(92.0, $px - $dir * 16.0)), 1);
                    $ex = round(max(8.0, min(92.0, $px + $dir * 16.0)), 1);
                    $zones[$zoneStart] = ['x' => $sx, 'y' => $py, 'type' => 'entry_walk_jog'];
                    $zones[$zoneEnd] = ['x' => $ex, 'y' => $py, 'type' => 'approach_front'];
                    $paths[] = [
                        'path_id' => 'path_'.$slug,
                        'curve' => 'smooth_ease_out',
                        'points' => [
                            ['t' => 0.0, 'x' => $sx, 'y' => $py, 'scale' => 0.74, 'action' => 'enter_along_path'],
                            ['t' => 0.5, 'x' => $px, 'y' => $py, 'scale' => 0.88, 'action' => 'keep_moving_and_express'],
                            ['t' => 1.0, 'x' => $ex, 'y' => $py, 'scale' => 1.0, 'action' => 'arrive_at_interaction_point'],
                        ],
                    ];
                } else {
                    $zones[$zoneStart] = ['x' => $px, 'y' => $py, 'type' => $posture === 'standing' ? 'stand_interact' : ($slug === 'kasbon' ? 'sitting_alert' : 'sitting_spot')];
                    $zones[$zoneEnd] = $zones[$zoneStart];
                }
                $secondary = $walking
                    ? ['arm_swing', 'step_bounce', 'head_bob', 'body_sway', 'blink_and_breathe']
                    : ($posture !== 'standing'
                        ? ($slug === 'kasbon' ? ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe', 'blink'] : ['head_bob', 'breathe', 'body_sway', 'blink'])
                        : ['breathe', 'body_sway', 'head_turn', 'blink']);
                if ($lineText !== null && $slug !== 'kasbon') {
                    $secondary[] = 'talk_bob';
                }
                $characters[] = [
                    'id' => $slug,
                    'posture' => $posture,
                    'anchor_start' => $zoneStart,
                    'anchor_end' => $zoneEnd,
                    'expression' => '',
                    'motion' => [
                        'primary' => $walking ? 'light_jog_forward_along_path' : ($posture === 'standing' ? 'stand_and_react_with_gesture' : 'sit_and_react_with_gesture'),
                        'secondary' => array_values(array_unique($secondary)),
                        'prop_action' => $slug === 'jebri_kilat' ? 'hold_smartphone_and_glance' : null,
                    ],
                    'dialogue' => ['enabled' => $lineText !== null, 'line' => $lineText, 'lip_sync' => $lineText !== null && $slug !== 'kasbon'],
                ];
            }
            $scenes[] = [
                'scene_id' => $i + 1,
                'scene_number' => $i + 1,
                'title' => $sceneTitle,
                'purpose' => $action !== '' ? $action : $sceneTitle,
                'duration_sec' => round($duration, 1),
                'status' => 'draft',
                'continuity' => ['from_prev_scene' => null, 'to_next_scene' => ''],
                'beat_and_rhythm' => [
                    'trigger' => $action,
                    'anticipation_sec' => 0.4,
                    'anticipation' => 'Jeda singkat: tokoh melirik/menoleh atau mengubah ekspresi sebelum aksi utama.',
                    'main_action' => $action,
                    'follow_through_and_payoff' => 'Gerak melambat, ekspresi akhir menjadi titik sambung ke scene berikutnya.',
                    'micro_pause_sec' => 0.2,
                    'pacing' => $walkingScene ? 'brisk_flow' : ($i % 2 === 0 ? 'brisk_to_conversational' : 'conversational_to_payoff'),
                    'camera_variety_note' => 'Gunakan sudut/jarak kamera berbeda dari scene sebelumnya dengan parallax berlapis.',
                ],
                'location_system' => [
                    'mode' => 'create_new',
                    'archetype' => $setting,
                    'location_id' => $locationId,
                    'label' => $locLabel,
                    'space_type' => $setting.'_scene_'.($i + 1),
                    'character_fit' => ['featured_characters' => $featured, 'design_adaptation' => ''],
                    'svg_blueprint' => [
                        'svg_file' => 'nonu/kriukarta/svg/dynamic/'.$locationId.'.svg',
                        'generate_svg_if_missing' => true,
                        'viewBox' => '0 0 1080 1920',
                        'layout_style' => 'layered_zone_and_route_map',
                        'layers' => [],
                        'denah' => ['summary' => '', 'zones' => $zones, 'paths' => $paths],
                    ],
                    'fresh_design_twist' => [],
                ],
                'layout' => [
                    'type' => count($characters) >= 3 ? 'group_shot' : (count($characters) === 2 ? 'two_shot' : 'single_pov'),
                    'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                    'camera' => [
                        'shot' => $walkingScene ? 'wide_to_medium_tracking' : 'medium_two_shot',
                        'motion' => $setting === 'warung' ? 'slow_push_in_with_parallax' : 'track_along_path_with_subtle_parallax',
                        'parallax_strength' => ['low', 'medium', 'high'][$i % 3],
                        'no_text_overlays' => true,
                        'parallax' => true,
                    ],
                ],
                'environment' => [
                    'time_of_day' => $timeOfDay,
                    'street_and_houses' => $setting === 'warung' ? ['warung_bu_taktik', 'meja_dan_bangku', 'toples_kerupuk'] : ($setting === 'halaman' ? ['halaman_rumah', 'tanaman_pot'] : ['gang_celetuk', 'rumah_warga', 'tanaman_pot']),
                ],
                'props' => $props,
                'characters' => $characters,
                'audio' => [
                    'allow_new_backsound' => true, 'allow_new_sfx' => true,
                    'backsound' => ['mode' => 'generate_new', 'prompt_hint' => '', 'ducking_enabled' => true],
                    'ambience' => ['mode' => 'generate_new', 'prompt_hint' => ''],
                    'sfx' => array_values($sfx),
                    'voiceover' => null,
                    'lip_sync' => count($lines) > 0,
                ],
                'prompts' => [],
            ];
        }

        $episode = [
            'episode' => [
                'episode_number' => (int) preg_match('/(\d+)$/', $episodeId, $mm) ? (int) $mm[1] : 1,
                'episode_id' => $episodeId,
                'saga' => 'KRIUKARTA', 'brand' => 'NONU Studio',
                'title' => (string) ($meta['title'] ?? ($plan['title'] ?? 'Episode Kriukarta')),
                'tagline' => (string) config('kriukarta.slogan'),
                'genre' => 'komedi_kehidupan_sehari_hari',
                'aspect_ratio' => $ratio,
                'duration_plan_sec' => ['min_total' => 35, 'max_total' => 45, 'ideal_total' => $targetDuration, 'scene_range' => [5, 8]],
                'ideal_duration_sec' => $targetDuration,
                'visual_progression' => [
                    'initial_stage' => '2D_cartoon_motion_comic', 'target_stage' => '3D_stylized_cartoon',
                    'current_stage' => '2D_cartoon_motion_comic_to_3D_stylized_cartoon', 'anti_flat_style' => true,
                ],
                'cast_universe' => ['total_characters' => 15, 'core_characters' => ['jebri_kilat', 'nala_nalar', 'bu_taktik', 'cak_murdi', 'kasbon']],
                'locks_and_generation_rules' => [
                    'character_identity_locked' => true, 'character_voice_locked' => true, 'allow_new_characters' => false,
                    'allow_new_locations' => true, 'allow_character_fit_design' => true,
                    'allow_new_backsound' => true, 'allow_new_sfx' => true,
                    'text_overlays_for_action_or_emotion' => false, 'title_overlay_allowed' => 'opening_or_closing_only',
                ],
            ],
            'scenes' => $scenes,
        ];

        return $this->normalize($episode)['episode'];
    }

    /** @param array<string,mixed> $input */
    public function generateFromConcept(User $user, KriukartaEpisode $episode, array $input): void
    {
        $episode->update(['status' => 'generating', 'error' => null]);
        try {
            if ($this->studio->characters($user)->count() < 15 && (int) $this->studio->owner()?->id === (int) $user->id) {
                $this->studio->install();
            }
            $duration = max(35, min(45, (int) ($input['duration_sec'] ?? 40)));
            $plan = $this->director->generateCompact([
                'title' => (string) $input['title'], 'concept' => (string) $input['concept'],
                'duration_sec' => $duration, 'cast' => [],
            ]);
            $payload = $this->fromPlan($plan, [
                'title' => (string) $input['title'], 'episode_id' => $episode->episode_key,
                'aspect_ratio' => (string) ($input['aspect_ratio'] ?? '9:16'), 'duration_sec' => $duration,
            ]);
            $episode->update([
                'payload' => $payload, 'title' => $payload['title'], 'episode_key' => $payload['episode_id'], 'status' => 'ready', 'error' => null,
            ]);
        } catch (\Throwable $e) {
            $episode->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 240)]);
            throw $e;
        }
    }

    /**
     * Simpan episode (create/update) dan siapkan placeholder render.
     * Syarat: semua scene berstatus "locked" dan total durasi 35–45 dtk.
     *
     * @param  array<string,mixed>  $options
     */
    public function startRender(User $user, KriukartaEpisode $episode, array $options = []): VideoProject
    {
        if ($this->studio->characters($user)->count() < 15 && (int) $this->studio->owner()?->id === (int) $user->id) {
            $this->studio->install();
        }
        $normalized = $this->normalize((array) $episode->payload)['episode'];
        if (($normalized['scenes'] ?? []) === []) {
            throw ValidationException::withMessages(['scenes' => 'Episode belum memiliki scene. Tambahkan minimal 1 scene (scene 1 pembuka wajib punya karakter), isi lengkap, lalu kunci sebelum render.']);
        }
        $drafts = [];
        foreach ($normalized['scenes'] as $i => $scene) {
            if (($scene['status'] ?? 'draft') !== 'locked') {
                $drafts[] = 'Scene '.(int) ($scene['scene_id'] ?? ($i + 1));
            }
        }
        if ($drafts !== []) {
            throw ValidationException::withMessages(['scenes' => 'Kunci scene dulu (status "locked") sebelum render: '.implode(', ', $drafts).'.']);
        }
        $totalDuration = array_sum(array_map(fn ($s) => (float) $s['duration_sec'], $normalized['scenes']));
        if ($totalDuration < 5 || $totalDuration > 120) {
            throw ValidationException::withMessages(['scenes' => sprintf('Durasi total episode %.1f dtk di luar batas 5–120 dtk. Sesuaikan durasi/jumlah scene.', $totalDuration)]);
        }
        $episode->update(['payload' => $normalized, 'title' => $normalized['title'], 'episode_key' => $normalized['episode_id'], 'status' => 'processing', 'error' => null]);
        ['plan' => $plan] = $this->toPlan($normalized);
        $token = (string) Str::uuid();
        Cache::put('kriukarta:plan:'.$token, ['user_id' => $user->id, 'input' => [], 'plan' => $plan], Carbon::now()->addMinutes(120));
        $ratio = $plan['ratio'];
        $caption = in_array($options['caption'] ?? 'burned_and_srt', ['burned_and_srt', 'srt_only', 'none'], true) ? (string) ($options['caption'] ?? 'burned_and_srt') : 'burned_and_srt';
        $titleMode = ($options['title_mode'] ?? 'hook') === 'none' ? 'none' : 'hook';
        $key = 'kriukarta-ep-'.($options['idempotency_key'] ?? Str::uuid());
        $placeholder = VideoProject::query()->create([
            'user_id' => $user->id, 'title' => mb_substr($normalized['title'], 0, 120),
            'narrative_raw' => trim($normalized['tagline']."\n\n".implode("\n", array_column($plan['scenes'], 'action'))),
            'visual_style' => '2d_cartoon', 'status' => 'processing', 'stage' => 'storyboard', 'progress' => 1,
            'message' => 'Menyiapkan denah, ilustrasi & suara tiap scene dari JSON…',
            'options' => ['ratio' => $ratio, 'caption' => $caption, 'title_mode' => $titleMode, 'artwork' => ['images' => [], 'style' => '2d_cartoon']],
            'settings' => [], 'idempotency_key' => $key,
        ]);
        $input = [
            'title' => $normalized['title'], 'concept' => $normalized['tagline'], 'duration_sec' => max(10, min(120, (int) round($plan['duration_sec']))),
            'ratio' => $ratio, 'caption' => $caption, 'title_mode' => $titleMode, 'cast_ids' => [], 'plan_token' => $token, 'idempotency_key' => $key,
            'kriukarta_episode_id' => $episode->id,
        ];
        RunKriukartaConceptJob::dispatch($placeholder->id, $user->id, $input)->onQueue((string) config('animation.queue', 'animation'));
        $episode->update(['rendered_project_id' => $placeholder->id, 'status' => 'processing']);

        return $placeholder;
    }

    /**
     * Render preview satu scene (tanpa menunggu scene lain locked/durasi total).
     * Tidak mengubah rendered_project_id / status episode penuh.
     *
     * @param  array<string,mixed>  $options
     */
    public function startRenderPreview(User $user, KriukartaEpisode $episode, int $sceneIndex, array $options = []): VideoProject
    {
        if ($this->studio->characters($user)->count() < 15 && (int) $this->studio->owner()?->id === (int) $user->id) {
            $this->studio->install();
        }
        $normalized = $this->normalize((array) $episode->payload)['episode'];
        $scenes = array_values((array) ($normalized['scenes'] ?? []));
        if (! isset($scenes[$sceneIndex])) {
            throw ValidationException::withMessages(['scene_index' => 'Scene yang ingin dipreview tidak ditemukan.']);
        }
        $scene = $scenes[$sceneIndex];
        $sceneLabel = 'S'.(int) ($scene['scene_id'] ?? ($sceneIndex + 1));
        $previewTitle = mb_substr(trim($normalized['title'].' — Preview '.$sceneLabel.' '.($scene['title'] ?? 'Scene')), 0, 120);
        $previewRaw = $normalized;
        $previewRaw['title'] = $previewTitle;
        if (isset($previewRaw['episode']) && is_array($previewRaw['episode'])) {
            $previewRaw['episode']['title'] = $previewTitle;
        }
        $previewRaw['scenes'] = [$scene];
        $preview = $this->normalize($previewRaw)['episode'];
        ['plan' => $plan] = $this->toPlan($preview);
        $token = (string) Str::uuid();
        Cache::put('kriukarta:plan:'.$token, ['user_id' => $user->id, 'input' => [], 'plan' => $plan], Carbon::now()->addMinutes(120));
        $ratio = $plan['ratio'];
        $caption = in_array($options['caption'] ?? 'burned_and_srt', ['burned_and_srt', 'srt_only', 'none'], true) ? (string) ($options['caption'] ?? 'burned_and_srt') : 'burned_and_srt';
        $titleMode = ($options['title_mode'] ?? 'hook') === 'none' ? 'none' : 'hook';
        $key = 'kriukarta-preview-'.($options['idempotency_key'] ?? Str::uuid());
        $placeholder = VideoProject::query()->create([
            'user_id' => $user->id, 'title' => $previewTitle,
            'narrative_raw' => trim($preview['tagline']."\n\n".($scene['purpose'] ?? '')),
            'visual_style' => '2d_cartoon', 'status' => 'processing', 'stage' => 'storyboard', 'progress' => 1,
            'message' => 'Menyiapkan preview Scene '.($scene['scene_id'] ?? ($sceneIndex + 1)).' (denah → ilustrasi → suara → video)…',
            'options' => ['ratio' => $ratio, 'caption' => $caption, 'title_mode' => $titleMode, 'preview' => ['episode_id' => $episode->id, 'scene_index' => $sceneIndex, 'scene_id' => $scene['scene_id'] ?? ($sceneIndex + 1)], 'artwork' => ['images' => [], 'style' => '2d_cartoon']],
            'settings' => [], 'idempotency_key' => $key,
        ]);
        $input = [
            'title' => $previewTitle, 'concept' => $preview['tagline'], 'duration_sec' => max(5, min(120, (int) round($plan['duration_sec']))),
            'ratio' => $ratio, 'caption' => $caption, 'title_mode' => $titleMode, 'cast_ids' => [], 'plan_token' => $token, 'idempotency_key' => $key,
            'preview' => true, 'preview_scene_index' => $sceneIndex, 'preview_scene_id' => $scene['scene_id'] ?? ($sceneIndex + 1), 'preview_episode_id' => $episode->id,
        ];
        RunKriukartaConceptJob::dispatch($placeholder->id, $user->id, $input)->onQueue((string) config('animation.queue', 'animation'));

        return $placeholder;
    }

    /** @return array<string,mixed> */
    public function payload(KriukartaEpisode $episode): array
    {
        $normalized = [];
        $warnings = [];
        try {
            $res = $this->normalize((array) $episode->payload);
            $normalized = $res['episode'];
            $warnings = $res['warnings'];
        } catch (\Throwable $e) {
            $normalized = (array) $episode->payload;
            $warnings = [$e->getMessage()];
        }
        $summary = [];
        foreach ((array) ($normalized['scenes'] ?? []) as $scene) {
            $summary[] = [
                'scene_id' => $scene['scene_id'] ?? null, 'title' => $scene['title'] ?? '', 'duration_sec' => $scene['duration_sec'] ?? 0,
                'status' => $scene['status'] ?? 'draft', 'denah' => $scene['denah'] ?? null,
                'location_id' => $scene['location_system']['location_id'] ?? null,
                'location_mode' => $scene['location_system']['mode'] ?? 'existing',
                'expression' => array_column((array) ($scene['characters'] ?? []), 'expression', 'id'),
                'characters' => array_map(fn ($c) => [
                    'id' => $c['id'] ?? '', 'name' => $c['name'] ?? '', 'posture' => $c['posture'] ?? '',
                    'expression' => $c['expression'] ?? '', 'position' => $c['position'] ?? [],
                    'dialogue' => $c['dialogue'] ?? null,
                    'keyframes' => $c['keyframes'] ?? null, 'motion_path' => $c['motion_path'] ?? [],
                    'secondary_motion' => $c['secondary_motion'] ?? [],
                ], (array) ($scene['characters'] ?? [])),
                'purpose' => $scene['purpose'] ?? '', 'sfx' => array_column((array) ($scene['audio']['sfx'] ?? []), 'id'),
            ];
        }
        $scenes = (array) ($normalized['scenes'] ?? []);
        $totalDuration = array_sum(array_map(fn ($s) => (float) ($s['duration_sec'] ?? 0), $scenes));
        $sceneCount = count($scenes);
        $lockedCount = count(array_filter($scenes, fn ($s) => ($s['status'] ?? 'draft') === 'locked'));
        $durationOk = $totalDuration >= 5.0 && $totalDuration <= 120.0;
        $targetOk = $totalDuration >= 35.0 && $totalDuration <= 45.0;

        $effectiveStatus = $episode->status;
        $error = $episode->error;
        if ($episode->rendered_project_id) {
            $project = VideoProject::query()->find($episode->rendered_project_id);
            if ($project) {
                if ($project->status === 'completed') {
                    $effectiveStatus = 'completed';
                } elseif ($project->status === 'failed') {
                    $effectiveStatus = 'failed';
                    $error = $project->message ?: $error;
                } elseif (in_array($project->status, ['processing', 'rendering_kaggle'], true)) {
                    $effectiveStatus = 'processing';
                }
            }
        }

        return [
            'id' => $episode->id, 'episode_key' => $episode->episode_key, 'title' => $episode->title,
            'status' => $effectiveStatus, 'rendered_project_id' => $episode->rendered_project_id, 'error' => $error,
            'payload' => $normalized, 'warnings' => $warnings, 'summary' => $summary,
            'total_duration_sec' => $totalDuration, 'duration_ok' => $durationOk, 'target_ok' => $targetOk,
            'locked_count' => $lockedCount, 'scene_count' => $sceneCount, 'all_locked' => $sceneCount > 0 && $lockedCount === $sceneCount,
            'can_render' => $sceneCount > 0 && $lockedCount === $sceneCount && $durationOk,
            'updated_at' => $episode->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Template JSON standar KRIUKARTA lengkap: episode meta + master_bible + 6 scene / 40 dtk.
     * Identitas & suara tokoh terkunci di master_bible; lokasi (existing + create_new),
     * backsound, ambience, SFX, ekspresi/facial cues, dan gerak berlapis diatur per scene.
     *
     * @return array<string,mixed>
     */
    public function template(): array
    {
        $raw = [
            'episode' => [
                'episode_number' => 1,
                'episode_id' => 'kriukarta-ep01',
                'saga' => 'KRIUKARTA',
                'brand' => 'NONU Studio',
                'title' => 'Pagi Kilat di Ujung Gang',
                'tagline' => (string) config('kriukarta.slogan'),
                'genre' => 'komedi_kehidupan_sehari_hari',
                'aspect_ratio' => '9:16',
                'duration_plan_sec' => ['min_total' => 35, 'max_total' => 45, 'ideal_total' => 40, 'scene_range' => [5, 8]],
                'ideal_duration_sec' => 40,
                'visual_progression' => [
                    'initial_stage' => '2D_cartoon_motion_comic', 'target_stage' => '3D_stylized_cartoon',
                    'current_stage' => '2D_cartoon_motion_comic_to_3D_stylized_cartoon', 'anti_flat_style' => true,
                ],
                'cast_universe' => ['total_characters' => 15, 'core_characters' => ['jebri_kilat', 'nala_nalar', 'bu_taktik', 'cak_murdi', 'kasbon']],
                'locks_and_generation_rules' => [
                    'character_identity_locked' => true, 'character_voice_locked' => true, 'allow_new_characters' => false,
                    'allow_new_locations' => true, 'allow_character_fit_design' => true,
                    'allow_new_backsound' => true, 'allow_new_sfx' => true,
                    'text_overlays_for_action_or_emotion' => false, 'title_overlay_allowed' => 'opening_or_closing_only',
                ],
            ],
            'scenes' => [
                [
                    'scene_id' => 1, 'scene_number' => 1, 'title' => 'Pagi Kilat & Kasbon di Ujung Gang', 'duration_sec' => 7.0, 'status' => 'draft',
                    'purpose' => 'Membuka Episode 1 KRIUKARTA dengan suasana pagi gang yang hidup, gerak jalan/lari ringan Jebri Kilat memegang HP, mimik wajah yang berubah alami, serta Kasbon yang duduk waspada mengamati dari sudut bawah.',
                    'continuity' => ['from_prev_scene' => null, 'to_next_scene' => 'Jebri Kilat tiba di area persimpangan/depan warung dan siap berinteraksi pada Scene 2.'],
                    'beat_and_rhythm' => [
                        'trigger' => 'Pagi cerah di ujung gang membingkai Jebri Kilat yang melintas cepat sambil mengecek HP, menarik perhatian Kasbon yang duduk berjaga.',
                        'anticipation_sec' => 0.6,
                        'anticipation' => 'Jebri melangkah masuk dari ujung gang sambil melirik HP; Kasbon menegakkan posisi duduk dan menoleh ke arah datangnya gerak.',
                        'main_action' => 'Jebri bergerak maju menyusuri jalur gang dengan ayunan langkah dan tangan yang hidup, sementara kepala dan ekor Kasbon mengikuti arah gerak Jebri.',
                        'follow_through_and_payoff' => 'Jebri mendekati titik depan/persimpangan dengan mimik berubah dari fokus buru-buru menjadi penasaran, siap menyambung ke adegan interaksi berikutnya.',
                        'micro_pause_sec' => 0.25, 'pacing' => 'brisk_morning_flow',
                        'camera_variety_note' => 'Wide-to-medium tracking dengan kedalaman parallax berlapis agar tidak datar seperti slide SVG statis.',
                    ],
                    'location_system' => [
                        'mode' => 'create_new', 'archetype' => 'gang', 'location_id' => 'gang_celetuk_ujung_pagi_ep01',
                        'label' => 'Ujung Gang Celetuk Pagi Hari', 'space_type' => 'outdoor_alley_to_warung_approach',
                        'character_fit' => [
                            'featured_characters' => ['jebri_kilat', 'kasbon'],
                            'design_adaptation' => 'Jalur gang beraspal/ubin dengan ruang gerak lurus-melengkung untuk laju jalan/lari ringan Jebri Kilat, rumah warga, pagar, serta pot tanaman dan sudut duduk rendah yang teduh untuk Kasbon.',
                        ],
                        'svg_blueprint' => [
                            'svg_file' => 'nonu/kriukarta/svg/ep01/gang_celetuk_ujung_pagi_ep01.svg',
                            'generate_svg_if_missing' => true,
                            'viewBox' => '0 0 1080 1920',
                            'layout_style' => 'layered_zone_and_route_map',
                            'layers' => [
                                ['id' => 'bg-far', 'desc' => 'Rumah warga, atap, pagar, dan cahaya pagi berlapis kedalaman', 'visible' => true],
                                ['id' => 'bg-mid', 'desc' => 'Jalur gang, bayangan pagi, dan transisi menuju area depan interaksi/warung', 'visible' => true],
                                ['id' => 'props-detail', 'desc' => 'Pot tanaman hijau, pagar/pembatas jalan, dan bayangan daun/pagar', 'visible' => true],
                                ['id' => 'motion-paths', 'desc' => 'Jalur gerak karakter dan lintasan kamera', 'visible' => false],
                                ['id' => 'anchors', 'desc' => 'Titik koordinat gerak Jebri Kilat dan posisi duduk Kasbon', 'visible' => false],
                            ],
                            'denah' => [
                                'summary' => 'Jebri bergerak dari ujung gang (kiri-atas) menyusuri jalur gang ke arah tengah-bawah; Kasbon duduk waspada di sudut kanan-bawah.',
                                'zones' => [
                                    'gang_start' => ['x' => 22, 'y' => 26, 'type' => 'entry_walk_jog'],
                                    'gang_mid' => ['x' => 36, 'y' => 49, 'type' => 'brisk_pass'],
                                    'gang_end' => ['x' => 48, 'y' => 72, 'type' => 'approach_front'],
                                    'kasbon_corner' => ['x' => 82, 'y' => 82, 'type' => 'sitting_alert'],
                                ],
                                'paths' => [[
                                    'path_id' => 'path_jebri_ujung_gang', 'curve' => 'smooth_ease_out',
                                    'points' => [
                                        ['t' => 0.0, 'x' => 22, 'y' => 26, 'scale' => 0.68, 'action' => 'enter_from_gang_light_jog'],
                                        ['t' => 0.5, 'x' => 36, 'y' => 49, 'scale' => 0.84, 'action' => 'quick_glance_phone_keep_moving'],
                                        ['t' => 1.0, 'x' => 48, 'y' => 72, 'scale' => 1.0, 'action' => 'arrive_near_front_area'],
                                    ],
                                ]],
                            ],
                        ],
                        'fresh_design_twist' => [
                            'camera_angle' => 'wide_to_medium_tracking_with_depth_parallax',
                            'lighting_mood' => 'golden_morning_sun_with_soft_shadows',
                            'new_visual_idea' => 'Sinar matahari pagi menciptakan bayangan lembut di jalan gang serta pergeseran parallax antar lapisan jauh, tengah, dan depan.',
                        ],
                    ],
                    'layout' => [
                        'type' => 'single_pov',
                        'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                        'camera' => ['shot' => 'wide_to_medium_tracking', 'motion' => 'track_along_path_with_subtle_parallax', 'parallax_strength' => 'medium', 'no_text_overlays' => true, 'parallax' => true],
                    ],
                    'environment' => ['time_of_day' => 'morning_golden_light', 'street_and_houses' => ['gang_celetuk', 'rumah_warga', 'tanaman_pot']],
                    'props' => [],
                    'characters' => [
                        [
                            'id' => 'jebri_kilat', 'posture' => 'light_jog', 'anchor_start' => 'gang_start', 'anchor_end' => 'gang_end',
                            'expression' => 'focused_rushed',
                            'expression_transition' => ['from' => 'focused_rushed', 'to' => 'curious', 'at_progress' => 0.75],
                            'facial_cues' => ['brows' => 'slightly_drawn_then_lifted', 'eyes' => 'focused_ahead_with_brief_phone_glance_then_curious', 'mouth' => 'determined_light_smile'],
                            'motion' => ['primary' => 'light_jog_forward_along_path', 'secondary' => ['arm_swing', 'step_bounce', 'head_bob', 'body_sway', 'blink_and_breathe'], 'prop_action' => 'hold_light_blue_smartphone_with_quick_glance'],
                            'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                        ],
                        [
                            'id' => 'kasbon', 'posture' => 'sitting_alert', 'anchor_start' => 'kasbon_corner', 'anchor_end' => 'kasbon_corner',
                            'expression' => 'alert_watchful',
                            'expression_transition' => ['from' => 'alert_watchful', 'to' => 'curious', 'at_progress' => 0.5],
                            'facial_cues' => ['eyes' => 'tracking_jebri_along_path', 'ears_and_whiskers' => 'attentive_forward_and_subtle_twitch', 'mouth' => 'calm_closed'],
                            'motion' => ['primary' => 'turn_head_tracking_jebri', 'secondary' => ['tail_flick', 'ear_twitch', 'bell_swing', 'blink_and_breathe'], 'prop_action' => null],
                            'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                        ],
                    ],
                    'audio' => [
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik pembuka pagi yang ceria, ringan, dan hidup untuk komedi sehari-hari KRIUKARTA, mudah di-ducking', 'ducking_enabled' => true],
                        'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Suasana pagi hari di gang kampung yang cerah, angin pelan, dan kehidupan pagi yang halus'],
                        'sfx' => [
                            ['id' => 'brisk_steps_and_light_jog', 'description' => 'Langkah cepat/lari ringan Jebri Kilat menyusuri jalan gang', 'sync_to' => 'jebri_kilat_light_jog'],
                            ['id' => 'morning_breeze_and_bell', 'description' => 'Angin pagi pelan dan gemerincing kecil saat Kasbon menoleh', 'sync_to' => 'kasbon_head_turn_and_environment'],
                        ],
                        'voiceover' => null,
                    ],
                ],
                [
                    'scene_id' => 2, 'scene_number' => 2, 'title' => 'Telepon dari Warung', 'duration_sec' => 7.0, 'status' => 'draft',
                    'purpose' => 'Di Warung Bu Taktik, Jebri duduk di meja dan HP-nya bergetar. Bu Taktik berdiri menelepon Nala. Kasbon menyuap bakwan di meja.',
                    'beat_and_rhythm' => [
                        'trigger' => 'HP di tangan Jebri bergetar terus di atas meja warung, mengganggu obrolan pagi.',
                        'anticipation_sec' => 0.45,
                        'anticipation' => 'Jebri melirik HP dengan alis terangkat; Bu Taktik menoleh sambil mengangkat telepon; Kasbon menajamkan pandangan ke bakwan.',
                        'main_action' => 'Jebri mengangkat HP bergetar sambil protes, Bu Taktik menelepon Nala, Kasbon menyuap bakwan dengan lahap.',
                        'follow_through_and_payoff' => 'Semua pandangan tertuju pada telepon; sambungan salah menjadi pemicu kekacauan berikutnya.',
                        'micro_pause_sec' => 0.2, 'pacing' => 'brisk_to_conversational',
                        'camera_variety_note' => 'Medium group shot dengan push-in pelan ke meja dan parallax tirai warung.',
                    ],
                    'continuity' => ['from_prev_scene' => 1, 'to_next_scene' => 'Telepon tersambung ke Nala di halaman rumah; kesalahpahaman mulai merambat.'],
                    'location_system' => [
                        'mode' => 'existing', 'archetype' => 'warung', 'location_id' => 'kriukarta_warung_table',
                        'label' => 'Warung Bu Taktik', 'space_type' => 'warung_interior_front_table',
                        'character_fit' => [
                            'featured_characters' => ['jebri_kilat', 'bu_taktik', 'kasbon'],
                            'design_adaptation' => 'Meja saji di tengah-depan untuk Jebri dan Kasbon, area berdiri Bu Taktik di kanan dekat rak toples kerupuk dan tirai warung.',
                        ],
                        'svg_blueprint' => [
                            'viewBox' => '0 0 1920 1080', 'layout_style' => 'layered_zone_and_cutaway_detail',
                            'denah' => [
                                'summary' => 'Warung Bu Taktik: meja panjang di tengah-depan dengan bangku, area berdiri Bu Taktik di kanan, dan toples kerupuk di latar belakang.',
                                'zones' => [
                                    'meja_kiri' => ['x' => 30, 'y' => 86, 'type' => 'sitting_at_table'],
                                    'meja_tengah' => ['x' => 54, 'y' => 88, 'type' => 'sitting_at_table'],
                                    'area_berdiri' => ['x' => 72, 'y' => 80, 'type' => 'stand_interact'],
                                ],
                            ],
                        ],
                        'fresh_design_twist' => [
                            'camera_angle' => 'medium_two_shot_eye_level',
                            'lighting_mood' => 'warm_daylight_with_curtain_glow',
                            'new_visual_idea' => 'Tirai warung bergoyang pelan dan uap hangat di atas meja menambah kedalaman ruang tanpa teks tempelan.',
                        ],
                    ],
                    'layout' => [
                        'type' => 'group_shot',
                        'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                        'camera' => ['shot' => 'medium', 'motion' => 'slow_push_in_with_curtain_parallax', 'parallax_strength' => 'medium', 'no_text_overlays' => true, 'parallax' => true],
                    ],
                    'environment' => ['time_of_day' => 'daytime', 'street_and_houses' => ['warung_bu_taktik', 'meja_dan_bangku', 'toples_kerupuk']],
                    'props' => ['meja'],
                    'characters' => [
                        [
                            'id' => 'jebri_kilat', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_kiri', 'anchor_end' => 'meja_kiri',
                            'expression' => 'surprised',
                            'expression_transition' => ['from' => 'surprised', 'to' => 'curious', 'at_progress' => 0.6],
                            'facial_cues' => ['brows' => 'lifted_alert', 'eyes' => 'glance_at_buzzing_phone', 'mouth' => 'open_protest'],
                            'motion' => ['primary' => 'sit_at_table_hold_buzzing_phone', 'secondary' => ['breathe', 'head_bob', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'hold_buzzing_smartphone'],
                            'dialogue' => ['enabled' => true, 'line' => 'Bu, HP-ku bergetar terus!', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'bu_taktik', 'posture' => 'standing', 'anchor_start' => 'area_berdiri', 'anchor_end' => 'area_berdiri',
                            'expression' => 'annoyed_teasing',
                            'expression_transition' => ['from' => 'annoyed_teasing', 'to' => 'focused_rushed', 'at_progress' => 0.55],
                            'facial_cues' => ['brows' => 'one_skeptical', 'eyes' => 'looking_at_phone_then_table', 'mouth' => 'smirk_calling'],
                            'motion' => ['primary' => 'stand_call_phone_and_gesture', 'secondary' => ['breathe', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'hold_phone_to_ear'],
                            'dialogue' => ['enabled' => true, 'line' => 'Tenang, aku menelepon Nala.', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'kasbon', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_tengah', 'anchor_end' => 'meja_tengah',
                            'expression' => 'focused_rushed',
                            'expression_transition' => ['from' => 'focused_rushed', 'to' => 'smile', 'at_progress' => 0.7],
                            'facial_cues' => ['eyes' => 'focused_on_bakwan', 'ears_and_whiskers' => 'happy_twitch', 'mouth' => 'munching_pleased'],
                            'motion' => ['primary' => 'eat_bakwan_at_table', 'secondary' => ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe', 'blink'], 'prop_action' => 'eat_bakwan'],
                            'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                        ],
                    ],
                    'audio' => [
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik komedi ringan warm untuk suasana warung pagi, tempo santai, ducking saat dialog', 'ducking_enabled' => true],
                        'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Suasana warung kecil pagi: aktivitas dapur ringan, tirai bergoyang, dengung ruang hangat'],
                        'sfx' => [
                            ['id' => 'phone_vibrate', 'description' => 'HP Jebri bergetar di meja', 'sync_to' => 'jebri_kilat_phone_buzz'],
                            ['id' => 'phone_call_ring', 'description' => 'Nada telepon Bu Taktik', 'sync_to' => 'bu_taktik_calling'],
                            ['id' => 'bakwan_bite', 'description' => 'Gigitan bakwan kriuk Kasbon', 'sync_to' => 'kasbon_eating'],
                        ],
                        'voiceover' => null,
                    ],
                ],
                [
                    'scene_id' => 3, 'scene_number' => 3, 'title' => 'Telepon di Halaman', 'duration_sec' => 7.0, 'status' => 'draft',
                    'purpose' => 'Di halaman rumah, telepon Nala berdering. Nala mengangkat telepon sambil memegang gembor, Pipit mencatat sambil menunjuk ponsel.',
                    'beat_and_rhythm' => [
                        'trigger' => 'Telepon Nala berdering nyaring saat ia sedang menyiram tanaman di halaman.',
                        'anticipation_sec' => 0.5,
                        'anticipation' => 'Nala menoleh ke sumber bunyi lalu mengangkat telepon; Pipit menghentikan catatan dan menunjuk ponsel.',
                        'main_action' => 'Nala menjawab telepon dengan kaget, Pipit mencatat sambil memberi komentar.',
                        'follow_through_and_payoff' => 'Nala mendengar suara Jebri dari telepon; kesalahpahaman sambungan terungkap.',
                        'micro_pause_sec' => 0.25, 'pacing' => 'conversational',
                        'camera_variety_note' => 'Two-shot halaman dengan sudut sedikit rendah dan parallax pepohonan.',
                    ],
                    'continuity' => ['from_prev_scene' => 2, 'to_next_scene' => 'Nala dan Pipit menyadari telepon dari warung tersambung ke orang yang salah; kembali ke warung.'],
                    'location_system' => [
                        'mode' => 'create_new', 'archetype' => 'halaman', 'location_id' => 'halaman_nala_pipit_ep01',
                        'label' => 'Halaman Rumah Nala & Pipit', 'space_type' => 'home_yard_garden_porch',
                        'character_fit' => [
                            'featured_characters' => ['nala_nalar', 'pipit_poin'],
                            'design_adaptation' => 'Halaman luas dengan teras dan pot tanaman untuk Nala yang menyiram, area mencatat Pipit di dekat bangku taman, dan pepohonan untuk kedalaman parallax.',
                        ],
                        'svg_blueprint' => [
                            'svg_file' => 'nonu/kriukarta/svg/ep01/halaman_nala_pipit_ep01.svg',
                            'generate_svg_if_missing' => true,
                            'viewBox' => '0 0 1080 1920', 'layout_style' => 'layered_zone_and_route_map',
                            'denah' => [
                                'summary' => 'Halaman rumah: teras di kiri, taman dan pot tanaman di tengah, bangku pencatat di kanan; Nala di teras-taman, Pipit di sisi kanan.',
                                'zones' => [
                                    'teras_taman' => ['x' => 36, 'y' => 82, 'type' => 'stand_interact'],
                                    'bangku_catat' => ['x' => 68, 'y' => 84, 'type' => 'stand_interact'],
                                ],
                            ],
                        ],
                        'fresh_design_twist' => [
                            'camera_angle' => 'medium_two_shot_slightly_low',
                            'lighting_mood' => 'bright_daylight_with_leaf_shadows',
                            'new_visual_idea' => 'Bayangan daun berayun di halaman dan butiran air dari gembor menciptakan lapisan gerak alami.',
                        ],
                    ],
                    'layout' => [
                        'type' => 'two_shot',
                        'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                        'camera' => ['shot' => 'medium', 'motion' => 'slow_pan_right_with_leaf_parallax', 'parallax_strength' => 'high', 'no_text_overlays' => true, 'parallax' => true],
                    ],
                    'environment' => ['time_of_day' => 'daytime', 'street_and_houses' => ['halaman_rumah', 'tanaman_pot', 'pagar_rendah']],
                    'props' => ['tanaman_pot'],
                    'characters' => [
                        [
                            'id' => 'nala_nalar', 'posture' => 'standing', 'anchor_start' => 'teras_taman', 'anchor_end' => 'teras_taman',
                            'expression' => 'surprised',
                            'expression_transition' => ['from' => 'surprised', 'to' => 'curious', 'at_progress' => 0.5],
                            'facial_cues' => ['brows' => 'high_arched', 'eyes' => 'wide_phone_glance', 'mouth' => 'slightly_open_answer'],
                            'motion' => ['primary' => 'stand_answer_phone_with_watering_can', 'secondary' => ['breathe', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'hold_phone_and_watering_can'],
                            'dialogue' => ['enabled' => true, 'line' => 'Halo? Ini Nala.', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'pipit_poin', 'posture' => 'standing', 'anchor_start' => 'bangku_catat', 'anchor_end' => 'bangku_catat',
                            'expression' => 'focused_rushed',
                            'expression_transition' => ['from' => 'focused_rushed', 'to' => 'curious', 'at_progress' => 0.65],
                            'facial_cues' => ['brows' => 'one_raised', 'eyes' => 'glance_at_phone', 'mouth' => 'talking_quickly'],
                            'motion' => ['primary' => 'stand_write_and_point_phone', 'secondary' => ['breathe', 'head_bob', 'talk_bob', 'blink'], 'prop_action' => 'hold_notebook_and_point'],
                            'dialogue' => ['enabled' => true, 'line' => 'Nala, teleponnya dari warung!', 'lip_sync' => true],
                        ],
                    ],
                    'audio' => [
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik komedi cerah sedikit misterius saat telepon berdering, ringan dan mudah di-ducking', 'ducking_enabled' => true],
                        'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Suasana halaman rumah pagi: angin pelan, dedaunan, burung kecil, gemericik air gembor'],
                        'sfx' => [
                            ['id' => 'phone_ring_home', 'description' => 'Telepon Nala berdering di halaman', 'sync_to' => 'nala_nalar_phone_ring'],
                            ['id' => 'notebook_pencil', 'description' => 'Buku catatan Pipit bergeser pelan', 'sync_to' => 'pipit_poin_notebook'],
                        ],
                        'voiceover' => null,
                    ],
                ],
                [
                    'scene_id' => 4, 'scene_number' => 4, 'title' => 'Salah Sambung', 'duration_sec' => 7.0, 'status' => 'draft',
                    'purpose' => 'Di warung, Jebri duduk di meja sambil memegang HP yang bergetar. Bu Taktik berdiri memegang telepon dan bingung karena sambungannya salah.',
                    'beat_and_rhythm' => [
                        'trigger' => 'Jebri mendengar suara Nala dari telepon yang seharusnya tersambung ke warung.',
                        'anticipation_sec' => 0.4,
                        'anticipation' => 'Jebri menatap HP dengan kening berkerut; Bu Taktik mengangkat bahu kebingungan.',
                        'main_action' => 'Jebri bicara ke telepon lalu menoleh ke Bu Taktik; Bu Taktik memeriksa telepon di tangannya.',
                        'follow_through_and_payoff' => 'Keduanya sepakat membereskan pesanan; Kasbon menyelesaikan bakwan dan koin mulai disiapkan.',
                        'micro_pause_sec' => 0.2, 'pacing' => 'conversational_to_payoff',
                        'camera_variety_note' => 'Group shot dengan push-in pelan ke ekspresi bingung, framing lebih dekat dari Scene 2.',
                    ],
                    'continuity' => ['from_prev_scene' => 3, 'to_next_scene' => 'Jebri menyiapkan koin pembayaran sementara Kasbon menghabiskan bakwan di Scene 5.'],
                    'location_system' => [
                        'mode' => 'existing', 'archetype' => 'warung', 'location_id' => 'kriukarta_warung_table',
                        'label' => 'Warung Bu Taktik', 'space_type' => 'warung_interior_front_table',
                        'character_fit' => [
                            'featured_characters' => ['jebri_kilat', 'bu_taktik', 'kasbon'],
                            'design_adaptation' => 'Meja depan untuk Jebri dan Kasbon, area berdiri Bu Taktik dekat rak toples; tirai dan papan warung terlihat di belakang.',
                        ],
                        'svg_blueprint' => [
                            'viewBox' => '0 0 1920 1080', 'layout_style' => 'layered_zone_and_cutaway_detail',
                            'denah' => [
                                'summary' => 'Warung Bu Taktik: meja panjang di tengah-depan, area berdiri Bu Taktik di kanan, toples kerupuk dan tirai di latar belakang.',
                                'zones' => [
                                    'meja_kiri' => ['x' => 30, 'y' => 86, 'type' => 'sitting_at_table'],
                                    'meja_tengah' => ['x' => 54, 'y' => 88, 'type' => 'sitting_at_table'],
                                    'area_berdiri' => ['x' => 72, 'y' => 80, 'type' => 'stand_interact'],
                                ],
                            ],
                        ],
                        'fresh_design_twist' => [
                            'camera_angle' => 'close_reaction_with_soft_push_in',
                            'lighting_mood' => 'warm_daylight_with_curtain_glow',
                            'new_visual_idea' => 'Sorotan hangat jatuh di meja dan tirai bergoyang pelan mengikuti gerak Bu Taktik.',
                        ],
                    ],
                    'layout' => [
                        'type' => 'group_shot',
                        'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                        'camera' => ['shot' => 'medium_close', 'motion' => 'slow_push_in_with_curtain_parallax', 'parallax_strength' => 'medium', 'no_text_overlays' => true, 'parallax' => true],
                    ],
                    'environment' => ['time_of_day' => 'daytime', 'street_and_houses' => ['warung_bu_taktik', 'meja_dan_bangku', 'toples_kerupuk']],
                    'props' => ['meja'],
                    'characters' => [
                        [
                            'id' => 'jebri_kilat', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_kiri', 'anchor_end' => 'meja_kiri',
                            'expression' => 'surprised',
                            'expression_transition' => ['from' => 'surprised', 'to' => 'annoyed_teasing', 'at_progress' => 0.7],
                            'facial_cues' => ['brows' => 'furrowed_then_lifted', 'eyes' => 'phone_then_look_at_bu_taktik', 'mouth' => 'talking_fast'],
                            'motion' => ['primary' => 'sit_hold_vibrating_phone_and_talk', 'secondary' => ['breathe', 'head_bob', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'hold_buzzing_phone'],
                            'dialogue' => ['enabled' => true, 'line' => 'Nala? Ini Jebri! Pesananku salah sambung!', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'bu_taktik', 'posture' => 'standing', 'anchor_start' => 'area_berdiri', 'anchor_end' => 'area_berdiri',
                            'expression' => 'surprised',
                            'expression_transition' => ['from' => 'surprised', 'to' => 'annoyed_teasing', 'at_progress' => 0.6],
                            'facial_cues' => ['brows' => 'high_arched', 'eyes' => 'look_at_phone_then_jebri', 'mouth' => 'confused_slight_frown'],
                            'motion' => ['primary' => 'stand_hold_phone_and_shrug', 'secondary' => ['breathe', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'hold_phone_and_gesture'],
                            'dialogue' => ['enabled' => true, 'line' => 'Lho, teleponnya nyambung ke siapa?', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'kasbon', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_tengah', 'anchor_end' => 'meja_tengah',
                            'expression' => 'alert_watchful',
                            'expression_transition' => ['from' => 'alert_watchful', 'to' => 'curious', 'at_progress' => 0.65],
                            'facial_cues' => ['eyes' => 'glance_between_jebri_and_bu_taktik', 'ears_and_whiskers' => 'attentive_twitch', 'mouth' => 'calm_closed'],
                            'motion' => ['primary' => 'sit_turn_head_between_speakers', 'secondary' => ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe', 'blink'], 'prop_action' => null],
                            'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                        ],
                    ],
                    'audio' => [
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik komedi ringan dengan aksen tegang lucu saat salah sambung, tempo sedang', 'ducking_enabled' => true],
                        'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Ambience warung siang: aktivitas ringan, tirai, denting gelas pelan'],
                        'sfx' => [
                            ['id' => 'phone_vibrate', 'description' => 'HP Jebri bergetar di meja', 'sync_to' => 'jebri_kilat_phone_buzz'],
                            ['id' => 'phone_call_ring', 'description' => 'Telepon di warung berbunyi', 'sync_to' => 'bu_taktik_phone'],
                        ],
                        'voiceover' => null,
                    ],
                ],
                [
                    'scene_id' => 5, 'scene_number' => 5, 'title' => 'Kasbon & Koin', 'duration_sec' => 6.0, 'status' => 'draft',
                    'purpose' => 'Jebri duduk di meja lalu membayar koin ke Bu Taktik. Kasbon menyuap bakwan terakhir di meja.',
                    'beat_and_rhythm' => [
                        'trigger' => 'Pesanan sudah beres; Jebri merogoh saku dan menyiapkan koin pembayaran.',
                        'anticipation_sec' => 0.35,
                        'anticipation' => 'Jebri mengangkat tangan berisi koin; Bu Taktik menoleh dan menadahkan tangan; Kasbon melirik bakwan terakhir.',
                        'main_action' => 'Koin berpindah dari Jebri ke Bu Taktik, Kasbon menyuap bakwan terakhir.',
                        'follow_through_and_payoff' => 'Koin diterima, bakwan habis; keduanya siap untuk punchline penutup.',
                        'micro_pause_sec' => 0.2, 'pacing' => 'relaxed_to_punchline_setup',
                        'camera_variety_note' => 'Medium group shot dengan fokus bergeser dari koin ke Kasbon, framing lebih dekat dari Scene 2.',
                    ],
                    'continuity' => ['from_prev_scene' => 4, 'to_next_scene' => 'Semua sudah beres; Bu Taktik menyiapkan punchline di Scene 6.'],
                    'location_system' => [
                        'mode' => 'existing', 'archetype' => 'warung', 'location_id' => 'kriukarta_warung_table',
                        'label' => 'Warung Bu Taktik', 'space_type' => 'warung_interior_front_table',
                        'character_fit' => [
                            'featured_characters' => ['jebri_kilat', 'bu_taktik', 'kasbon'],
                            'design_adaptation' => 'Meja depan dengan area transaksi koin di tengah, Kasbon di sisi tengah meja, Bu Taktik berdiri di kanan.',
                        ],
                        'svg_blueprint' => [
                            'viewBox' => '0 0 1920 1080', 'layout_style' => 'layered_zone_and_cutaway_detail',
                            'denah' => [
                                'summary' => 'Warung Bu Taktik: meja transaksi di tengah-depan, Bu Taktik di kanan, toples kerupuk di latar.',
                                'zones' => [
                                    'meja_kiri' => ['x' => 30, 'y' => 86, 'type' => 'sitting_at_table'],
                                    'meja_tengah' => ['x' => 54, 'y' => 88, 'type' => 'sitting_at_table'],
                                    'area_berdiri' => ['x' => 72, 'y' => 80, 'type' => 'stand_interact'],
                                ],
                            ],
                        ],
                        'fresh_design_twist' => [
                            'camera_angle' => 'medium_group_shot_with_gentle_push_in',
                            'lighting_mood' => 'warm_golden_afternoon_glow',
                            'new_visual_idea' => 'Kilau hangat di koin dan remah bakwan yang jatuh menambah tekstur gerak kecil.',
                        ],
                    ],
                    'layout' => [
                        'type' => 'group_shot',
                        'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                        'camera' => ['shot' => 'medium', 'motion' => 'slow_push_in_with_light_parallax', 'parallax_strength' => 'medium', 'no_text_overlays' => true, 'parallax' => true],
                    ],
                    'environment' => ['time_of_day' => 'daytime', 'street_and_houses' => ['warung_bu_taktik', 'meja_dan_bangku', 'toples_kerupuk']],
                    'props' => ['meja'],
                    'characters' => [
                        [
                            'id' => 'jebri_kilat', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_kiri', 'anchor_end' => 'meja_kiri',
                            'expression' => 'smile',
                            'expression_transition' => ['from' => 'smile', 'to' => 'happy_joyful', 'at_progress' => 0.7],
                            'facial_cues' => ['brows' => 'relaxed', 'eyes' => 'warm_look_at_coin', 'mouth' => 'relieved_smile'],
                            'motion' => ['primary' => 'sit_pay_coin_to_bu_taktik', 'secondary' => ['breathe', 'head_bob', 'talk_bob', 'blink'], 'prop_action' => 'hand_over_coins'],
                            'dialogue' => ['enabled' => true, 'line' => 'Sudah, Bu. Ini uangnya.', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'bu_taktik', 'posture' => 'standing', 'anchor_start' => 'area_berdiri', 'anchor_end' => 'area_berdiri',
                            'expression' => 'happy_joyful',
                            'expression_transition' => ['from' => 'happy_joyful', 'to' => 'smile', 'at_progress' => 0.75],
                            'facial_cues' => ['brows' => 'lifted_bright', 'eyes' => 'warm_coin_glance', 'mouth' => 'open_wide_smile'],
                            'motion' => ['primary' => 'stand_receive_coins_and_thank', 'secondary' => ['breathe', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'receive_coins'],
                            'dialogue' => ['enabled' => true, 'line' => 'Makasih, Jeb!', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'kasbon', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_tengah', 'anchor_end' => 'meja_tengah',
                            'expression' => 'focused_rushed',
                            'expression_transition' => ['from' => 'focused_rushed', 'to' => 'smile', 'at_progress' => 0.6],
                            'facial_cues' => ['eyes' => 'focused_last_bakwan', 'ears_and_whiskers' => 'content_twitch', 'mouth' => 'munching_happy'],
                            'motion' => ['primary' => 'eat_last_bakwan_at_table', 'secondary' => ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe', 'blink'], 'prop_action' => 'eat_bakwan'],
                            'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                        ],
                    ],
                    'audio' => [
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik komedi hangat menjelang punchline, tempo santai, mudah di-ducking', 'ducking_enabled' => true],
                        'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Ambience warung sore hari yang tenang dan hangat'],
                        'sfx' => [
                            ['id' => 'coin_handover', 'description' => 'Koin berpindah dari Jebri ke Bu Taktik', 'sync_to' => 'jebri_kilat_pay_coin'],
                            ['id' => 'bakwan_bite', 'description' => 'Kasbon menyuap bakwan terakhir', 'sync_to' => 'kasbon_eating'],
                        ],
                        'voiceover' => null,
                    ],
                ],
                [
                    'scene_id' => 6, 'scene_number' => 6, 'title' => 'Punchline di Warung', 'duration_sec' => 6.0, 'status' => 'draft',
                    'purpose' => 'Bu Taktik tertawa sambil menunjuk HP Jebri. Jebri duduk di meja tersenyum pasrah dan Kasbon mengeong di meja.',
                    'beat_and_rhythm' => [
                        'trigger' => 'Jebri menghela napas lega setelah membayar, tetapi HP-nya bergetar lagi pelan.',
                        'anticipation_sec' => 0.4,
                        'anticipation' => 'Bu Taktik melihat HP bergetar, menahan tawa sebentar; Jebri menatap HP dengan ekspresi pasrah.',
                        'main_action' => 'Bu Taktik tertawa menunjuk HP, Jebri menjawab pasrah, Kasbon mengeong santai.',
                        'follow_through_and_payoff' => 'Tawa hangat menutup episode; Jebri pasrah, Kasbon puas, warung kembali riang.',
                        'micro_pause_sec' => 0.35, 'pacing' => 'conversational_punchline',
                        'camera_variety_note' => 'Medium close punchline dengan push-in lembut dan framing lebih dekat dari Scene 5.',
                    ],
                    'continuity' => ['from_prev_scene' => 5, 'to_next_scene' => 'Penutup episode — punchline selesai.'],
                    'location_system' => [
                        'mode' => 'existing', 'archetype' => 'warung', 'location_id' => 'kriukarta_warung_table',
                        'label' => 'Warung Bu Taktik', 'space_type' => 'warung_interior_front_table',
                        'character_fit' => [
                            'featured_characters' => ['jebri_kilat', 'bu_taktik', 'kasbon'],
                            'design_adaptation' => 'Meja depan untuk Jebri dan Kasbon, area berdiri Bu Taktik di kanan dekat tirai untuk momen punchline.',
                        ],
                        'svg_blueprint' => [
                            'viewBox' => '0 0 1920 1080', 'layout_style' => 'layered_zone_and_cutaway_detail',
                            'denah' => [
                                'summary' => 'Warung Bu Taktik: meja depan di tengah, Bu Taktik di kanan, toples kerupuk dan tirai di latar.',
                                'zones' => [
                                    'meja_kiri' => ['x' => 30, 'y' => 86, 'type' => 'sitting_at_table'],
                                    'meja_tengah' => ['x' => 54, 'y' => 88, 'type' => 'sitting_at_table'],
                                    'area_berdiri' => ['x' => 72, 'y' => 80, 'type' => 'stand_interact'],
                                ],
                            ],
                        ],
                        'fresh_design_twist' => [
                            'camera_angle' => 'medium_close_punchline_with_gentle_push_in',
                            'lighting_mood' => 'warm_afternoon_lantern_glow',
                            'new_visual_idea' => 'Tirai warung menangkap cahaya hangat, debu halus menari di sorotan saat tawa pecah.',
                        ],
                    ],
                    'layout' => [
                        'type' => 'group_shot',
                        'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                        'camera' => ['shot' => 'medium_close', 'motion' => 'gentle_push_in_with_parallax', 'parallax_strength' => 'medium', 'no_text_overlays' => true, 'parallax' => true],
                    ],
                    'environment' => ['time_of_day' => 'daytime', 'street_and_houses' => ['warung_bu_taktik', 'meja_dan_bangku', 'toples_kerupuk']],
                    'props' => ['meja'],
                    'characters' => [
                        [
                            'id' => 'jebri_kilat', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_kiri', 'anchor_end' => 'meja_kiri',
                            'expression' => 'sad',
                            'expression_transition' => ['from' => 'sad', 'to' => 'smile', 'at_progress' => 0.7],
                            'facial_cues' => ['brows' => 'inner_raised_soft', 'eyes' => 'sighing_at_phone', 'mouth' => 'wry_smile'],
                            'motion' => ['primary' => 'sit_shake_head_and_smile_helplessly', 'secondary' => ['breathe', 'head_bob', 'talk_bob', 'blink'], 'prop_action' => 'hold_phone_limply'],
                            'dialogue' => ['enabled' => true, 'line' => 'Besok aku pakai telepon kaleng saja.', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'bu_taktik', 'posture' => 'standing', 'anchor_start' => 'area_berdiri', 'anchor_end' => 'area_berdiri',
                            'expression' => 'happy_joyful',
                            'expression_transition' => ['from' => 'happy_joyful', 'to' => 'smile', 'at_progress' => 0.8],
                            'facial_cues' => ['brows' => 'lifted_bright', 'eyes' => 'bright_laughing', 'mouth' => 'open_wide_laugh'],
                            'motion' => ['primary' => 'stand_laugh_and_point_at_phone', 'secondary' => ['breathe', 'body_sway', 'talk_bob', 'blink'], 'prop_action' => 'point_at_phone_while_laughing'],
                            'dialogue' => ['enabled' => true, 'line' => 'Itu malah lebih cepat nyambung!', 'lip_sync' => true],
                        ],
                        [
                            'id' => 'kasbon', 'posture' => 'sitting_at_table', 'anchor_start' => 'meja_tengah', 'anchor_end' => 'meja_tengah',
                            'expression' => 'happy_joyful',
                            'expression_transition' => ['from' => 'happy_joyful', 'to' => 'smile', 'at_progress' => 0.75],
                            'facial_cues' => ['eyes' => 'satisfied_half_closed', 'ears_and_whiskers' => 'relaxed_happy', 'mouth' => 'meowing_content'],
                            'motion' => ['primary' => 'sit_meow_and_tail_sway', 'secondary' => ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe', 'blink'], 'prop_action' => null],
                            'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                        ],
                    ],
                    'audio' => [
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik penutup komedi hangat dengan aksen lucu ringan, fade out lembut', 'ducking_enabled' => true],
                        'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Ambience warung sore hangat dengan tawa pelan dan aktivitas santai'],
                        'sfx' => [
                            ['id' => 'bell_tiny_chime', 'description' => 'Lonceng Kasbon bergetar saat mengeong', 'sync_to' => 'kasbon_meow'],
                            ['id' => 'phone_vibrate', 'description' => 'HP Jebri bergetar pelan lagi', 'sync_to' => 'jebri_kilat_phone_buzz'],
                        ],
                        'voiceover' => null,
                    ],
                ],
            ],
        ];

        return $this->normalize($raw)['episode'];
    }
}
