<?php

namespace Tests\Feature;

use App\Jobs\RunAnimationJob;
use App\Models\AnimationExport;
use App\Models\AnimationJob;
use App\Models\AnimationProject;
use App\Models\AnimationRevision;
use App\Models\AnimationShot;
use App\Models\User;
use App\Services\Animation\AnimationManager;
use App\Services\Animation\AnimationPipeline;
use App\Services\Animation\AnimationStorage;
use App\Services\Animation\HeavySlot;
use App\Services\Animation\KaggleLimitException;
use App\Services\Animation\KaggleQuota;
use App\Services\Animation\KaggleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AnimationV61Test extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email' => 'u'.uniqid().'@test.local']);
    }

    private function basePlan(int $ms1 = 7000, int $ms2 = 8000): array
    {
        $shot = fn (string $id, int $ms) => [
            'id' => $id, 'ms' => $ms, 'set' => 'gang', 'light' => 'pagi', 'cast' => ['ketua'], 'props' => ['bel'],
            'camera' => 'lebar',
            'actions' => [['who' => 'ketua', 'verb' => 'tekan', 'target' => 'bel', 'start_ms' => 100, 'end_ms' => 600]],
            'speech' => [['speaker' => 'narrator', 'words' => 'Pak RT menekan bel baru.', 'start_ms' => 800, 'end_ms' => min($ms - 200, 2800)]],
            'sfx' => [['sound' => 'bel', 'at_ms' => 650]], 'callout' => null,
        ];

        return [
            'version' => '6.1', 'title' => 'Uji', 'style' => 'kampung_3d', 'ratio' => '9:16', 'fps' => 24, 'seed' => 7,
            'duration_ms' => $ms1 + $ms2, 'premise' => 'Uji', 'genre' => 'komedi',
            'planner' => ['mode' => 'pattern', 'model' => 'pattern-v1'],
            'narrator' => ['voice' => 'M2', 'pitch' => 1.0, 'speed' => 1.0],
            'cast' => [['id' => 'ketua', 'label' => 'Pak RT', 'rig' => 'dewasa', 'shirt' => '2F7F5F', 'voice' => 'M1', 'pitch' => 0.95, 'speed' => 0.95]],
            'shots' => [$shot('s1', $ms1), $shot('s2', $ms2)],
        ];
    }

    private function seedProjectWithPlan(User $user, array $plan, string $status = 'ready'): AnimationProject
    {
        $project = AnimationProject::query()->create([
            'user_id' => $user->id, 'title' => 'Uji', 'prompt' => 'Uji cerita bel.', 'options' => ['duration_seconds' => 15, 'ratio' => '9:16', 'quality' => 'pratinjau', 'mode' => 'auto', 'subtitle_burn' => true],
            'status' => $status, 'message' => 'ok', 'settings' => [],
        ]);
        $rev = AnimationRevision::query()->create([
            'project_id' => $project->id, 'version' => 1, 'kind' => 'plan', 'plan' => $plan, 'meta' => ['previews' => []], 'sha256' => hash('sha256', json_encode($plan['shots'])), 'status' => 'validated',
        ]);
        foreach ($plan['shots'] as $i => $shot) {
            AnimationShot::query()->create(['project_id' => $project->id, 'revision_id' => $rev->id, 'shot_key' => $shot['id'], 'position' => $i, 'data' => $shot, 'duration_ms' => $shot['ms'], 'dirty' => false]);
        }
        $project->update(['active_revision_id' => $rev->id]);

        return $project->fresh();
    }

    public function test_login_page_dan_halaman_studio_tampil(): void
    {
        $this->get('/login')->assertOk();
        $user = $this->user();
        $this->actingAs($user)->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Studio')->has('catalog.actors', 13)->has('catalog.props', 22)->has('catalog.sets', 6));
    }

    public function test_buat_proyek_menjadwalkan_pekerjaan_dan_idempoten(): void
    {
        Queue::fake();
        $user = $this->user();
        $payload = ['prompt' => 'Buat komedi 15 detik tentang bel yang suaranya mirip penjual bakso.', 'options' => ['duration_seconds' => 15, 'ratio' => '9:16']];
        $res = $this->actingAs($user)->postJson('/studio/projects', $payload, ['Idempotency-Key' => 'abc-1']);
        $res->assertStatus(201)->assertJsonPath('data.status', 'queued')->assertJsonPath('data.options.duration_seconds', 15);
        Queue::assertPushed(RunAnimationJob::class, 1);
        $again = $this->actingAs($user)->postJson('/studio/projects', $payload, ['Idempotency-Key' => 'abc-1']);
        $again->assertStatus(200);
        $this->assertSame(1, AnimationProject::query()->count());
        Queue::assertPushed(RunAnimationJob::class, 1);
        // validasi durasi maksimum 120 dtk
        $this->actingAs($user)->postJson('/studio/projects', ['prompt' => 'Ide panjang sekali.', 'options' => ['duration_seconds' => 180]])->assertStatus(422);
        $this->actingAs($user)->postJson('/studio/projects', ['prompt' => 'Ide panjang dua menit sekali.', 'options' => ['duration_seconds' => 120]])->assertStatus(201);
        $this->actingAs($user)->postJson('/studio/projects', ['prompt' => 'x'])->assertStatus(422);
    }

    public function test_edit_shot_membuat_revisi_baru_dan_errors_validasi(): void
    {
        Queue::fake();
        $user = $this->user();
        $project = $this->seedProjectWithPlan($user, $this->basePlan());
        $res = $this->actingAs($user)->patchJson("/studio/projects/{$project->id}/shots/s1", [
            'camera' => 'dekat',
            'speech' => [['speaker' => 'narrator', 'words' => 'Pak RT menekan bel baru lagi.', 'start_ms' => 900, 'end_ms' => 2900]],
        ]);
        $res->assertOk()->assertJsonPath('revision.version', 2);
        $this->assertSame(2, AnimationRevision::query()->where('project_id', $project->id)->count());
        $new = AnimationRevision::query()->where('project_id', $project->id)->where('version', 2)->first();
        $this->assertNotNull($new->parent_id);
        $this->assertSame('dekat', $new->plan['shots'][0]['camera']);
        $this->assertSame('Pak RT menekan bel baru lagi.', $new->plan['shots'][0]['speech'][0]['words']);
        $this->assertTrue(AnimationShot::query()->where('revision_id', $new->id)->where('shot_key', 's1')->first()->dirty);
        $this->assertFalse(AnimationShot::query()->where('revision_id', $new->id)->where('shot_key', 's2')->first()->dirty);
        $this->assertTrue((bool) $project->fresh()->settings['needs_render']);
        // kamera tidak dikenal ditolak validator Python
        $bad = $this->actingAs($user)->patchJson("/studio/projects/{$project->id}/shots/s1", ['camera' => 'kamera_aneh']);
        $bad->assertStatus(422);
        // target aksi bukan milik shot ditolak
        $bad2 = $this->actingAs($user)->patchJson("/studio/projects/{$project->id}/shots/s1", [
            'props' => [], 'actions' => [['who' => 'ketua', 'verb' => 'tekan', 'target' => 'bel', 'start_ms' => 100, 'end_ms' => 600]],
        ]);
        $bad2->assertStatus(422);
    }

    public function test_render_ulang_memakai_revisi_tanpa_merencanakan_ulang(): void
    {
        Queue::fake();
        $user = $this->user();
        $project = $this->seedProjectWithPlan($user, $this->basePlan());
        $this->actingAs($user)->patchJson("/studio/projects/{$project->id}/shots/s1", ['camera' => 'dekat'])->assertOk();
        $root = storage_path('framework/testing/revision-'.$project->id);
        config(['filesystems.disks.local.root' => $root, 'cache.stores.redis' => ['driver' => 'array'], 'animation.python' => '/bin/false']);
        $job = app(AnimationManager::class)->render($project->fresh());
        $path = AnimationStorage::jobAbs($project->id, $job->id);
        try {
            app(AnimationPipeline::class)->handle($job->id);
            $this->assertFileDoesNotExist($path.'/input_plan.json');
            $this->assertFileExists($path.'/plan.json');
            $plan = json_decode(file_get_contents($path.'/plan.json'), true);
            $this->assertSame('dekat', $plan['shots'][0]['camera']);
            $this->assertSame('failed', $job->fresh()->status);
            $this->assertFalse(HeavySlot::busy());
        } finally {
            AnimationStorage::removeTree($root);
        }
    }

    public function test_batal_lanjut_dan_render_ulang_lewat_endpoint(): void
    {
        Queue::fake();
        $user = $this->user();
        $project = $this->seedProjectWithPlan($user, $this->basePlan(), 'ready');
        $project->update(['status' => 'rendering']);
        $job = AnimationJob::query()->create(['project_id' => $project->id, 'revision_id' => $project->active_revision_id, 'user_id' => $user->id, 'status' => 'rendering', 'stage' => 'rendering', 'options' => $project->options]);
        $project->update(['active_job_id' => $job->id]);
        $this->actingAs($user)->postJson("/studio/projects/{$project->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('cancelled', $job->fresh()->status);
        $this->actingAs($user)->postJson("/studio/projects/{$project->id}/resume")->assertStatus(202);
        Queue::assertPushed(RunAnimationJob::class, 1);
        $this->assertSame('queued', $job->fresh()->status);
        // setelah percobaan selesai/gagal, render ulang boleh
        $job->update(['status' => 'failed']);
        $this->actingAs($user)->postJson("/studio/projects/{$project->id}/render")->assertStatus(202);
        Queue::assertPushed(RunAnimationJob::class, 2);
    }

    public function test_ekspor_privat_hanya_untuk_pemilik(): void
    {
        Queue::fake();
        $owner = $this->user();
        $other = $this->user();
        $root = sys_get_temp_dir().'/v61exp_'.uniqid();
        @mkdir($root.'/animation/'.'x', 0775, true);
        config(['filesystems.disks.local.root' => $root]);
        $project = $this->seedProjectWithPlan($owner, $this->basePlan());
        @mkdir($root.'/animation/'.$project->id.'/x', 0775, true);
        file_put_contents($root.'/animation/'.$project->id.'/x/video.mp4', 'VIDEO');
        $export = AnimationExport::query()->create([
            'project_id' => $project->id, 'revision_id' => $project->active_revision_id, 'kind' => 'mp4',
            'path' => 'animation/'.$project->id.'/x/video.mp4', 'disk' => 'local', 'mime' => 'video/mp4', 'bytes' => 5, 'sha256' => 'abc',
        ]);
        $this->actingAs($owner)->get("/studio/projects/{$project->id}/exports/{$export->id}")->assertOk();
        $this->actingAs($other)->get("/studio/projects/{$project->id}/exports/{$export->id}")->assertNotFound();
        $this->actingAs($other)->get("/studio/projects/{$project->id}")->assertNotFound();
        @unlink($root.'/animation/'.$project->id.'/x/video.mp4');
        @rmdir($root.'/animation/'.$project->id.'/x');
        @rmdir($root.'/animation/'.$project->id);
        @rmdir($root.'/animation');
        @rmdir($root);
    }

    public function test_api_v1_dengan_sanctum(): void
    {
        Queue::fake();
        $user = $this->user();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/capabilities')->assertOk()->assertJsonPath('animation.catalog.narrator.voice', 'M2');
        $res = $this->actingAs($user, 'sanctum')->postJson('/api/v1/animation-projects', ['prompt' => 'Cerita komedi tentang bel.', 'options' => ['duration_seconds' => 30]]);
        $res->assertStatus(201);
        $id = $res->json('data.id');
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/animation-projects/{$id}")->assertOk()->assertJsonPath('data.status', 'queued');
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/animation-projects')->assertOk();
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/animation-projects', ['prompt' => ''])->assertStatus(422);
        $other = $this->user();
        $this->actingAs($other, 'sanctum')->getJson("/api/v1/animation-projects/{$id}")->assertNotFound();
    }

    public function test_kuota_kaggle_menghindari_limit_dan_pulih_otomatis(): void
    {
        config(['animation.kaggle.enabled' => true, 'animation.kaggle.username' => 'u', 'animation.kaggle.key' => 'k', 'animation.kaggle.notebook' => 'nb', 'animation.kaggle.dataset' => 'ds', 'animation.kaggle.weekly_limit_seconds' => 3600, 'animation.kaggle.reserve_seconds' => 60]);
        $quota = app(KaggleQuota::class);
        $now = CarbonImmutable::parse('2026-12-27 10:00:00', 'UTC');
        CarbonImmutable::setTestNow($now);
        $this->assertTrue($quota->eligibility()['eligible']);
        $quota->markLimited('HTTP 403 quota exceeded');
        $s = $quota->state();
        $this->assertFalse($s['available']);
        $this->assertTrue($s['in_cooldown']);
        $this->assertNotNull($s['cooldown_until']);
        // minggu berikutnya → kuota pulih otomatis
        CarbonImmutable::setTestNow($now->addWeek()->addHour());
        $s2 = $quota->state();
        $this->assertTrue($s2['available']);
        $this->assertFalse($s2['in_cooldown']);
        $this->assertSame(0, $s2['used_seconds']);
        // pemakaian mendekati batas → tidak tersedia (sisakan cadangan)
        $quota->recordUsage(3550);
        $this->assertFalse($quota->eligibility()['eligible']);
        CarbonImmutable::setTestNow($now->addWeeks(2));
        $this->assertTrue($quota->eligibility()['eligible']);
        CarbonImmutable::setTestNow();
    }

    public function test_kaggle_offload_limit_langsung_fallback_lokal_dan_dicatat(): void
    {
        config(['animation.kaggle.enabled' => true, 'animation.kaggle.username' => 'u', 'animation.kaggle.key' => 'k', 'animation.kaggle.notebook' => 'nb', 'animation.kaggle.dataset' => 'ds', 'animation.kaggle.poll_seconds' => 1]);
        Http::fake(['*' => Http::response(['error' => 'quota exceeded'], 403)]);
        $user = $this->user();
        $project = $this->seedProjectWithPlan($user, $this->basePlan());
        $job = AnimationJob::query()->create(['project_id' => $project->id, 'revision_id' => $project->active_revision_id, 'user_id' => $user->id, 'status' => 'rendering', 'options' => $project->options]);
        $dir = sys_get_temp_dir().'/v61test_'.uniqid();
        mkdir($dir, 0775, true);
        file_put_contents($dir.'/plan.json', json_encode($project->activeRevision->plan));
        $events = [];
        try {
            app(KaggleService::class)->offloadRender($job, $dir, 360, function ($l, $m) use (&$events) {
                $events[] = $m;
            });
            $this->fail('harus melempar KaggleLimitException');
        } catch (KaggleLimitException $e) {
            $this->assertStringContainsString('403', $e->getMessage());
        }
        $this->assertFalse(app(KaggleQuota::class)->state()['available']);
        $this->assertTrue(app(KaggleQuota::class)->state()['in_cooldown']);
        $this->assertDatabaseHas('animation_kaggle_runs', ['job_id' => $job->id, 'status' => 'quota_exceeded']);
        // panggilan berikutnya otomatis menghindari Kaggle (tanpa HTTP)
        Http::fake(['*' => function () {
            throw new \RuntimeException('tidak boleh memanggil HTTP saat limit');
        }]);
        $r = app(KaggleService::class)->offloadRender($job, $dir, 360, function () {});
        $this->assertNull($r);
        // setelah kuota pulih otomatis boleh lagi
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addWeek());
        $this->assertTrue(app(KaggleService::class)->canRun());
        CarbonImmutable::setTestNow();
        array_map('unlink', glob($dir.'/*') ?: []);
        @rmdir($dir);
    }

    public function test_konfigurasi_kaggle_default_mati_dan_sakelar_ui(): void
    {
        config(['animation.kaggle.enabled' => false]);
        $user = $this->user();
        $this->actingAs($user)->getJson('/studio/settings/kaggle')->assertOk()->assertJsonPath('data.enabled', false);
        $this->actingAs($user)->postJson('/studio/settings/kaggle', ['enabled' => true])->assertOk()->assertJsonPath('data.enabled', true);
        $this->assertSame('Kredensial/notebook Kaggle belum dikonfigurasi — berjalan lokal.', app(KaggleQuota::class)->state()['reason']);
    }
}
