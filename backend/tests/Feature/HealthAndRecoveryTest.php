<?php

namespace Tests\Feature;

use App\Jobs\RenderRevisionJob;
use App\Models\KkCatalog;
use App\Models\KkProject;
use App\Models\KkReservation;
use App\Models\KkRevision;
use App\Models\User;
use App\Models\TeamMember;
use App\Services\Kriukarta\BudgetLedger;
use App\Services\Kriukarta\KriukartaSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class HealthAndRecoveryTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    public function test_assets_check_and_doctor_commands(): void
    {
        $this->setUpKriukarta();
        Http::fake(['http://127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'qwen3:4b', 'size' => 2500000000], ['name' => 'qwen3:1.7b', 'size' => 1300000000]]])]);
        $this->artisan('kriukarta:assets --check')->assertExitCode(0);
        $this->artisan('kriukarta:doctor')->assertExitCode(0);
        $doctor = app(\App\Services\Kriukarta\DoctorService::class)->report();
        $this->assertTrue($doctor['ok']);
        $keys = array_column($doctor['checks'], 'key');
        foreach (['database', 'redis', 'ffmpeg', 'node', 'qwen', 'assets', 'storage', 'tts', 'worker'] as $k) {
            $this->assertContains($k, $keys);
        }
        $this->get('/studio/kriukarta/admin/health')->assertOk();
    }

    public function test_non_admin_cannot_access_admin_pages_or_health_json(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $viewer = User::factory()->create();
        TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $viewer->id, 'role' => 'viewer']);
        $this->actingAs($viewer);
        $this->get('/studio/kriukarta/admin/health')->assertStatus(403);
        $this->getJson('/studio/kriukarta/admin/health/json')->assertStatus(403);
        $this->postJson('/studio/kriukarta/admin/health/settings', ['local_fallback_enabled' => false])->assertStatus(403);
    }

    public function test_production_live_toggle_is_locked_by_env_and_fallback_can_toggle(): void
    {
        $this->setUpKriukarta();
        config(['kriukarta.tts.live' => false]);
        $this->postJson('/studio/kriukarta/admin/health/settings', ['tts_live_enabled' => true])
            ->assertStatus(422)->assertJsonPath('error', 'TTS_LIVE_ENV_DISABLED');
        $this->postJson('/studio/kriukarta/admin/health/settings', ['local_fallback_enabled' => false])
            ->assertOk()->assertJsonPath('settings.local_fallback', false);
        $this->assertFalse(app(KriukartaSettings::class)->localFallbackEnabled());

        config(['kriukarta.tts.live' => true]);
        $this->postJson('/studio/kriukarta/admin/health/settings', ['tts_live_enabled' => true])->assertOk()->assertJsonPath('settings.tts_live_requested', true);
        $this->assertTrue(app(KriukartaSettings::class)->ttsLiveRequested());
    }

    public function test_render_capacity_gate_and_slot_lock_hold_revision(): void
    {
        [$user, $team, $catalog] = $this->setUpKriukarta();
        $project = KkProject::query()->create(['team_id' => $team->id, 'owner_id' => $user->id, 'title' => 'Kapasitas']);
        $rev = KkRevision::query()->create([
            'team_id' => $team->id, 'project_id' => $project->id, 'revision_no' => 1, 'title' => 'Kapasitas', 'narrative' => 'x',
            'profile' => [], 'cast_version' => 1, 'catalog_id' => $catalog->id, 'manifest_hash' => $catalog->manifest_hash,
            'hash_input' => hash('sha256', 'cap'), 'status' => 'animating', 'progress' => 79, 'idempotency_key' => 'cap-'.uniqid(),
        ]);
        config(['kriukarta.min_free_memory_mb' => 9999999]);
        (new RenderRevisionJob($rev->id))->handle();
        $rev->refresh();
        $this->assertSame('waiting_capacity', $rev->status);
        $this->assertSame('CAPACITY_LOW', $rev->error_code);

        // slot lock
        $rev->forceFill(['status' => 'animating', 'error_code' => null])->save();
        config(['kriukarta.min_free_memory_mb' => 1, 'kriukarta.min_free_disk_mb' => 1]);
        $lock = Cache::lock('kriukarta:render:'.$team->id, 60);
        $this->assertTrue($lock->get());
        (new RenderRevisionJob($rev->id))->handle();
        $rev->refresh();
        $this->assertSame('waiting_capacity', $rev->status);
        $this->assertSame('RENDER_SLOT_BUSY', $rev->error_code);
        $lock->release();

        // missing timeline fails cleanly and can be resumed
        $rev->forceFill(['status' => 'animating', 'error_code' => null])->save();
        (new RenderRevisionJob($rev->id))->handle();
        $this->assertSame('failed', $rev->fresh()->status);
        $this->assertSame('TIMELINE_MISSING', $rev->fresh()->error_code);
    }

    public function test_reconcile_dry_run_keeps_ambiguous_holds_and_never_retries_post(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team);
        $key = $this->createTestKey($team, $pool);
        $ledger = app(BudgetLedger::class);
        $r = $ledger->reserve($key, 25, 'op-dry', 'production', null, null, $ledger->periodId($pool));
        $ledger->transition($r, 'sent');
        $ledger->transition($r, 'ambiguous');
        $this->artisan('kriukarta:reconcile --dry-run')->expectsOutputToContain('DRY-RUN')->assertExitCode(0);
        $this->assertSame('ambiguous', KkReservation::query()->first()->state);
        $this->assertSame(25.0, (float) KkReservation::query()->first()->estimated);
    }

    public function test_stuck_revisions_are_listed_on_health_page(): void
    {
        [$user, $team, $catalog] = $this->setUpKriukarta();
        Http::fake(['http://127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'qwen3:4b']]])]);
        $project = KkProject::query()->create(['team_id' => $team->id, 'owner_id' => $user->id, 'title' => 'Tertahan']);
        KkRevision::query()->create([
            'team_id' => $team->id, 'project_id' => $project->id, 'revision_no' => 1, 'title' => 'Tertahan', 'narrative' => 'x',
            'profile' => [], 'cast_version' => 1, 'catalog_id' => $catalog->id, 'manifest_hash' => $catalog->manifest_hash,
            'hash_input' => hash('sha256', 'stuck'), 'status' => 'waiting_quota', 'progress' => 56, 'error_code' => 'QUOTA_INSUFFICIENT',
            'idempotency_key' => 'stuck-'.uniqid(), 'updated_at' => now()->subHour(), 'created_at' => now()->subHour(),
        ]);
        $report = app(\App\Services\Kriukarta\DoctorService::class)->report();
        $this->assertNotEmpty($report['stuck']);
        $this->assertSame('waiting_quota', $report['stuck'][0]['status']);
    }
}
