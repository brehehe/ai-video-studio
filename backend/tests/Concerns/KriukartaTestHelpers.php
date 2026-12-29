<?php

namespace Tests\Concerns;

use App\Models\KkCatalog;
use App\Models\KkKey;
use App\Models\KkPool;
use App\Models\User;
use App\Models\Team;
use App\Models\TeamMember;
use App\Services\Kriukarta\SecretVault;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

trait KriukartaTestHelpers
{
    protected function setUpKriukarta(bool $admin = true): array
    {
        $user = User::factory()->create(['name' => 'Owner Test', 'email' => 'owner-'.Str::random(6).'@studio.local']);
        $team = Team::query()->create(['name' => 'Kriukarta Test', 'slug' => 'test-'.Str::random(8)]);
        TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => $admin ? 'owner' : 'viewer']);
        $catalog = KkCatalog::query()->create([
            'team_id' => $team->id,
            'version' => (string) config('kriukarta.catalog_version'),
            'fingerprint' => hash('sha256', 'test'),
            'manifest_hash' => (string) config('kriukarta.manifest_hash'),
        ]);
        $this->actingAs($user);

        return [$user, $team, $catalog];
    }

    protected function catalogForTeam(Team $team): KkCatalog
    {
        return KkCatalog::query()->firstOrCreate(
            ['team_id' => $team->id, 'version' => (string) config('kriukarta.catalog_version')],
            ['fingerprint' => hash('sha256', 'test'), 'manifest_hash' => (string) config('kriukarta.manifest_hash')],
        );
    }

    protected function createPool(Team $team, array $overrides = []): KkPool
    {
        return KkPool::query()->create(array_merge([
            'team_id' => $team->id,
            'provider_workspace_id' => 'ws_test_'.Str::random(6),
            'billing_scope' => 'workspace',
            'tier' => 'starter',
            'unit' => 'credits',
            'plan_limit' => 10000,
            'plan_used' => 1000,
            'reset_at' => now()->addDays(20),
            'sync_at' => now(),
            'safety_floor' => 0,
            'status' => 'active',
            'meta' => ['model' => 'eleven_multilingual_v2', 'rate' => 1.0, 'maximum' => 5000],
        ], $overrides));
    }

    protected function createTestKey(Team $team, ?KkPool $pool = null, array $overrides = []): KkKey
    {
        $pool ??= $this->createPool($team);
        $id = (string) Str::uuid7();
        $token = $overrides['token'] ?? ('test_sk_'.Str::random(40));
        unset($overrides['token']);
        $vault = app(SecretVault::class);
        return KkKey::query()->create(array_merge([
            'id' => $id,
            'team_id' => $team->id,
            'pool_id' => $pool->id,
            'label' => 'Key Test '.Str::random(4),
            'ciphertext' => $vault->encrypt($token, $id),
            'kek_version' => 'v1',
            'hmac_fingerprint' => $vault->fingerprint($token),
            'masked_suffix' => substr($token, -4),
            'purpose' => 'production',
            'environment' => 'production',
            'priority' => 10,
            'enabled' => true,
            'status' => 'active',
            'own_limit' => 5000,
            'own_used' => 100,
            'internal_cap' => 4000,
            'sync_at' => now(),
            'allowed_permissions' => ['text_to_speech', 'voices_read'],
            'capabilities' => ['user_read' => true, 'models_read' => true, 'voices_read' => true],
        ], $overrides));
    }

    protected function fakeElevenLabs(array $overrides = []): void
    {
        $defaults = [
            'https://api.elevenlabs.io/v1/user' => Http::response(['workspace_id' => 'ws_test_1', 'user_id' => 'user_1']),
            'https://api.elevenlabs.io/v1/user/subscription' => Http::response([
                'tier' => 'starter', 'status' => 'active',
                'character_limit' => 10000, 'character_count' => 2000,
                'next_character_count_reset_unix' => time() + 86400 * 20,
            ]),
            'https://api.elevenlabs.io/v1/models' => Http::response(['models' => [[
                'model_id' => 'eleven_multilingual_v2', 'can_do_text_to_speech' => true,
                'languages' => [['language_id' => 'id']],
                'model_rates' => ['character_cost_multiplier' => 1.0],
                'maximum_text_length_per_request' => 5000,
            ]]]),
            'https://api.elevenlabs.io/v1/service-accounts/*/api-keys' => Http::response(['api-keys' => []]),
            'https://api.elevenlabs.io/v2/voices*' => Http::response(['voices' => [
                [
                    'voice_id' => 'voice_narrator_01', 'name' => 'Rony Warm Storyteller',
                    'labels' => ['language' => 'id', 'gender' => 'male', 'age' => 'middle_aged'],
                    'gender' => 'male', 'age' => 'middle_aged', 'language' => 'id',
                    'verified_languages' => [['language' => 'id', 'model_id' => 'eleven_multilingual_v2']],
                    'preview_url' => 'https://preview.example/rony.mp3', 'description' => 'warm expressive storytelling',
                ],
                [
                    'voice_id' => 'voice_nala_02', 'name' => 'Bella Calm Bright',
                    'labels' => ['language' => 'id', 'gender' => 'female', 'age' => 'young'],
                    'gender' => 'female', 'age' => 'young', 'language' => 'id',
                    'verified_languages' => [['language' => 'id', 'model_id' => 'eleven_multilingual_v2']],
                    'preview_url' => null, 'description' => 'bright calm clear curious',
                ],
                [
                    'voice_id' => 'voice_jebri_03', 'name' => 'Ghiffar Fast Young',
                    'labels' => ['language' => 'id', 'gender' => 'male', 'age' => 'young'],
                    'gender' => 'male', 'age' => 'young', 'language' => 'id',
                    'verified_languages' => [['language' => 'id', 'model_id' => 'eleven_multilingual_v2']],
                    'preview_url' => 'https://preview.example/ghiffar.mp3', 'description' => 'young fast upbeat energetic',
                ],
            ], 'has_more' => false]),
        ];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(array_merge($defaults, $overrides));
    }

    protected function makeWav48k(string $absPath, int $samples = 48000, float $freq = 0.0): void
    {
        $dir = dirname($absPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $dataBytes = $samples * 2;
        $buf = pack('N', 0x52494646).pack('V', 36 + $dataBytes).pack('N', 0x57415645).pack('N', 0x666d7420).pack('V', 16).pack('v', 1).pack('v', 1).pack('V', 48000).pack('V', 96000).pack('v', 2).pack('v', 16).pack('N', 0x64617461).pack('V', $dataBytes);
        $pcm = '';
        for ($i = 0; $i < $samples; $i++) {
            $v = $freq > 0 ? (int) (sin(2 * M_PI * $freq * $i / 48000) * 3000) : 0;
            $pcm .= pack('v', $v & 0xFFFF);
        }
        file_put_contents($absPath, $buf.$pcm);
    }
}
