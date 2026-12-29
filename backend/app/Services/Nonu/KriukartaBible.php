<?php

namespace App\Services\Nonu;

use Illuminate\Support\Str;

/**
 * Master Bible KRIUKARTA: identitas tetap (semesta, gaya, 15 tokoh + suara terkunci,
 * kamus ekspresi, lokasi dasar, aturan teks) yang disimpan sekali per episode.
 *
 * Dinamis per scene/episode: lokasi/denah/SVG baru, backsound, ambience, SFX,
 * ekspresi/gerak/dialog. Karakter & suara karakter tidak pernah berubah.
 */
class KriukartaBible
{
    public function __construct(private KriukartaStudio $studio) {}

    /** @return array<string,mixed> */
    public function master(): array
    {
        $characters = [];
        foreach ($this->studio->catalog() as $row) {
            $slug = Str::slug($row['name'], '_');
            $voice = (array) ($row['voice'] ?? []);
            $isCat = $slug === 'kasbon';
            $characters[] = [
                'id' => $slug,
                'code' => $row['code'],
                'name' => $row['name'],
                'role' => $row['role'],
                'identity' => $row['look'],
                'colors' => $row['colors'],
                'asset' => $row['asset'],
                'locked' => true,
                'poses' => $isCat
                    ? ['sitting_alert', 'sitting_at_table', 'standing', 'walking', 'tail_flick', 'meow']
                    : ['standing', 'walking', 'light_jog', 'sitting', 'sitting_at_table', 'talking', 'reacting'],
                'voice' => [
                    'voice_id' => $slug.'_vo_fixed',
                    'locked' => true,
                    'style' => $isCat ? 'cat_sfx_and_expressive_cues' : 'natural_indonesian_comedy',
                    'provider' => (string) ($voice['provider'] ?? ($isCat ? 'studio' : 'elevenlabs')),
                    'type' => (string) ($voice['type'] ?? ($isCat ? 'sfx' : 'tts')),
                    'eleven_voice_id' => $voice['voice_id'] ?? null,
                    'voice_name' => $voice['voice_name'] ?? null,
                    'model_id' => $voice['model_id'] ?? null,
                    'settings' => (array) ($voice['settings'] ?? []),
                    'sounds' => (array) ($voice['sounds'] ?? []),
                    'local_voice' => $voice['local_voice'] ?? null,
                ],
                'facial_rig' => [
                    'expressions_track' => ['smile', 'happy_joyful', 'sad', 'angry', 'curious', 'surprised', 'annoyed_teasing', 'focused_rushed', $isCat ? 'alert_watchful' : 'smile'],
                ],
            ];
        }

        return [
            'saga' => 'KRIUKARTA',
            'brand' => 'NONU Studio',
            'tagline' => (string) config('kriukarta.slogan'),
            'genre' => 'komedi_kehidupan_sehari_hari',
            'visual_stage' => '2D_cartoon_motion_comic_to_3D_stylized_cartoon',
            'style' => (string) config('kriukarta.style'),
            'scene_plan' => [
                'min_scenes' => 5,
                'max_scenes' => 6,
                'min_scene_sec' => 5,
                'max_scene_sec' => 8,
                'min_total_sec' => 35,
                'max_total_sec' => 45,
                'ideal_total_sec' => 40,
                'opening_requires_character' => true,
                'opening_note' => 'Scene 1 wajib menampilkan karakter Kriukarta; perkenalkan tokoh dan masalah lewat gerak, ekspresi, dialog, dan SFX.',
            ],
            'character_lock' => [
                'allow_new_characters' => false,
                'keep_voice_consistent' => true,
                'allow_identity_change' => false,
                'note' => 'Karakter dan suara karakter memakai profil tetap; hanya pose, ekspresi, jalur gerak, dan dialog per scene yang berubah.',
            ],
            'dynamic_generation' => [
                'locations' => [
                    'allow_new' => true,
                    'reuse_existing_first' => true,
                    'generate_denah_and_bg' => true,
                ],
                'audio' => [
                    'allow_new_backsound' => true,
                    'allow_new_sfx' => true,
                    'cache_by_hash' => true,
                    'ducking_enabled' => true,
                ],
            ],
            'text_policy' => [
                'title_position' => 'opening_or_closing_only',
                'allow_action_text_overlays' => false,
                'allow_fx_text' => false,
                'emotion_channels' => ['posture', 'expression', 'expression_transition', 'facial_cues', 'motion_path', 'secondary_motion', 'sfx', 'voiceover'],
                'note' => 'Tidak ada tulisan tempelan untuk aksi/emosi (HP bergetar, kaget, makan, dll.); sampaikan lewat gerak tubuh, mimik, gerak susulan, kamera, SFX, dan VO.',
            ],
            'poses' => [
                'standing' => 'berdiri santai',
                'walking' => 'berjalan',
                'light_jog' => 'lari ringan',
                'sitting' => 'duduk',
                'sitting_alert' => 'duduk waspada (Kasbon)',
                'sitting_at_table' => 'duduk di meja',
                'talking' => 'bicara',
                'reacting' => 'bereaksi',
            ],
            'expressions' => [
                'smile' => 'senyum',
                'happy_joyful' => 'gembira',
                'sad' => 'sedih',
                'angry' => 'marah',
                'curious' => 'penasaran',
                'surprised' => 'kaget / terkejut',
                'annoyed_teasing' => 'kesal / menggoda',
                'focused_rushed' => 'fokus / buru-buru',
                'alert_watchful' => 'waspada (Kasbon)',
            ],
            'expression_cues' => [
                'smile' => ['brows' => 'relaxed_soft', 'eyes' => 'warm_soft', 'mouth' => 'gentle_smile'],
                'happy_joyful' => ['brows' => 'lifted_bright', 'eyes' => 'bright_sparkling', 'mouth' => 'open_wide_smile'],
                'sad' => ['brows' => 'inner_raised', 'eyes' => 'downcast_soft', 'mouth' => 'corners_down'],
                'angry' => ['brows' => 'sharply_furrowed', 'eyes' => 'firm_stare', 'mouth' => 'tight_firm'],
                'curious' => ['brows' => 'one_raised', 'eyes' => 'observing_focused', 'mouth' => 'slight_oh'],
                'surprised' => ['brows' => 'high_arched', 'eyes' => 'wide_open', 'mouth' => 'slightly_open_react'],
                'annoyed_teasing' => ['brows' => 'one_skeptical', 'eyes' => 'half_lidded_teasing', 'mouth' => 'smirk_holding_laugh'],
                'focused_rushed' => ['brows' => 'slightly_drawn', 'eyes' => 'focused_ahead', 'mouth' => 'determined_light_smile'],
                'alert_watchful' => ['brows' => 'attentive', 'eyes' => 'tracking_movement', 'mouth' => 'calm_closed'],
            ],
            'motion_library' => [
                'primary' => ['walk_forward', 'light_jog', 'sit_down', 'sit_relaxed', 'stand_talk', 'turn_head', 'hand_gesture', 'call_phone', 'eat', 'pay'],
                'secondary' => ['arm_swing', 'step_bounce', 'body_sway', 'head_bob', 'breathe', 'blink', 'tail_flick', 'ear_twitch', 'bell_swing', 'talk_bob', 'head_turn'],
                'environment' => ['leaves_wind', 'curtain_wind', 'dust_motes', 'dappled_leaf_shadow'],
                'camera' => ['track_character', 'slow_push_in', 'pan_follow', 'parallax_drift'],
            ],
            'locations' => [
                'gang' => [
                    'id' => 'gang', 'label' => 'Gang Celetuk', 'location' => 'kriukarta_gang_street',
                    'background' => 'nonu/kriukarta/bg/gang.png',
                    'svg_file' => 'nonu/kriukarta/svg/base/gang.svg',
                    'denah' => 'Gang sempit beraspal dengan rumah warga, pagar, dan pot tanaman; jalan membentang menuju mulut gang/warung.',
                    'props' => ['tanaman_pot', 'pagar', 'gerobak'],
                    'modes' => ['gang', 'gang_samping', 'street', 'alley'],
                ],
                'warung' => [
                    'id' => 'warung', 'label' => 'Warung Bu Taktik', 'location' => 'kriukarta_warung_table',
                    'background' => 'nonu/kriukarta/bg/warung.png',
                    'svg_file' => 'nonu/kriukarta/svg/base/warung.svg',
                    'denah' => 'Warung Bu Taktik: meja panjang di tengah-depan, bangku, rak toples kerupuk, tirai warung, papan nama WARUNG BU TAKTIK.',
                    'props' => ['meja', 'bangku', 'toples_kerupuk'],
                    'modes' => ['warung', 'dalam_warung'],
                ],
                'halaman' => [
                    'id' => 'halaman', 'label' => 'Halaman rumah warga', 'location' => 'kriukarta_home_yard',
                    'background' => 'nonu/kriukarta/bg/halaman.png',
                    'svg_file' => 'nonu/kriukarta/svg/base/halaman.svg',
                    'denah' => 'Halaman rumah warga: teras, pot tanaman, pagar rendah, dan pepohonan.',
                    'props' => ['tanaman_pot', 'bangku'],
                    'modes' => ['halaman', 'dalam_rumah', 'pos_ronda'],
                ],
            ],
            'characters' => $characters,
        ];
    }
}
