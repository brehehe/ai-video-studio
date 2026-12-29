<?php

namespace Tests\Feature;

use App\Jobs\RunAnimationJob;
use App\Models\User;
use App\Services\Animation\AnimationManager;
use App\Services\Animation\AnimationPipeline;
use App\Services\Animation\HeavySlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AnimationV62Test extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email' => 'v62'.uniqid().'@test.local']);
    }

    public function test_frame_bounds_30fps_kuah_450_frame(): void
    {
        $plan = ['fps' => 30, 'shots' => [
            ['id' => 's1', 'ms' => 2550], ['id' => 's2', 'ms' => 2250], ['id' => 's3', 'ms' => 1550],
            ['id' => 's4', 'ms' => 2350], ['id' => 's5', 'ms' => 1300], ['id' => 's6', 'ms' => 3200],
            ['id' => 's7', 'ms' => 1800],
        ]];
        $bounds = AnimationPipeline::frameBounds($plan);
        $this->assertSame([0, 77, 144, 191, 261, 300, 396, 450], $bounds);
        $this->assertSame(450, end($bounds));
    }

    public function test_frame_bounds_24fps_dan_v61_tetap_360(): void
    {
        $plan = ['fps' => 24, 'shots' => [['id' => 's1', 'ms' => 7500], ['id' => 's2', 'ms' => 7500]]];
        $this->assertSame([0, 180, 360], AnimationPipeline::frameBounds($plan));
        // plan lama tanpa fps jatuh ke 24
        $this->assertSame([0, 120, 240], AnimationPipeline::frameBounds(['shots' => [['id' => 's1', 'ms' => 5000], ['id' => 's2', 'ms' => 5000]]]));
    }

    public function test_default_options_v62_dan_pilihan_eksplisit(): void
    {
        Queue::fake();
        $user = $this->user();
        $res = $this->actingAs($user)->postJson('/studio/projects', [
            'prompt' => 'Buat animasi kartun 3D vertikal 15 detik berjudul "KUAHNYA MANA?!".',
            'options' => ['duration_seconds' => 15, 'ratio' => '9:16', 'quality' => 'pratinjau'],
        ]);
        $res->assertStatus(201);
        $opts = $res->json('data.options');
        $this->assertSame(30, $opts['fps']);
        $this->assertSame('canvas2d', $opts['visual_engine']);
        $this->assertSame('blender3d', app(AnimationManager::class)->normalizeOptions([])['visual_engine']);
        $this->postJson('/studio/projects', [
            'prompt' => 'Ayah menanam uang', 'options' => ['visual_engine' => 'blender3d'],
        ])->assertCreated()->assertJsonPath('data.options.visual_engine', 'blender3d');
        $this->postJson('/studio/projects', [
            'prompt' => 'Ayah menanam uang', 'options' => ['visual_engine' => 'unknown'],
        ])->assertUnprocessable();
        $this->assertSame('hook', $opts['title_mode']);
        $this->assertFalse($opts['callouts']);

        // pilihan eksplisit pengguna dipertahankan: 24 fps, tanpa judul, durasi 20 dtk (Uji C)
        $res2 = $this->actingAs($user)->postJson('/studio/projects', [
            'prompt' => 'Buat video edukasi 20 detik tentang bayangan pohon.',
            'options' => ['duration_seconds' => 20, 'ratio' => '9:16', 'quality' => 'pratinjau', 'fps' => 24, 'title_mode' => 'none'],
        ]);
        $res2->assertStatus(201);
        $this->assertSame(24, $res2->json('data.options.fps'));
        $this->assertSame('none', $res2->json('data.options.title_mode'));
        $this->assertSame(20, $res2->json('data.options.duration_seconds'));

        $this->actingAs($user)->postJson('/studio/projects', [
            'prompt' => 'Ide dengan opsi tidak valid.', 'options' => ['title_mode' => 'aneh'],
        ])->assertStatus(422);
        $this->actingAs($user)->postJson('/studio/projects', [
            'prompt' => 'Ide dengan fps tidak valid.', 'options' => ['fps' => 60],
        ])->assertStatus(422);
    }

    public function test_durasi_dialog_dan_akses_contoh(): void
    {
        Queue::fake();
        $this->get('/studio/samples/ibu.mp4')->assertRedirect('/login');
        $this->actingAs($this->user())->get('/studio/samples/rahasia.mp4')->assertNotFound();
        foreach ([30, 45, 60] as $duration) {
            $this->postJson('/studio/projects', ['prompt' => "Ayah menanam uang $duration detik tanpa judul", 'options' => ['narration' => 'dialogue', 'director' => 'remote']])
                ->assertCreated()->assertJsonPath('data.options.duration_seconds', $duration)
                ->assertJsonPath('data.options.director', 'local')
                ->assertJsonPath('data.options.title_mode', 'none')
                ->assertJsonPath('data.options.narration', 'dialogue');
        }
        $this->postJson('/studio/projects', ['prompt' => 'Cerita pendek', 'options' => ['narration' => 'acak']])->assertUnprocessable();
        $this->postJson('/studio/projects', ['prompt' => 'Cerita pendek', 'options' => ['narrator_voice' => 'ngawur']])->assertUnprocessable();
    }

    public function test_background_and_speaker_controls(): void
    {
        Queue::fake();
        $this->get('/studio/samples/preview-M2-komedi.mp3')->assertRedirect('/login');
        $this->get('/studio/samples/role-ayah.mp3')->assertRedirect('/login');
        $this->actingAs($this->user());
        $this->get('/studio/samples/preview-M7-off.mp3')->assertNotFound();
        $this->get('/studio/samples/role-unknown.mp3')->assertNotFound();
        foreach (['auto', 'misteri', 'komedi', 'soft', 'off'] as $mode) {
            $this->postJson('/studio/projects', [
                'prompt' => 'Ayah Menanam Uang',
                'options' => ['background' => $mode, 'narrator_voice' => 'F5'],
            ])->assertCreated()->assertJsonPath('data.options.background', $mode)
                ->assertJsonPath('data.options.narrator_voice', 'F5');
        }
        $this->postJson('/studio/projects', ['prompt' => 'Bel Pintu Misterius', 'options' => ['actor_voices' => ['ibu' => 'F3', 'raka' => 'M4']]])
            ->assertCreated()->assertJsonPath('data.options.actor_voices.ibu', 'F3')->assertJsonPath('data.options.actor_voices.raka', 'M4');
        foreach ([['ibu' => 'nina'], ['unknown' => 'M3'], ['ayah' => 'M7']] as $cast) {
            $this->postJson('/studio/projects', ['prompt' => 'Uji suara', 'options' => ['actor_voices' => $cast]])->assertUnprocessable();
        }
        $this->postJson('/studio/projects', ['prompt' => 'Ayah Menanam Uang', 'options' => ['background' => 'nonexistent']])->assertUnprocessable();
    }

    public function test_dua_pekerjaan_dan_kapasitas_terbatas(): void
    {
        Queue::fake();
        config(['cache.stores.redis' => ['driver' => 'array'], 'animation.min_memory_mib' => 99999999]);
        $manager = app(AnimationManager::class);
        $user = $this->user();
        $first = $manager->createProject($user, 'Ibu menggoreng beras', [])['project'];
        $next = $manager->createProject($user, 'Ayah menanam uang', [])['project'];
        $this->assertTrue(HeavySlot::tryAcquire($first->active_job_id));
        HeavySlot::refresh($first->active_job_id);
        HeavySlot::release($next->active_job_id);
        $this->assertTrue(HeavySlot::busy());
        $pipeline = app(AnimationPipeline::class);
        $pipeline->handle($next->active_job_id);
        $this->assertSame('queued', $next->fresh()->status);
        Queue::assertPushed(RunAnimationJob::class, 3);
        HeavySlot::release($first->active_job_id);
        $pipeline->handle($next->active_job_id);
        $this->assertSame('paused_capacity', $next->fresh()->status);
        $this->assertFalse(HeavySlot::busy());
    }

    public function test_bootstrap_konfigurasi_v62(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Studio')
            ->where('config.default_fps', 30)
            ->where('config.title_mode', 'hook')
            ->where('config.fps_options', [24, 30])
            ->has('catalog.cameras', 7)
            ->has('catalog.actors', 13));
    }
}
