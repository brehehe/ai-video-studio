<?php

namespace Tests\Feature;

use App\Models\KkKey;
use App\Models\KkPool;
use App\Models\KkReservation;
use App\Models\KkSnapshot;
use App\Models\KkVoice;
use App\Services\Kriukarta\BudgetException;
use App\Services\Kriukarta\BudgetLedger;
use App\Services\Kriukarta\CastingService;
use App\Services\Kriukarta\KeyManager;
use App\Services\Kriukarta\SecretVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class AdminKeysAndBudgetTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    public function test_admin_can_add_key_with_encrypted_vault_and_readonly_verify(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $this->fakeElevenLabs();
        $token = 'test_token_super_secret_1234567890abcd';
        $res = $this->postJson('/studio/kriukarta/admin/keys', [
            'label' => 'Key Produksi 1', 'token' => $token, 'environment' => 'production', 'priority' => 5, 'internal_cap' => 5000,
        ]);
        $res->assertStatus(201);
        $json = $res->json();
        $this->assertTrue($json['verified']);
        $this->assertSame('Key Produksi 1', $json['key']['label']);
        $this->assertSame('abcd', $json['key']['masked_suffix']);
        $this->assertStringNotContainsString($token, $res->getContent());
        $this->assertArrayNotHasKey('ciphertext', $json['key']);
        $this->assertArrayNotHasKey('hmac_fingerprint', $json['key']);

        $key = KkKey::query()->firstOrFail();
        $this->assertSame('active', $key->status);
        $this->assertNotSame($token, $key->ciphertext);
        $this->assertSame($token, app(SecretVault::class)->decrypt($key->ciphertext, $key->id));
        $this->assertDatabaseHas('kk_pools', ['team_id' => $team->id, 'provider_workspace_id' => 'ws_test_1']);
        $this->assertGreaterThanOrEqual(1, KkSnapshot::query()->where('team_id', $team->id)->where('scope', 'pool')->count());
        Http::assertSent(fn ($req) => $req->hasHeader('xi-api-key', $token) && $req->method() === 'GET' && ! str_contains($req->url(), 'text-to-speech'));
        $this->assertSame(0, KkReservation::query()->count());

        $page = $this->get('/studio/kriukarta/admin/keys');
        $page->assertOk();
        $page->assertDontSee($token);
    }

    public function test_duplicate_and_invalid_tokens_are_rejected_and_non_admin_forbidden(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $this->fakeElevenLabs();
        $token = 'test_duplicate_key_1234567890abcd';
        $this->postJson('/studio/kriukarta/admin/keys', ['label' => 'A', 'token' => $token])->assertStatus(201);
        $this->postJson('/studio/kriukarta/admin/keys', ['label' => 'B', 'token' => $token])->assertStatus(422);
        $this->postJson('/studio/kriukarta/admin/keys', ['label' => 'C', 'token' => 'short'])->assertStatus(422);
        $this->assertSame(1, KkKey::query()->count());

        $viewer = \App\Models\User::factory()->create();
        \App\Models\TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $viewer->id, 'role' => 'viewer']);
        $this->actingAs($viewer);
        $this->getJson('/studio/kriukarta/admin/usage')->assertStatus(403);
        $this->postJson('/studio/kriukarta/admin/keys', ['label' => 'X', 'token' => 'test_other_1234567890abcd'])->assertStatus(403);
    }

    public function test_key_disable_rotate_and_audit_do_not_leak_secret(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $this->fakeElevenLabs();
        $old = 'test_old_secret_token_1234567890abcd';
        $created = $this->postJson('/studio/kriukarta/admin/keys', ['label' => 'Rotasi', 'token' => $old])->assertStatus(201)->json('key');

        $new = 'test_new_secret_token_9876543210wxyz';
        $rot = $this->postJson("/studio/kriukarta/admin/keys/{$created['id']}/rotate", ['token' => $new]);
        $rot->assertOk();
        $this->assertStringNotContainsString($new, $rot->getContent());
        $key = KkKey::query()->findOrFail($created['id']);
        $this->assertSame($new, app(SecretVault::class)->decrypt($key->ciphertext, $key->id));
        $this->assertNotSame($old, app(SecretVault::class)->decrypt($key->ciphertext, $key->id));
        $this->assertStringContainsString('wxyz', $key->masked_suffix);

        $dis = $this->postJson("/studio/kriukarta/admin/keys/{$key->id}/disable")->assertOk();
        $this->assertFalse($dis->json('key.enabled'));
        $events = \App\Models\KkEvent::query()->where('stage', 'like', 'admin.%')->get();
        $this->assertNotEmpty($events);
        foreach ($events as $event) {
            $this->assertStringNotContainsString($new, json_encode($event->safe_fields));
            $this->assertStringNotContainsString($old, json_encode($event->safe_fields));
        }
    }

    public function test_verify_failure_marks_problem_and_401_disables_key(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $this->fakeElevenLabs(['https://api.elevenlabs.io/v1/user' => Http::response(['detail' => ['code' => 'invalid_api_key']], 401)]);
        $res = $this->postJson('/studio/kriukarta/admin/keys', ['label' => 'Salah', 'token' => 'test_bad_token_1234567890abcd']);
        $res->assertStatus(201);
        $this->assertFalse($res->json('verified'));
        $key = KkKey::query()->firstOrFail();
        $this->assertSame('auth_failed', $key->status);
        $this->assertFalse($key->enabled);
        $this->assertStringContainsString('ELEVEN_401', (string) $key->problem);
    }

    public function test_sync_voices_creates_voices_key_voices_and_casting_shortlist_lock(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $this->fakeElevenLabs();
        $key = app(KeyManager::class)->addKey(['label' => 'Sync', 'token' => 'test_sync_token_1234567890abcd', 'internal_cap' => 5000]);
        app(KeyManager::class)->syncKey($key);
        $result = app(KeyManager::class)->syncVoices($key->fresh());
        $this->assertSame(3, $result['voices']);
        $this->assertSame(3, KkVoice::query()->where('team_id', $team->id)->count());
        $this->assertDatabaseCount('kk_key_voices', 3);

        $casting = app(CastingService::class);
        $roles = collect($casting->rolesView($team->id))->keyBy('role');
        $this->assertCount(26, $roles);
        $narrator = $roles['narator'];
        $this->assertNotEmpty($narrator['candidates']);
        $this->assertSame('voice_narrator_01', $narrator['candidates'][0]['voice_id']);
        $nala = $roles['nala-nalar'];
        $this->assertSame('voice_nala_02', $nala['candidates'][0]['voice_id']);

        $this->putJson('/studio/kriukarta/admin/cast/narator', ['voice_row_id' => $narrator['candidates'][0]['voice_row_id']])->assertOk();
        $this->putJson('/studio/kriukarta/admin/cast/nala-nalar', ['voice_row_id' => $nala['candidates'][0]['voice_row_id']])->assertOk();
        $summary = $casting->checkCasting($team->id);
        $this->assertTrue($summary['ok']);
        $this->assertContains('narator', $summary['locked']);
        $this->assertGreaterThan(1, $summary['cast_version']);
        $this->assertSame(2, \App\Models\KkCast::query()->where('version', $summary['cast_version'])->count());

        $this->get('/studio/kriukarta/admin/voices')->assertOk();
    }

    public function test_budget_ledger_deduplicates_pool_balance_and_enforces_caps(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team, ['plan_limit' => 1000, 'plan_used' => 800, 'safety_floor' => 0]);
        $keyA = $this->createTestKey($team, $pool, ['own_limit' => 600, 'own_used' => 500, 'internal_cap' => 800]);
        $keyB = $this->createTestKey($team, $pool, ['own_limit' => null, 'own_used' => null, 'internal_cap' => 1200]);
        $ledger = app(BudgetLedger::class);
        $a = $ledger->availability($keyA);
        $b = $ledger->availability($keyB);
        $this->assertSame(200.0, $a['pool_available']);
        $this->assertSame(100.0, $a['provider_key_available']);
        $this->assertSame(100.0, $a['available']); // min(pool 200, provider key 100)
        $this->assertSame(200.0, $b['available']); // pool 200 vs local cap 1200
        $this->assertTrue($a['fresh']);

        $r = $ledger->reserve($keyA, 60.0, 'op-1', 'production', null, null, $ledger->periodId($pool));
        $this->assertSame('reserved', $r->state);
        $this->assertSame(40.0, $ledger->availability($keyA)['provider_key_available']);
        // duplicate operation id is idempotent
        $r2 = $ledger->reserve($keyA, 60.0, 'op-1', 'production', null, null, $ledger->periodId($pool));
        $this->assertSame($r->id, $r2->id);
        $this->assertSame(1, KkReservation::query()->count());

        // exceeds pool remaining (200 - 60 held = 140); reserve 150 on keyB -> fail
        try {
            $ledger->reserve($keyB, 150.0, 'op-2', 'production', null, null, $ledger->periodId($pool));
            $this->fail('Seharusnya melebihi pool');
        } catch (BudgetException $e) {
            $this->assertSame('QUOTA_INSUFFICIENT', $e->errorCode);
        }
        $this->assertSame(1, KkReservation::query()->count());

        $ledger->transition($r, 'sent');
        $ledger->transition($r, 'rejected', 0.0);
        $this->assertSame(100.0, $ledger->availability($keyA)['provider_key_available']);
        $this->assertSame(0, KkReservation::query()->where('state', 'reserved')->count());
    }

    public function test_budget_ledger_ambiguous_holds_and_stale_snapshot_rejected(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team, ['plan_limit' => 100, 'plan_used' => 0]);
        $key = $this->createTestKey($team, $pool, ['own_limit' => null, 'own_used' => null, 'internal_cap' => 100]);
        $ledger = app(BudgetLedger::class);
        $r = $ledger->reserve($key, 30, 'op-amb', 'production', null, null, $ledger->periodId($pool));
        $ledger->transition($r, 'sent');
        $ledger->transition($r, 'ambiguous');
        $this->assertSame(70.0, $ledger->availability($key)['available']);
        // ambiguous holds cannot be blindly retried; state remains held
        $this->assertSame(1, KkReservation::query()->where('state', 'ambiguous')->count());
        $pool->forceFill(['sync_at' => now()->subMinutes(10)])->save();
        try {
            $ledger->reserve($key, 10, 'op-stale', 'production', null, null, $ledger->periodId($pool));
            $this->fail('Snapshot kedaluwarsa seharusnya ditolak');
        } catch (BudgetException $e) {
            $this->assertSame('SNAPSHOT_STALE', $e->errorCode);
        }
    }

    public function test_budget_ledger_null_and_zero_limits_are_conservative(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $zeroPool = $this->createPool($team, ['plan_limit' => 0, 'plan_used' => 0]);
        $key = $this->createTestKey($team, $zeroPool, ['own_limit' => null, 'own_used' => null, 'internal_cap' => 100]);
        $ledger = app(BudgetLedger::class);
        $this->assertSame(0.0, $ledger->availability($key)['available']);
        try {
            $ledger->reserve($key, 1, 'op-zero', 'production', null, null, $ledger->periodId($zeroPool));
            $this->fail('Batas nol harus menolak');
        } catch (BudgetException $e) {
            $this->assertSame('QUOTA_INSUFFICIENT', $e->errorCode);
        }
        $unknownPool = $this->createPool($team, ['plan_limit' => null, 'plan_used' => null]);
        $key2 = $this->createTestKey($team, $unknownPool, ['own_limit' => null, 'own_used' => null, 'internal_cap' => 100]);
        $this->assertNull($ledger->availability($key2)['available']);
        $this->assertTrue($ledger->availability($key2)['unknown']);
    }

    public function test_usage_page_renders_for_admin(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team);
        $this->createTestKey($team, $pool);
        $this->get('/studio/kriukarta/admin/usage')->assertOk();
    }
}
