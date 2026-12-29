<?php

namespace Tests\Feature;

use App\Jobs\GenerateKriukartaEpisodeJsonJob;
use App\Jobs\RunKriukartaConceptJob;
use App\Jobs\RunNonuProjectJob;
use App\Models\KriukartaEpisode;
use App\Models\ProjectScene;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Nonu\ConceptDirector;
use App\Services\Nonu\KriukartaConcept;
use App\Services\Nonu\KriukartaEpisodeEngine;
use App\Services\Nonu\KriukartaLocationDesigner;
use App\Services\Nonu\KriukartaStudio;
use App\Services\Nonu\NonuStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KriukartaEpisodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $storage = Storage::fake('local');
        config(['filesystems.disks.local.root' => $storage->path('')]);
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA ignore_check_constraints = ON');
        }
        Queue::fake();
        $this->actingAs(User::factory()->create(['email' => 'owner@studio.local']));
        app(KriukartaStudio::class)->install();
    }

    /** @return array<string,mixed> */
    private function scene1(): array
    {
        return [
            'scene_id' => 1, 'title' => 'Jalan & Suasana Pagi di Ujung Gang',
            'purpose' => 'Suasana pagi jalan kampung, Jebri Kilat berjalan ringan memegang HP dan Kasbon duduk waspada di sudut jalan.',
            'duration_sec' => 8.0, 'status' => 'draft',
            'layout' => ['type' => 'single_pov', 'location' => 'kriukarta_gang_morning_street', 'camera' => ['shot' => 'wide_to_medium_tracking', 'motion' => 'smooth_forward_track_along_morning_alley', 'no_text_overlays' => true]],
            'environment' => ['time_of_day' => 'morning_golden_light', 'street_and_houses' => ['narrow_indonesian_neighborhood_street_and_alley'], 'warung_preview_background' => ['sign' => 'WARUNG BU TAKTIK', 'details' => 'front_table_visible_ahead']],
            'characters' => [
                ['id' => 'jebri_kilat', 'posture' => 'standing_jog_walk', 'position' => ['x' => 35, 'y' => 72, 'target' => 'toward_warung'], 'motion' => ['locomotion' => 'brisk_walk_light_jog_forward'], 'dialogue' => null],
                ['id' => 'kasbon', 'posture' => 'sitting_alert', 'position' => ['x' => 80, 'y' => 82, 'area' => 'lower_right_street_corner'], 'motion' => ['head' => 'turns_and_tracks_jebri_passing_by'], 'dialogue' => null],
            ],
            'audio' => ['voiceover' => null, 'lip_sync' => false, 'sfx' => [
                ['id' => 'brisk_footsteps_morning_road', 'description' => 'Langkah cepat Jebri di jalan pagi', 'sync' => 'steps'],
                ['id' => 'morning_breeze_and_bell', 'description' => 'Angin pagi dan gemerincing lonceng Kasbon', 'sync' => 'motion'],
            ], 'ambience' => 'lively_morning_indonesian_kampung_street'],
            'prompts' => ['visual_prompt' => 'Wide tracking shot morning street KRIUKARTA, Jebri walks with phone, Kasbon sits alert.', 'audio_motion_note' => 'Footsteps and gentle bell.'],
        ];
    }

    /** @return array<string,mixed> */
    private function lockedTemplate(): array
    {
        $res = $this->getJson('/nonu/kriukarta/episodes/template')->assertOk();
        $payload = $res->json('data');
        $payload['scenes'] = array_map(fn (array $scene) => array_merge($scene, ['status' => 'locked']), $payload['scenes']);

        return $payload;
    }

    public function test_normalize_menerima_scene_tunggal_dengan_master_bible_terkunci_dan_gerak_berlapis(): void
    {
        $payload = [
            'episode_id' => 'kriukarta-ep01', 'project' => 'KRIUKARTA', 'brand' => 'NONU Studio', 'title' => 'Pagi Kilat di Ujung Gang',
            'tagline' => 'Kotanya kecil, dramanya nggak selesai-selesai.', 'aspect_ratio' => '9:16', 'target_episode_duration_sec' => 40,
            'visual_stage' => '2D_cartoon_motion_comic_to_3D_stylized_cartoon', 'scene' => $this->scene1(),
        ];
        $res = $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($payload)])->assertOk();
        $res->assertJsonPath('data.payload.episode.episode_id', 'kriukarta-ep01')
            ->assertJsonPath('data.payload.episode.episode_number', 1)
            ->assertJsonPath('data.payload.master_bible.saga', 'KRIUKARTA')
            ->assertJsonPath('data.payload.master_bible.tagline', 'Kotanya kecil, dramanya nggak selesai-selesai.')
            ->assertJsonPath('data.payload.master_bible.character_lock.allow_new_characters', false)
            ->assertJsonPath('data.payload.master_bible.character_lock.keep_voice_consistent', true)
            ->assertJsonPath('data.payload.master_bible.dynamic_generation.locations.allow_new', true)
            ->assertJsonPath('data.payload.master_bible.dynamic_generation.audio.cache_by_hash', true)
            ->assertJsonPath('data.payload.scenes.0.title', 'Jalan & Suasana Pagi di Ujung Gang')
            ->assertJsonPath('data.payload.scenes.0.location_system.mode', 'existing')
            ->assertJsonPath('data.payload.scenes.0.location_system.archetype', 'gang')
            ->assertJsonPath('data.payload.scenes.0.characters.0.id', 'jebri_kilat')
            ->assertJsonPath('data.payload.scenes.0.characters.0.name', 'Jebri Kilat')
            ->assertJsonPath('data.payload.scenes.0.characters.0.locked_identity', true)
            ->assertJsonPath('data.payload.scenes.0.characters.0.locked_voice', true)
            ->assertJsonPath('data.payload.scenes.0.characters.0.dialogue.enabled', false)
            ->assertJsonPath('data.payload.scenes.0.characters.1.id', 'kasbon')
            ->assertJsonPath('data.payload.scenes.0.characters.1.expression', 'alert_watchful')
            ->assertJsonPath('data.payload.scenes.0.denah.setting', 'gang');
        $this->assertCount(15, $res->json('data.payload.master_bible.characters'));
        $this->assertNotEmpty($res->json('data.warnings'));
        $this->assertSame('jebri_kilat_vo_fixed', $res->json('data.payload.scenes.0.characters.0.voice_profile.voice_id'));
        $this->assertTrue($res->json('data.payload.scenes.0.characters.0.voice_profile.locked'));
        $this->assertNotEmpty($res->json('data.payload.scenes.0.beat_and_rhythm.trigger'));
        $this->assertNotEmpty($res->json('data.payload.scenes.0.prompts.svg_generation_prompt'));
        $this->assertNotEmpty($res->json('data.payload.scenes.0.prompts.visual_render_prompt'));
        $this->assertNotEmpty($res->json('data.payload.scenes.0.prompts.audio_generation_prompt'));
        $this->assertStringStartsWith('bgm_', (string) $res->json('data.payload.scenes.0.audio.backsound.cache_key'));
        $this->assertStringStartsWith('amb_', (string) $res->json('data.payload.scenes.0.audio.ambience.cache_key'));
        $this->assertNotEmpty($res->json('data.payload.scenes.0.continuity.carry_over_state.jebri_kilat'));

        $jebri = $res->json('data.payload.scenes.0.characters.0');
        $jebriPath = $jebri['motion_path'];
        $jebriLast = end($jebriPath);
        $this->assertGreaterThanOrEqual(2, count($jebriPath));
        $this->assertLessThan($jebriLast['x'], $jebri['keyframes']['start']['x']);
        $this->assertSame('right', $jebri['keyframes']['end']['facing']);
        $this->assertSame('brisk_walk_light_jog_forward', $jebri['motion']['primary']);
        $this->assertContains('step_bounce', $jebri['secondary_motion']);
        $this->assertContains('arm_swing', $jebri['secondary_motion']);
        $this->assertArrayHasKey('brows', $jebri['facial_cues']);

        $kasbon = $res->json('data.payload.scenes.0.characters.1');
        $kasbonPath = $kasbon['motion_path'];
        $kasbonLast = end($kasbonPath);
        $this->assertEqualsWithDelta($kasbonPath[0]['x'], $kasbonLast['x'], 0.01);
        $this->assertContains('tail_flick', $kasbon['secondary_motion']);
        $this->assertContains('bell_swing', $kasbon['secondary_motion']);

        $bad = $payload;
        $bad['scene']['characters'][0]['id'] = 'tokoh_tidak_ada';
        $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($bad)])
            ->assertUnprocessable()->assertJsonValidationErrors('characters');

        $empty = $payload;
        $empty['scene']['characters'] = [];
        $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($empty)])
            ->assertUnprocessable()->assertJsonValidationErrors('characters');
    }

    public function test_template_standar_lengkap_6_scene_40_detik_dengan_lokasi_dan_audio_dinamis(): void
    {
        $res = $this->getJson('/nonu/kriukarta/episodes/template')->assertOk();
        $data = $res->json('data');
        $this->assertCount(6, $data['scenes']);
        $this->assertSame(40, $data['target_episode_duration_sec']);
        $this->assertSame('komedi_kehidupan_sehari_hari', $data['episode']['genre']);
        $this->assertSame([35, 45], [$data['duration_plan_sec']['min_total'], $data['duration_plan_sec']['max_total']]);
        $this->assertSame([5, 8], $data['episode']['duration_plan_sec']['scene_range']);
        $this->assertCount(15, $data['master_bible']['characters']);
        $this->assertCount(9, $data['master_bible']['expressions']);
        $this->assertTrue($data['master_bible']['character_lock']['keep_voice_consistent']);
        $this->assertTrue($data['master_bible']['dynamic_generation']['locations']['allow_new']);
        $this->assertTrue($data['master_bible']['dynamic_generation']['audio']['allow_new_backsound']);
        $this->assertEqualsWithDelta(40.0, array_sum(array_column($data['scenes'], 'duration_sec')), 0.01);
        $this->assertSame(35, $data['master_bible']['scene_plan']['min_total_sec']);
        $this->assertSame(45, $data['master_bible']['scene_plan']['max_total_sec']);

        foreach ($data['master_bible']['characters'] as $bibleChar) {
            $this->assertTrue($bibleChar['locked']);
            $this->assertTrue($bibleChar['voice']['locked']);
            $this->assertStringEndsWith('_vo_fixed', $bibleChar['voice']['voice_id']);
        }

        foreach ($data['scenes'] as $i => $scene) {
            $this->assertSame('draft', $scene['status']);
            $this->assertGreaterThanOrEqual(5.0, $scene['duration_sec']);
            $this->assertLessThanOrEqual(8.0, $scene['duration_sec']);
            $this->assertNotEmpty($scene['characters'], 'Scene '.($i + 1).' harus punya karakter.');
            $this->assertArrayHasKey('denah', $scene);
            $this->assertArrayHasKey('continuity', $scene);
            $this->assertArrayHasKey('beat_and_rhythm', $scene);
            $this->assertArrayHasKey('location_system', $scene);
            $this->assertArrayHasKey('character_fit', $scene['location_system']);
            $this->assertArrayHasKey('fresh_design_twist', $scene['location_system']);
            $this->assertNotEmpty($scene['location_system']['svg_blueprint']['layers']);
            $this->assertNotEmpty($scene['prompts']['svg_generation_prompt']);
            $this->assertNotEmpty($scene['prompts']['visual_render_prompt']);
            $this->assertNotEmpty($scene['prompts']['audio_generation_prompt']);
            $this->assertStringStartsWith('bgm_', $scene['audio']['backsound']['cache_key']);
            $this->assertStringStartsWith('amb_', $scene['audio']['ambience']['cache_key']);
            $this->assertArrayHasKey('resolved_music_mode', $scene['audio']['backsound']);
            foreach ($scene['characters'] as $char) {
                $this->assertTrue($char['locked_identity']);
                $this->assertTrue($char['locked_voice']);
                $this->assertStringEndsWith('_vo_fixed', $char['voice_profile']['voice_id']);
                $this->assertArrayHasKey('expression', $char);
                $this->assertArrayHasKey('expression_transition', $char);
                $this->assertArrayHasKey('facial_cues', $char);
                $this->assertArrayHasKey('anchor_start', $char);
                $this->assertArrayHasKey('anchor_end', $char);
                $this->assertArrayHasKey('keyframes', $char);
                $this->assertGreaterThanOrEqual(2, count($char['motion_path']));
                $this->assertNotEmpty($char['secondary_motion']);
                $this->assertSame(['enabled', 'line', 'lip_sync'], array_keys($char['dialogue']));
                $this->assertArrayHasKey('primary', $char['motion']);
                $this->assertArrayHasKey('secondary', $char['motion']);
                $this->assertArrayHasKey('prop_action', $char['motion']);
            }
        }

        $s1 = $data['scenes'][0];
        $this->assertSame('create_new', $s1['location_system']['mode']);
        $this->assertSame('gang', $s1['location_system']['archetype']);
        $this->assertSame('gang_celetuk_ujung_pagi_ep01', $s1['location_system']['location_id']);
        $this->assertSame('nonu/kriukarta/svg/ep01/gang_celetuk_ujung_pagi_ep01.svg', $s1['location_system']['svg_blueprint']['svg_file']);
        $this->assertTrue($s1['location_system']['svg_blueprint']['generate_svg_if_missing']);
        $this->assertArrayHasKey('gang_start', $s1['location_system']['svg_blueprint']['denah']['zones']);
        $this->assertNotEmpty($s1['beat_and_rhythm']['trigger']);
        $this->assertEqualsWithDelta(0.6, $s1['beat_and_rhythm']['anticipation_sec'], 0.001);
        $jebri = collect($s1['characters'])->firstWhere('id', 'jebri_kilat');
        $jPath = $jebri['motion_path'];
        $this->assertSame('light_jog', $jebri['posture']);
        $this->assertSame('gang_start', $jebri['anchor_start']);
        $this->assertSame('gang_end', $jebri['anchor_end']);
        $this->assertSame('focused_rushed', $jebri['expression']);
        $this->assertSame('curious', $jebri['expression_transition']['to']);
        $this->assertEqualsWithDelta(0.75, $jebri['expression_transition']['at_progress'], 0.001);
        $this->assertEqualsWithDelta(22.0, $jebri['keyframes']['start']['x'], 0.01);
        $this->assertEqualsWithDelta(48.0, $jebri['keyframes']['end']['x'], 0.01);
        $this->assertEqualsWithDelta(0.68, $jebri['keyframes']['start']['scale'], 0.001);
        $this->assertEqualsWithDelta(1.0, $jebri['keyframes']['end']['scale'], 0.001);
        $this->assertCount(3, $jPath);
        $this->assertSame('enter_from_gang_light_jog', $jPath[0]['action']);
        $this->assertContains('step_bounce', $jebri['secondary_motion']);
        $this->assertContains('arm_swing', $jebri['secondary_motion']);
        $this->assertContains('breathe', $jebri['secondary_motion']);
        $this->assertFalse($jebri['dialogue']['enabled']);
        $kasbon = collect($s1['characters'])->firstWhere('id', 'kasbon');
        $this->assertSame('alert_watchful', $kasbon['expression']);
        $this->assertSame('curious', $kasbon['expression_transition']['to']);
        $this->assertSame('kasbon_corner', $kasbon['anchor_end']);
        $this->assertSame(1, $s1['scene_number']);

        $this->assertSame('existing', $data['scenes'][1]['location_system']['mode']);
        $this->assertSame('warung', $data['scenes'][1]['location_system']['archetype']);
        $this->assertSame('kriukarta_warung_table', $data['scenes'][1]['layout']['location']);
        $this->assertContains('meja', $data['scenes'][1]['props']);
        $this->assertSame('create_new', $data['scenes'][2]['location_system']['mode']);
        $this->assertSame('halaman', $data['scenes'][2]['location_system']['archetype']);
        $this->assertSame('phone_ring_home', $data['scenes'][2]['audio']['sfx'][0]['id']);
        $this->assertSame('dering', $data['scenes'][2]['audio']['sfx'][0]['resolved_sound']);

        // Template kanonik, idempoten, dan tanpa warning saat divalidasi ulang.
        $val = $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($data)])->assertOk();
        $this->assertSame([], $val->json('data.warnings'));
        $this->assertSame($data, $val->json('data.payload'));
    }

    public function test_render_episode_utuh_butuh_locked_tapi_durasi_dan_jumlah_scene_fleksibel(): void
    {
        $draft = $this->getJson('/nonu/kriukarta/episodes/template')->json('data');
        $store = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($draft)])->assertCreated();
        $episodeId = $store->json('data.id');
        $store->assertJsonPath('data.all_locked', false)
            ->assertJsonPath('data.duration_ok', true)
            ->assertJsonPath('data.target_ok', true)
            ->assertJsonPath('data.can_render', false);

        $this->postJson('/nonu/kriukarta/episodes/'.$episodeId.'/render', ['caption' => 'burned_and_srt', 'title_mode' => 'hook', 'idempotency_key' => 'lock-gate-1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scenes');

        $locked = $this->lockedTemplate();
        $updated = $this->patchJson('/nonu/kriukarta/episodes/'.$episodeId, ['json' => json_encode($locked)])->assertOk();
        $updated->assertJsonPath('data.all_locked', true)
            ->assertJsonPath('data.can_render', true)
            ->assertJsonPath('data.payload.scenes.0.status', 'locked');

        // Durasi di luar 35–45 dtk (2 scene = 14 dtk) tetap boleh dirender selama semua locked (min 5 dtk).
        $short = $locked;
        $short['episode']['episode_id'] = 'kriukarta-ep-short';
        $short['episode_id'] = 'kriukarta-ep-short';
        $short['scenes'] = array_slice($short['scenes'], 0, 2);
        $shortRes = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($short)])->assertCreated();
        $shortRes->assertJsonPath('data.scene_count', 2)
            ->assertJsonPath('data.duration_ok', true)
            ->assertJsonPath('data.target_ok', false)
            ->assertJsonPath('data.can_render', true);
        $this->postJson('/nonu/kriukarta/episodes/'.$shortRes->json('data.id').'/render', ['caption' => 'burned_and_srt', 'title_mode' => 'hook', 'idempotency_key' => 'short-ok-1'])
            ->assertStatus(202);

        // Lebih dari 6 scene (8 scene = 54 dtk) juga boleh dirender utuh.
        $eight = $locked;
        $eight['episode']['episode_id'] = 'kriukarta-ep-8';
        $eight['episode_id'] = 'kriukarta-ep-8';
        $extraBase = $locked['scenes'][0];
        foreach ([7, 8] as $n) {
            $extra = $extraBase;
            $extra['scene_id'] = $n;
            $extra['scene_number'] = $n;
            $extra['title'] = 'Scene Tambahan '.$n;
            $extra['status'] = 'locked';
            $eight['scenes'][] = $extra;
        }
        $eightRes = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($eight)])->assertCreated();
        $eightRes->assertJsonPath('data.scene_count', 8)
            ->assertJsonPath('data.duration_ok', true)
            ->assertJsonPath('data.target_ok', false)
            ->assertJsonPath('data.all_locked', true)
            ->assertJsonPath('data.can_render', true);
        $this->postJson('/nonu/kriukarta/episodes/'.$eightRes->json('data.id').'/render', ['caption' => 'burned_and_srt', 'title_mode' => 'hook', 'idempotency_key' => 'eight-ok-1'])
            ->assertStatus(202);
        $this->assertCount(2, Queue::pushed(RunKriukartaConceptJob::class));
    }

    public function test_preview_scene_bisa_dirender_per_scene_walau_scene_lain_masih_draft(): void
    {
        $draft = $this->getJson('/nonu/kriukarta/episodes/template')->json('data');
        $store = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($draft)])->assertCreated();
        $episodeId = $store->json('data.id');

        $preview = $this->postJson('/nonu/kriukarta/episodes/'.$episodeId.'/preview-scene', [
            'scene_index' => 0, 'caption' => 'burned_and_srt', 'title_mode' => 'hook', 'idempotency_key' => 'preview-1',
        ])->assertStatus(202);
        $projectId = $preview->json('data.id');
        $this->assertNotNull($projectId);
        $this->assertStringContainsString('Preview S1', (string) $preview->json('data.title'));
        $job = Queue::pushed(RunKriukartaConceptJob::class)->first();
        $this->assertNotNull($job);
        $this->assertTrue((bool) ($job->input['preview'] ?? false));
        $this->assertSame(0, $job->input['preview_scene_index'] ?? null);
        $this->assertArrayNotHasKey('kriukarta_episode_id', $job->input);

        $job->handle(app(KriukartaConcept::class));
        $project = VideoProject::findOrFail($projectId);
        $this->assertStringContainsString('Preview S1', $project->title);
        $this->assertSame(0, $project->options['preview']['scene_index'] ?? null);
        $this->assertSame($episodeId, $project->options['preview']['episode_id'] ?? null);
        $this->assertSame(1, $project->scenes()->count());
        $hf = $project->options['artwork']['hyperframes']['scenes'];
        $this->assertCount(1, $hf);
        $this->assertSame('nonu/kriukarta/bg/dynamic/gang_celetuk_ujung_pagi_ep01.png', $hf[0]['background']);
        $this->assertSame('remotion', $project->options['artwork']['renderer']);
        Queue::assertPushed(RunNonuProjectJob::class, fn ($j) => $j->projectId === $projectId);

        // Preview tidak mengubah status/link render episode utuh.
        $episode = KriukartaEpisode::findOrFail($episodeId);
        $this->assertNull($episode->rendered_project_id);
        $this->assertSame('draft', $episode->status);
        $this->postJson('/nonu/kriukarta/episodes/'.$episodeId.'/preview-scene', ['scene_index' => 99])
            ->assertUnprocessable()->assertJsonValidationErrors('scene_index');
    }

    public function test_generate_dengan_qwen_menghasilkan_json_episode_dengan_lokasi_dinamis(): void
    {
        $plan = [
            'title' => 'Pagi Kilat di Ujung Gang', 'logline' => 'Pagi di Gang Celetuk.', 'source' => 'test',
            'scenes' => [
                ['title' => 'Pagi di Gang', 'setting' => 'gang', 'duration_sec' => 8.0, 'fx' => '',
                    'action' => 'Jebri Kilat berjalan ringan memegang HP, Kasbon duduk waspada di sudut jalan.',
                    'cast' => ['Jebri Kilat', 'Kasbon'], 'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'Pagi, Gang Celetuk!']]],
                ['title' => 'Telepon di Warung', 'setting' => 'warung', 'duration_sec' => 8.0, 'fx' => '',
                    'action' => 'Di warung, Jebri duduk di meja, HP bergetar. Bu Taktik berdiri menelepon Nala. Kasbon menyuap bakwan. Jebri membayar koin.',
                    'cast' => ['Jebri Kilat', 'Bu Taktik', 'Kasbon'],
                    'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'Bu, HP-ku bergetar!'], ['speaker' => 'Bu Taktik', 'words' => 'Tenang, aku menelepon Nala.']]],
                ['title' => 'Telepon di Halaman', 'setting' => 'halaman', 'duration_sec' => 8.0, 'fx' => '',
                    'action' => 'Nala mengangkat telepon di halaman, Pipit menunjuk ponsel.',
                    'cast' => ['Nala Nalar', 'Pipit Poin'],
                    'lines' => [['speaker' => 'Nala Nalar', 'words' => 'Halo?'], ['speaker' => 'Pipit Poin', 'words' => 'Itu dari warung!']]],
                ['title' => 'Salah Sambung', 'setting' => 'warung', 'duration_sec' => 8.0, 'fx' => '',
                    'action' => 'Jebri duduk di meja memegang HP bergetar, Bu Taktik bingung.',
                    'cast' => ['Jebri Kilat', 'Bu Taktik'],
                    'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'Salah sambung!'], ['speaker' => 'Bu Taktik', 'words' => 'Lho, kok bisa?']]],
                ['title' => 'Punchline', 'setting' => 'warung', 'duration_sec' => 8.0, 'fx' => '',
                    'action' => 'Bu Taktik tertawa menunjuk HP Jebri, Kasbon mengeong di meja.',
                    'cast' => ['Jebri Kilat', 'Bu Taktik', 'Kasbon'],
                    'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'Besok pakai telepon kaleng.'], ['speaker' => 'Bu Taktik', 'words' => 'Itu lebih cepat nyambung!']]],
            ],
        ];
        $this->mock(ConceptDirector::class, function ($mock) use ($plan) {
            $mock->shouldReceive('generateCompact')->once()->andReturn($plan);
        });
        $badDuration = $this->postJson('/nonu/kriukarta/episodes/generate', [
            'title' => 'Pagi Kilat di Ujung Gang', 'concept' => 'Pagi di Gang Celetuk, Jebri berjalan dengan HP, Kasbon duduk waspada.', 'duration_sec' => 15, 'aspect_ratio' => '9:16',
        ]);
        $badDuration->assertUnprocessable()->assertJsonValidationErrors('duration_sec');

        $res = $this->postJson('/nonu/kriukarta/episodes/generate', [
            'title' => 'Pagi Kilat di Ujung Gang', 'concept' => 'Pagi di Gang Celetuk, Jebri berjalan dengan HP, Kasbon duduk waspada.', 'duration_sec' => 40, 'aspect_ratio' => '9:16',
        ])->assertStatus(202);
        $job = Queue::pushed(GenerateKriukartaEpisodeJsonJob::class)->first();
        $this->assertNotNull($job);
        $job->handle(app(KriukartaEpisodeEngine::class));
        $episode = KriukartaEpisode::findOrFail($res->json('data.id'));
        $this->assertSame('ready', $episode->status);
        $payload = $episode->payload;
        $this->assertSame('9:16', $payload['aspect_ratio']);
        $this->assertSame(40, $payload['target_episode_duration_sec']);
        $this->assertCount(5, $payload['scenes']);
        $this->assertEqualsWithDelta(40.0, array_sum(array_column($payload['scenes'], 'duration_sec')), 0.01);
        $this->assertCount(15, $payload['master_bible']['characters']);
        $this->assertArrayHasKey('episode', $payload);
        $this->assertTrue($payload['master_bible']['character_lock']['keep_voice_consistent']);

        $s1 = $payload['scenes'][0];
        $this->assertSame('create_new', $s1['location_system']['mode']);
        $this->assertSame('gang', $s1['location_system']['archetype']);
        $this->assertSame($s1['location_system']['location_id'], $s1['layout']['location']);
        $this->assertStringStartsWith('gang_', $s1['location_system']['location_id']);
        $this->assertNotEmpty($s1['location_system']['svg_blueprint']['svg_file']);
        $this->assertNotEmpty($s1['location_system']['svg_blueprint']['denah']['zones']);
        $this->assertNotEmpty($s1['location_system']['svg_blueprint']['denah']['paths']);
        $this->assertSame('draft', $s1['status']);
        $this->assertSame('jebri_kilat', $s1['characters'][0]['id']);
        $this->assertSame('light_jog', $s1['characters'][0]['posture']);
        $this->assertTrue($s1['characters'][0]['locked_identity']);
        $this->assertTrue($s1['characters'][0]['locked_voice']);
        $this->assertStringEndsWith('_vo_fixed', $s1['characters'][0]['voice_profile']['voice_id']);
        $this->assertCount(3, $s1['characters'][0]['motion_path']);
        $this->assertEqualsWithDelta(0.74, $s1['characters'][0]['motion_path'][0]['scale'], 0.001);
        $this->assertContains('step_bounce', $s1['characters'][0]['secondary_motion']);
        $this->assertNotEmpty($s1['characters'][0]['anchor_start']);
        $this->assertNotEmpty($s1['characters'][0]['facial_cues']);
        $this->assertTrue($s1['characters'][0]['dialogue']['enabled']);
        $this->assertNotEmpty($s1['prompts']['visual_prompt']);
        $this->assertStringContainsString('locked identity', $s1['prompts']['visual_render_prompt']);
        $this->assertNotEmpty($s1['beat_and_rhythm']['trigger']);
        $this->assertStringStartsWith('bgm_', $s1['audio']['backsound']['cache_key']);
        $sfx1 = array_column($s1['audio']['sfx'], 'id');
        $this->assertContains('brisk_footsteps', $sfx1);
        $this->assertSame('langkah', collect($s1['audio']['sfx'])->firstWhere('id', 'brisk_footsteps')['resolved_sound']);

        $s2 = $payload['scenes'][1];
        $this->assertSame('create_new', $s2['location_system']['mode']);
        $this->assertSame('warung', $s2['location_system']['archetype']);
        $this->assertContains('meja', $s2['props']);
        $this->assertSame('warung', $s2['denah']['setting']);
        $sfx2 = array_column($s2['audio']['sfx'], 'id');
        $this->assertContains('phone_vibrate', $sfx2);
        $this->assertContains('bakwan_bite', $sfx2);
        $this->assertContains('coin_payment', $sfx2);
        $this->assertTrue($s2['characters'][0]['dialogue']['enabled']);
        $this->assertStringStartsWith('bgm_', $s2['audio']['backsound']['cache_key']);
        $this->assertNotSame($payload['scenes'][0]['location_system']['location_id'], $payload['scenes'][3]['location_system']['location_id']);
    }

    public function test_simpan_kunci_semua_dan_proses_menghasilkan_lokasi_dinamis_ilustrasi_voice(): void
    {
        $store = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($this->lockedTemplate())])->assertCreated();
        $episodeId = $store->json('data.id');
        $store->assertJsonPath('data.all_locked', true)
            ->assertJsonPath('data.duration_ok', true)
            ->assertJsonPath('data.payload.scenes.0.status', 'locked');

        $render = $this->postJson('/nonu/kriukarta/episodes/'.$episodeId.'/render', ['caption' => 'burned_and_srt', 'title_mode' => 'hook', 'idempotency_key' => 'ep-test-1'])->assertStatus(202);
        $projectId = $render->json('data.id');
        $job = Queue::pushed(RunKriukartaConceptJob::class)->first();
        $this->assertNotNull($job);
        $job->handle(app(KriukartaConcept::class));

        $project = VideoProject::findOrFail($projectId);
        $this->assertSame('2d_cartoon', $project->visual_style);
        $this->assertSame('9:16', $project->options['ratio']);
        $this->assertSame('remotion', $project->options['artwork']['renderer']);
        $this->assertSame('komedi', $project->options['music_mode']);
        $this->assertCount(6, $project->options['artwork']['audio_design']);
        $hf = $project->options['artwork']['hyperframes']['scenes'];
        $this->assertCount(6, $hf);
        $this->assertSame(6, $project->scenes()->count());

        // Scene 1: lokasi create_new (gang dinamis), SVG + PNG dibuat otomatis.
        $dynamicBg = 'nonu/kriukarta/bg/dynamic/gang_celetuk_ujung_pagi_ep01.png';
        $dynamicSvg = 'nonu/kriukarta/svg/ep01/gang_celetuk_ujung_pagi_ep01.svg';
        $this->assertSame($dynamicBg, $hf[0]['background']);
        $this->assertFileExists(NonuStorage::abs($dynamicBg));
        $this->assertFileExists(NonuStorage::abs($dynamicSvg));
        $svg = (string) file_get_contents(NonuStorage::abs($dynamicSvg));
        foreach (['id="bg-far"', 'id="bg-mid"', 'id="props-detail"', 'id="fresh-design-twist"', 'id="motion-paths"', 'id="anchors"', 'data-character-fit="jebri_kilat,kasbon"', 'data-location-id="gang_celetuk_ujung_pagi_ep01"'] as $needle) {
            $this->assertStringContainsString($needle, $svg);
        }
        $this->assertSame('create_new', $hf[0]['location']['mode']);
        $this->assertFalse($hf[0]['table']);
        $this->assertSame('left', $hf[0]['parallax']['dir']);
        $this->assertContains('leaves_wind', $hf[0]['environment_motion']);
        $this->assertSame([], $hf[0]['beats']);
        $layers = collect($hf[0]['layers'])->keyBy('name');
        $this->assertEqualsWithDelta(0.36, $layers['Jebri Kilat']['x'], 0.001);
        $this->assertEqualsWithDelta(0.51, $layers['Jebri Kilat']['bottom'], 0.001);
        $this->assertCount(3, $layers['Jebri Kilat']['motion_path']);
        $this->assertEqualsWithDelta(0.22, $layers['Jebri Kilat']['motion_path'][0]['x'], 0.001);
        $this->assertEqualsWithDelta(0.48, $layers['Jebri Kilat']['motion_path'][2]['x'], 0.001);
        $this->assertEqualsWithDelta(0.68, $layers['Jebri Kilat']['motion_path'][0]['scale'], 0.001);
        $this->assertEqualsWithDelta(1.0, $layers['Jebri Kilat']['motion_path'][2]['scale'], 0.001);
        $this->assertContains('step_bounce', $layers['Jebri Kilat']['secondary']);
        $this->assertContains('arm_swing', $layers['Jebri Kilat']['secondary']);
        $this->assertContains('breathe', $layers['Jebri Kilat']['secondary']);
        $this->assertSame('focused_rushed', $layers['Jebri Kilat']['expression']);
        $this->assertSame('curious', $layers['Jebri Kilat']['expression_transition']['to']);
        $this->assertFalse($layers['Jebri Kilat']['flip']);
        $this->assertEqualsWithDelta(0.82, $layers['Kasbon']['x'], 0.001);
        $this->assertSame('duduk', $layers['Kasbon']['posture']);
        $this->assertSame('alert_watchful', $layers['Kasbon']['expression']);
        $this->assertContains('tail_flick', $layers['Kasbon']['secondary']);
        $this->assertContains('bell_swing', $layers['Kasbon']['secondary']);

        // Scene 2: warung existing + meja depan, Jebri duduk, aksi getar/telepon/makan/bayar.
        $this->assertSame('nonu/kriukarta/bg/warung.png', $hf[1]['background']);
        $this->assertSame('existing', $hf[1]['location']['mode']);
        $this->assertTrue($hf[1]['table']);
        $this->assertSame('push_in', $hf[1]['parallax']['dir']);
        $layers2 = collect($hf[1]['layers'])->keyBy('name');
        $this->assertSame('duduk', $layers2['Jebri Kilat']['posture']);
        $this->assertSame('surprised', $layers2['Jebri Kilat']['expression']);
        $typesAll = collect($hf)->flatMap(fn ($s) => array_column($s['actions'], 'type'));
        $this->assertContains('phone_buzz', $typesAll);
        $this->assertContains('call_split', $typesAll);
        $this->assertContains('eat', $typesAll);
        $this->assertContains('pay', $typesAll);

        // Scene 3 juga create_new (halaman dinamis), sedangkan scene 4-6 memakai warung existing.
        $this->assertSame('nonu/kriukarta/bg/dynamic/halaman_nala_pipit_ep01.png', $hf[2]['background']);
        $this->assertFileExists(NonuStorage::abs($hf[2]['background']));
        $this->assertSame('nonu/kriukarta/svg/ep01/halaman_nala_pipit_ep01.svg', $hf[2]['location']['svg']);
        $this->assertSame('existing', $hf[3]['location']['mode']);

        $sounds = array_column($project->options['artwork']['sfx_cues'], 'sound');
        foreach (['langkah', 'kring', 'getar', 'dering', 'gigit', 'koin'] as $sound) {
            $this->assertContains($sound, $sounds);
        }

        $first = $project->scenes()->orderBy('scene_order')->first();
        $this->assertFileExists(NonuStorage::abs($first->illustration_image_path));
        $this->assertSame(6, ProjectScene::count());
        Queue::assertPushed(RunNonuProjectJob::class, fn ($j) => $j->projectId === $projectId);
        $episode = KriukartaEpisode::findOrFail($episodeId);
        $this->assertSame($projectId, $episode->rendered_project_id);
        $this->assertSame('locked', $episode->payload['scenes'][0]['status']);
        $this->assertArrayHasKey('master_bible', $episode->payload);
    }

    public function test_lokasi_interior_dinamis_kunci_suara_dan_cache_audio(): void
    {
        $scene = [
            'scene_id' => 1, 'scene_number' => 1, 'title' => 'Ruang Tamu Cak Murdi',
            'purpose' => 'Di dalam rumah, Cak Murdi duduk santai di sofa dan menegur Jebri yang berlari cepat; Kasbon duduk waspada di sudut ruangan.',
            'duration_sec' => 7.0, 'status' => 'draft',
            'continuity' => ['from_prev_scene' => null, 'to_next_scene' => 'Mereka lanjut ke dapur untuk mencari camilan.'],
            'beat_and_rhythm' => [
                'trigger' => 'Pintu rumah terbuka dan Jebri melintas cepat di ruang tamu.',
                'anticipation_sec' => 0.5,
                'anticipation' => 'Cak Murdi menoleh dari sofa dan mengangkat tangan menegur.',
                'main_action' => 'Cak Murdi berbicara santai sementara Kasbon mengikuti gerak Jebri.',
                'follow_through_and_payoff' => 'Jebri melambat; keduanya siap pindah ke dapur.',
                'micro_pause_sec' => 0.25, 'pacing' => 'conversational', 'camera_variety_note' => 'Medium shot dalam ruangan dengan parallax lampu.',
            ],
            'location_system' => [
                'mode' => 'create_new', 'archetype' => 'dalam_rumah', 'location_id' => 'rumah_cak_murdi_ruang_tamu_v1',
                'label' => 'Ruang Tamu Rumah Cak Murdi', 'space_type' => 'interior_home_living_room',
                'character_fit' => [
                    'featured_characters' => ['cak_murdi', 'kasbon'],
                    'design_adaptation' => 'Sofa santai menghadap meja tamu untuk Cak Murdi, karpet rendah untuk Kasbon, jendela dengan tirai dan lampu hangat.',
                ],
                'svg_blueprint' => [
                    'svg_file' => 'nonu/kriukarta/svg/dynamic/rumah_cak_murdi_ruang_tamu_v1.svg',
                    'generate_svg_if_missing' => true,
                    'viewBox' => '0 0 1080 1920',
                    'layout_style' => 'interior_cutaway_and_zones',
                    'layers' => [
                        ['id' => 'bg-far', 'desc' => 'Dinding ruang tamu, jendela, tirai, dan pintu', 'visible' => true],
                        ['id' => 'bg-mid', 'desc' => 'Sofa, meja tamu, karpet, dan rak buku', 'visible' => true],
                        ['id' => 'props-detail', 'desc' => 'Bantal sofa, cangkir, dan alas Kasbon', 'visible' => true],
                        ['id' => 'motion-paths', 'desc' => 'Jalur gerak di ruang tamu', 'visible' => false],
                        ['id' => 'anchors', 'desc' => 'Titik duduk Cak Murdi dan Kasbon', 'visible' => false],
                    ],
                    'denah' => [
                        'summary' => 'Ruang tamu rumah: sofa santai di tengah-kiri, meja tamu di depan, sudut Kasbon di kanan bawah.',
                        'zones' => [
                            'sofa_santai' => ['x' => 58, 'y' => 66, 'type' => 'sit_relaxed_or_table'],
                            'mascot_spot' => ['x' => 82, 'y' => 82, 'type' => 'sitting_alert'],
                        ],
                        'paths' => [],
                    ],
                ],
                'fresh_design_twist' => [
                    'camera_angle' => 'interior_medium_three_quarter_with_lamp_parallax',
                    'lighting_mood' => 'warm_evening_lamp_glow_with_curtain_wind',
                    'new_visual_idea' => 'Tirai jendela bergoyang pelan dan cahaya lampu hangat membentuk bayangan lembut di sofa.',
                ],
            ],
            'layout' => [
                'type' => 'single_pov',
                'split_screen' => ['enabled' => false, 'orientation' => 'left_right', 'left_character' => null, 'right_character' => null, 'divider_style' => 'clean_vertical_line'],
                'camera' => ['shot' => 'medium', 'motion' => 'slow_push_in_with_lamp_parallax', 'parallax_strength' => 'medium', 'no_text_overlays' => true],
            ],
            'environment' => ['time_of_day' => 'sunset_evening', 'street_and_houses' => ['ruang_tamu', 'sofa', 'jendela_tirai']],
            'props' => ['sofa', 'meja_tamu'],
            'characters' => [
                [
                    'id' => 'cak_murdi', 'locked_identity' => true, 'locked_voice' => true,
                    'posture' => 'sitting', 'anchor_start' => 'sofa_santai', 'anchor_end' => 'sofa_santai',
                    'expression' => 'annoyed_teasing',
                    'expression_transition' => ['from' => 'annoyed_teasing', 'to' => 'smile', 'at_progress' => 0.7],
                    'facial_cues' => ['brows' => 'one_skeptical', 'eyes' => 'teasing_glance', 'mouth' => 'smirk_holding_laugh'],
                    'motion' => ['primary' => 'sit_and_turn_head_with_hand_gesture', 'secondary' => ['head_bob', 'breathe', 'body_sway', 'talk_bob'], 'prop_action' => null],
                    'dialogue' => ['enabled' => true, 'line' => 'Pagi-pagi lari melulu, emang dikejar apaan?', 'lip_sync' => true],
                ],
                [
                    'id' => 'kasbon', 'locked_identity' => true, 'locked_voice' => true,
                    'posture' => 'sitting_alert', 'anchor_start' => 'mascot_spot', 'anchor_end' => 'mascot_spot',
                    'expression' => 'alert_watchful',
                    'expression_transition' => ['from' => 'alert_watchful', 'to' => 'curious', 'at_progress' => 0.5],
                    'facial_cues' => ['eyes' => 'tracking_jebri', 'ears_and_whiskers' => 'attentive_subtle_twitch', 'mouth' => 'calm_closed'],
                    'motion' => ['primary' => 'turn_head_tracking_action', 'secondary' => ['tail_flick', 'ear_twitch', 'bell_swing', 'breathe'], 'prop_action' => null],
                    'dialogue' => ['enabled' => false, 'line' => null, 'lip_sync' => false],
                ],
            ],
            'audio' => [
                'allow_new_backsound' => true, 'allow_new_sfx' => true,
                'backsound' => ['mode' => 'generate_new', 'prompt_hint' => 'Musik misteri tegang kecil bernuansa komedi saat teguran awal, mudah di-ducking', 'ducking_enabled' => true],
                'ambience' => ['mode' => 'generate_new', 'prompt_hint' => 'Suasana dalam rumah malam: jam dinding berdetak, kayu berderit pelan, angin di tirai'],
                'sfx' => [
                    ['id' => 'chair_cloth_shift', 'description' => 'Kain sofa bergeser saat Cak Murdi menoleh', 'sync_to' => 'cak_murdi_gesture'],
                    ['id' => 'bell_tiny_chime', 'description' => 'Lonceng Kasbon berdering halus', 'sync_to' => 'kasbon_head_turn'],
                ],
                'voiceover' => null,
            ],
        ];
        $payload = [
            'episode_meta' => [
                'saga' => 'KRIUKARTA', 'brand' => 'NONU Studio', 'episode_number' => 1, 'episode_id' => 'kriukarta-ep-interior',
                'title' => 'Pagi Kilat di Ruang Tamu', 'tagline' => 'Kotanya kecil, dramanya nggak selesai-selesai.',
                'genre' => 'komedi_kehidupan_sehari_hari', 'aspect_ratio' => '9:16',
                'duration_plan_sec' => ['min_total' => 35, 'max_total' => 45, 'ideal_total' => 40, 'scene_range' => [5, 8]],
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
            'scene' => $scene,
        ];
        $res = $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($payload)])->assertOk();
        $data = $res->json('data.payload');
        $this->assertSame('kriukarta-ep-interior', $data['episode']['episode_id']);
        $this->assertSame('dalam_rumah', $data['scenes'][0]['location_system']['archetype']);
        $this->assertSame('create_new', $data['scenes'][0]['location_system']['mode']);
        $this->assertSame('interior_cutaway_and_zones', $data['scenes'][0]['location_system']['svg_blueprint']['layout_style']);
        $this->assertSame(['cak_murdi', 'kasbon'], $data['scenes'][0]['location_system']['character_fit']['featured_characters']);
        $this->assertSame('Cak Murdi', $data['scenes'][0]['characters'][0]['name']);
        $this->assertTrue($data['scenes'][0]['characters'][0]['locked_identity']);
        $this->assertTrue($data['scenes'][0]['characters'][0]['locked_voice']);
        $this->assertSame('cak_murdi_vo_fixed', $data['scenes'][0]['characters'][0]['voice_profile']['voice_id']);
        $this->assertNotEmpty($data['scenes'][0]['characters'][0]['voice_profile']['eleven_voice_id']);
        $this->assertSame('annoyed_teasing', $data['scenes'][0]['characters'][0]['expression']);
        $this->assertSame('smile', $data['scenes'][0]['characters'][0]['expression_transition']['to']);
        $this->assertSame('sofa_santai', $data['scenes'][0]['characters'][0]['anchor_start']);
        $this->assertEqualsWithDelta(58.0, $data['scenes'][0]['characters'][0]['keyframes']['start']['x'], 0.01);
        $this->assertTrue($data['scenes'][0]['characters'][0]['dialogue']['enabled']);
        $this->assertSame('alert_watchful', $data['scenes'][0]['characters'][1]['expression']);
        $audio = $data['scenes'][0]['audio'];
        $this->assertStringStartsWith('bgm_', $audio['backsound']['cache_key']);
        $this->assertStringStartsWith('amb_', $audio['ambience']['cache_key']);
        $this->assertSame('misteri', $audio['backsound']['resolved_music_mode']);
        $this->assertSame('indoor_warung', $audio['ambience']['resolved_profile']);
        $this->assertNull($audio['sfx'][0]['resolved_sound'] ?? null);
        $this->assertSame('kring', $audio['sfx'][1]['resolved_sound']);
        $this->assertCount(2, $audio['voice_locks']);
        $this->assertSame('cak_murdi_vo_fixed', $audio['voice_locks'][0]['voice_id']);
        $this->assertNotEmpty($data['scenes'][0]['characters'][0]['facial_cues']);
        $this->assertArrayHasKey('eyes', $data['scenes'][0]['characters'][1]['facial_cues']);
        $this->assertNotEmpty($data['scenes'][0]['prompts']['svg_generation_prompt']);
        $this->assertNotEmpty($data['scenes'][0]['prompts']['visual_render_prompt']);
        $this->assertNotEmpty($data['scenes'][0]['prompts']['audio_generation_prompt']);
        $this->assertNotEmpty($data['scenes'][0]['beat_and_rhythm']['camera_variety_note']);

        // Cache by hash deterministik + berubah saat prompt berubah.
        $res2 = $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($payload)])->assertOk();
        $this->assertSame($audio['backsound']['cache_key'], $res2->json('data.payload.scenes.0.audio.backsound.cache_key'));
        $payload2 = $payload;
        $payload2['scene']['audio']['backsound']['prompt_hint'] = 'Musik lembut sedih kalem untuk penutup';
        $res3 = $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode($payload2)])->assertOk();
        $this->assertNotSame($audio['backsound']['cache_key'], $res3->json('data.payload.scenes.0.audio.backsound.cache_key'));
        $this->assertSame('soft', $res3->json('data.payload.scenes.0.audio.backsound.resolved_music_mode'));

        // Generator SVG + PNG lokasi interior (mode create_new) dan reuse cache.
        $loc = $data['scenes'][0]['location_system'];
        $designer = app(KriukartaLocationDesigner::class);
        $design = $designer->ensure($loc, 'dalam_rumah');
        $this->assertSame('create_new', $design['mode']);
        $this->assertSame('rumah_cak_murdi_ruang_tamu_v1', $design['location_id']);
        $this->assertSame('nonu/kriukarta/bg/dynamic/rumah_cak_murdi_ruang_tamu_v1.png', $design['background_rel']);
        $this->assertFileExists(NonuStorage::abs($design['background_rel']));
        $this->assertFileExists(NonuStorage::abs($design['svg_rel']));
        $this->assertGreaterThan(5000, filesize(NonuStorage::abs($design['background_rel'])));
        $svg = (string) file_get_contents(NonuStorage::abs($design['svg_rel']));
        foreach (['id="bg-far"', 'id="bg-mid"', 'id="props-detail"', 'id="fresh-design-twist"', 'id="motion-paths"', 'id="anchors"', 'data-character-fit="cak_murdi,kasbon"', '8c62c9', 'sofa_santai'] as $needle) {
            $this->assertStringContainsString($needle, $svg);
        }
        $again = $designer->ensure($loc, 'dalam_rumah');
        $this->assertFalse($again['generated']);
        $this->assertSame($design['background_rel'], $again['background_rel']);
        $existingLoc = $loc;
        $existingLoc['mode'] = 'existing';
        $reuse = $designer->ensure($existingLoc, 'dalam_rumah');
        $this->assertSame($design['background_rel'], $reuse['background_rel']);
        $base = $designer->ensure(['mode' => 'existing', 'archetype' => 'warung', 'location_id' => 'kriukarta_warung_table'], 'warung');
        $this->assertSame('nonu/kriukarta/bg/warung.png', $base['background_rel']);
        $this->assertFileExists(NonuStorage::abs('nonu/kriukarta/svg/base/warung.svg'));
    }

    public function test_scene_bisa_dihapus_semua_lalu_diisi_ulang(): void
    {
        $template = $this->getJson('/nonu/kriukarta/episodes/template')->json('data');
        $store = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($template)])->assertCreated();
        $episodeId = $store->json('data.id');

        // Hapus semua scene (termasuk yang berstatus locked) → tersimpan sebagai draft kosong.
        $empty = $template;
        $empty['scenes'] = [];
        $cleared = $this->patchJson('/nonu/kriukarta/episodes/'.$episodeId, ['json' => json_encode($empty)])->assertOk();
        $cleared->assertJsonPath('data.payload.scenes', [])
            ->assertJsonPath('data.scene_count', 0)
            ->assertJsonPath('data.can_render', false);
        $this->assertNotEmpty($cleared->json('data.warnings'));

        $this->postJson('/nonu/kriukarta/episodes/'.$episodeId.'/render', ['caption' => 'burned_and_srt', 'title_mode' => 'hook', 'idempotency_key' => 'empty-scene-render'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scenes');

        // Isi ulang dengan scene baru (scene 1) → bisa disimpan dan dinormalkan.
        $fresh = $this->scene1();
        $fresh['duration_sec'] = 7.0;
        $refill = $empty;
        $refill['scenes'] = [$fresh];
        $refilled = $this->patchJson('/nonu/kriukarta/episodes/'.$episodeId, ['json' => json_encode($refill)])->assertOk();
        $refilled->assertJsonPath('data.scene_count', 1)
            ->assertJsonPath('data.payload.scenes.0.title', 'Jalan & Suasana Pagi di Ujung Gang')
            ->assertJsonPath('data.payload.scenes.0.characters.0.id', 'jebri_kilat');

        // Isi ulang dengan scene baru dari template penuh juga bisa.
        $second = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode(array_merge($template, ['episode' => array_merge($template['episode'], ['episode_id' => 'kriukarta-ep-refill'])]))])->assertCreated();
        $this->assertSame(6, $second->json('data.scene_count'));

        // Hapus episode via endpoint.
        $delete = $this->deleteJson('/nonu/kriukarta/episodes/'.$second->json('data.id'))->assertOk();
        $delete->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('kriukarta_episodes', ['id' => $second->json('data.id')]);
    }

    public function test_episode_bisa_dibuat_di_saga_lain_dan_master_bible_mengikuti_saga(): void
    {
        $template = $this->getJson('/nonu/kriukarta/episodes/template')->json('data');
        $base = [
            'episode' => array_merge($template['episode'], [
                'episode_number' => 1, 'episode_id' => 'saga_lain-ep01', 'saga' => 'SAGA LAIN', 'title' => 'Episode Perdana Saga Lain',
            ]),
            'episode_id' => 'saga_lain-ep01', 'project' => 'SAGA LAIN', 'title' => 'Episode Perdana Saga Lain',
            'master_bible' => $template['master_bible'], 'scenes' => [],
        ];
        $res = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode($base)])->assertCreated();
        $res->assertJsonPath('data.payload.episode.saga', 'SAGA LAIN')
            ->assertJsonPath('data.payload.episode.episode_id', 'saga_lain-ep01')
            ->assertJsonPath('data.payload.master_bible.saga', 'SAGA LAIN')
            ->assertJsonPath('data.payload.scenes', []);
    }

    public function test_json_scene_tunggal_digabung_berdasarkan_scene_id_tidak_menghapus_scene_lain(): void
    {
        $template = $this->getJson('/nonu/kriukarta/episodes/template')->json('data');
        $meta = array_merge($template['episode'], ['episode_id' => 'kriukarta-ep-merge', 'title' => 'Episode Merge']);
        unset($meta['episode_number']);
        $meta['episode_number'] = 1;
        $scene1 = $this->scene1();
        $scene1['status'] = 'draft';
        $scene2 = $scene1;
        $scene2['scene_id'] = 2;
        $scene2['scene_number'] = 2;
        $scene2['title'] = 'Scene Dua';
        $scene2['purpose'] = 'Scene dua: Jebri bertemu Cak Murdi di sudut gang.';

        $first = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode(['episode_meta' => $meta, 'scene' => $scene1])])->assertCreated();
        $episodeId = $first->json('data.id');
        $first->assertJsonPath('data.scene_count', 1);

        // Tempel JSON scene 2 (format episode_meta + scene tunggal): validate & simpan harus menggabung, bukan menimpa.
        $val = $this->postJson('/nonu/kriukarta/episodes/validate', ['json' => json_encode(['episode_meta' => $meta, 'scene' => $scene2])])->assertOk();
        $val->assertJsonPath('data.payload.scenes.0.title', 'Jalan & Suasana Pagi di Ujung Gang')
            ->assertJsonPath('data.payload.scenes.1.title', 'Scene Dua');

        $second = $this->postJson('/nonu/kriukarta/episodes', ['json' => json_encode(['episode_meta' => $meta, 'scene' => $scene2])])->assertOk();
        $second->assertJsonPath('data.id', $episodeId)
            ->assertJsonPath('data.scene_count', 2)
            ->assertJsonPath('data.payload.scenes.0.title', 'Jalan & Suasana Pagi di Ujung Gang')
            ->assertJsonPath('data.payload.scenes.1.title', 'Scene Dua');
        $this->assertCount(2, KriukartaEpisode::findOrFail($episodeId)->payload['scenes']);

        // PATCH dengan scene 2 revisi: ganti scene 2 saja, scene 1 tetap.
        $scene2['title'] = 'Scene Dua Revisi';
        $rev = $this->patchJson('/nonu/kriukarta/episodes/'.$episodeId, ['json' => json_encode(['episode_meta' => $meta, 'scene' => $scene2])])->assertOk();
        $rev->assertJsonPath('data.scene_count', 2)
            ->assertJsonPath('data.payload.scenes.0.title', 'Jalan & Suasana Pagi di Ujung Gang')
            ->assertJsonPath('data.payload.scenes.1.title', 'Scene Dua Revisi');

        // Format kanonik scenes:[...] tetap menggantikan seluruh daftar.
        $replace = $this->patchJson('/nonu/kriukarta/episodes/'.$episodeId, ['json' => json_encode(array_merge($template, ['episode' => $meta, 'episode_id' => 'kriukarta-ep-merge', 'scenes' => [$scene2]]))])->assertOk();
        $replace->assertJsonPath('data.scene_count', 1)
            ->assertJsonPath('data.payload.scenes.0.title', 'Scene Dua Revisi');
    }
}
