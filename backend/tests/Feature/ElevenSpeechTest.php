<?php

namespace Tests\Feature;

use App\Models\ElevenAccount;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Nonu\ElevenSpeech;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElevenSpeechTest extends TestCase
{
    use RefreshDatabase;

    private const ONE = 'key_1_not_a_real_secret';

    private const TWO = 'key_2_not_a_real_secret';

    private array $spent = [];

    private array $remaining = [];

    private array $tiers = [];

    private array $errors = [];

    private array $catalog = [];

    private array $readErrors = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            $key = $r->header('xi-api-key')[0];
            $this->assertStringStartsWith('https://api.elevenlabs.io/', $r->url());
            $endpoint = parse_url($r->url(), PHP_URL_PATH);
            if (isset($this->readErrors[$endpoint])) {
                if (is_array($this->readErrors[$endpoint])) {
                    return Http::response(...$this->readErrors[$endpoint]);
                }

                return Http::response(['detail' => ['status' => $this->readErrors[$endpoint], 'message' => 'Private key: '.$key]], 401);
            }
            if (str_ends_with($r->url(), '/v1/user')) {
                return Http::response(['workspace_id' => $key, 'subscription' => ['tier' => $this->tiers[$key] ?? 'creator', 'character_limit' => 1000, 'character_count' => 1000 - ($this->remaining[$key] ?? 1000), 'next_character_count_reset_unix' => 1893456000]]);
            }
            if (str_contains($r->url(), '/v2/voices?')) {
                return Http::response(['voices' => [['name' => 'Speaker', 'voice_id' => $this->catalog[$key] ?? 'voice123']], 'has_more' => false]);
            }
            $this->assertStringContainsString('/v1/text-to-speech/voice123?', $r->url());
            $this->assertSame('id', $r['language_code']);
            $this->spent[] = $key;
            if (isset($this->errors[$key])) {
                return Http::response(['detail' => ['status' => $this->errors[$key]]], 401);
            }

            return Http::response(str_repeat('a', 480), 200, ['Content-Type' => 'audio/mpeg', 'character-cost' => '12']);
        });
    }

    private function add(string $key, int $priority = 10): int
    {
        $response = $this->postJson('/nonu/eleven', ['api_key' => $key, 'label' => 'Demo', 'reserve' => 100, 'priority' => $priority])->assertOk();
        $this->assertStringNotContainsString($key, $response->getContent());
        $this->assertStringNotContainsString('api_key', $response->getContent());

        return ElevenAccount::latest('id')->firstOrFail()->id;
    }

    private function preview()
    {
        return $this->postJson('/nonu/eleven/preview', ['voice' => 'voice123', 'text' => 'Halo, kamu!', 'model' => 'eleven_v3']);
    }

    public function test_command_explains_missing_user_read_without_echoing_secrets(): void
    {
        $this->readErrors['/v1/user'] = 'missing_permissions';
        $this->artisan('studio:eleven-add')
            ->expectsQuestion('Nama akun', 'Demo')
            ->expectsQuestion('API key', self::ONE)
            ->expectsOutputToContain('profil workspace (HTTP 401). Izin kurang. Edit key dan aktifkan User → Read')
            ->doesntExpectOutputToContain(self::ONE)
            ->assertFailed();
        $this->assertDatabaseCount('eleven_accounts', 0);
        $this->assertSame([], $this->spent);
    }

    public function test_command_reports_current_error_code_and_request_id_for_http_400_without_saving_key(): void
    {
        $this->readErrors['/v1/user'] = [['detail' => [
            'status' => 'bad_request',
            'code' => 'workspace_access_denied',
            'message' => 'Private key: '.self::ONE,
            'request_id' => '3c807fc4c3a1705f9638ecc764a91c01',
        ]], 400];
        $this->artisan('studio:eleven-add')
            ->expectsQuestion('Nama akun', 'Totiyono Akun 1')
            ->expectsQuestion('API key', self::ONE)
            ->expectsOutputToContain('profil workspace (HTTP 400). Akses workspace ditolak')
            ->expectsOutputToContain('workspace_access_denied')
            ->expectsOutputToContain('3c807fc4c3a1705f9638ecc764a91c01')
            ->doesntExpectOutputToContain(self::ONE)
            ->assertFailed();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.elevenlabs.io/v1/user'
            && $request->hasHeader('xi-api-key', self::ONE)
            && $request->body() === '');
        $this->assertDatabaseCount('eleven_accounts', 0);
    }

    public function test_web_rejects_unsafe_diagnostic_fields_and_non_json_errors_on_http_400(): void
    {
        $key = 'secret_hidden_from_output';
        $input = ['label' => 'Demo', 'api_key' => $key, 'priority' => 1, 'reserve' => 500];
        $this->readErrors['/v1/user'] = [['detail' => ['code' => $key, 'request_id' => $key, 'message' => $key]], 400];
        $this->postJson('/nonu/eleven', $input)->assertUnprocessable()
            ->assertSeeText('HTTP 400')->assertDontSee($key);
        $this->readErrors['/v1/user'] = [['detail' => ['code' => 'invalid_parameters', 'status' => 'bad_request', 'param' => 'include_picture', 'message' => $key]], 400];
        $this->postJson('/nonu/eleven', $input)->assertUnprocessable()
            ->assertSeeText('kode=invalid_parameters, status=bad_request, param=include_picture')->assertDontSee($key);
        $this->readErrors['/v1/user'] = ['<html>'.$key.'</html>', 400, ['x-trace-id' => '1234567890abcdef1234567890abcdef']];
        $this->postJson('/nonu/eleven', $input)->assertUnprocessable()
            ->assertSeeText('non-JSON')->assertSeeText('1234567890abcdef1234567890abcdef')->assertDontSee($key);
        $this->assertDatabaseCount('eleven_accounts', 0);
    }

    public function test_connection_identifies_invalid_key_and_missing_voice_access_separately(): void
    {
        $input = ['label' => 'Demo', 'api_key' => self::ONE, 'priority' => 1, 'reserve' => 500];
        $this->readErrors = ['/v1/user' => 'invalid_api_key'];
        $this->postJson('/nonu/eleven', $input)->assertUnprocessable()
            ->assertSeeText('Key tidak diterima')->assertDontSee(self::ONE);
        $this->readErrors = ['/v2/voices' => 'missing_permissions'];
        $this->postJson('/nonu/eleven', $input)->assertUnprocessable()
            ->assertSeeText('daftar suara')->assertSeeText('voices_read')->assertDontSee(self::ONE);
        $this->assertDatabaseCount('eleven_accounts', 0);
        $this->assertSame([], $this->spent);
    }

    public function test_command_confirms_access_and_does_not_spend_speech_credits(): void
    {
        $this->artisan('studio:eleven-add')
            ->expectsQuestion('Nama akun', 'Demo')
            ->expectsQuestion('API key', self::ONE)
            ->expectsOutputToContain('Terhubung. Sisa kredit 1000. Tersedia 1 suara.')
            ->assertSuccessful();
        $this->assertDatabaseCount('eleven_accounts', 1);
        $this->assertSame([], $this->spent);
    }

    public function test_encrypt_deduplicate_and_isolate_accounts(): void
    {
        $id = $this->add(self::ONE);
        $account = ElevenAccount::findOrFail($id);
        $this->assertNotSame(self::ONE, $account->getRawOriginal('api_key'));
        $this->assertSame(self::ONE, $account->api_key);
        $this->postJson('/nonu/eleven', ['api_key' => self::ONE, 'label' => 'Demo', 'reserve' => 100, 'priority' => 2])->assertUnprocessable();
        $this->patchJson('/nonu/eleven/'.$id, ['reserve' => 300, 'priority' => 5, 'enabled' => false])->assertOk()->assertJsonPath('data.0.enabled', false);
        $this->postJson('/nonu/eleven/'.$id.'/refresh')->assertOk()->assertJsonPath('data.0.remaining', 1000);
        $this->preview()->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->getJson('/nonu/eleven')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/nonu/eleven/'.$id)->assertNotFound();
        $this->patchJson('/nonu/eleven/'.$id, ['enabled' => true])->assertNotFound();
        $this->assertSame([], $this->spent);
    }

    public function test_reserve_before_call_and_cost_update(): void
    {
        $this->add(self::TWO, 20);
        $this->add(self::ONE, 1);
        $this->remaining[self::ONE] = 110;
        $this->preview()->assertOk();
        $this->assertSame([self::TWO], $this->spent);
        $this->getJson('/nonu/eleven')->assertJsonPath('data.1.remaining', 988);
        $this->remaining[self::ONE] = 900;
        $this->preview()->assertOk();
        $this->assertSame([self::TWO, self::ONE], $this->spent);
    }

    public function test_only_explicit_quota_errors_switch_accounts(): void
    {
        $this->add(self::ONE);
        $this->add(self::TWO);
        $this->errors[self::ONE] = 'quota_exceeded';
        $this->preview()->assertOk();
        $this->assertSame([self::ONE, self::TWO], $this->spent);
        $this->errors[self::ONE] = 'invalid_api_key';
        $this->preview()->assertUnprocessable();
        $this->assertSame([self::ONE, self::TWO, self::ONE], $this->spent);
    }

    public function test_no_switch_if_voice_not_available_or_free_tier(): void
    {
        $this->catalog[self::TWO] = 'anotherId';
        $this->add(self::ONE);
        $second = $this->add(self::TWO);
        $this->remaining[self::ONE] = 10;
        $this->preview()->assertUnprocessable();
        unset($this->catalog[self::TWO]);
        $this->tiers[self::TWO] = 'free';
        $this->postJson('/nonu/eleven/'.$second.'/refresh')->assertOk();
        $this->preview()->assertUnprocessable();
        $this->assertSame([], $this->spent);
    }

    public function test_render_matches_by_character_and_caches_each_line_without_the_key(): void
    {
        $this->add(self::ONE);
        $storage = Storage::fake('local');
        config(['filesystems.disks.local.root' => $storage->path('')]);
        $project = new VideoProject;
        $project->id = (string) Str::uuid();
        $project->user_id = auth()->id();
        $project->options = ['artwork' => ['speech_model' => 'eleven_v3', 'eleven_voices' => ['Jaka' => 'voice123']]];
        $plan = ['cast' => [['id' => 'c1', 'name' => 'Jaka']], 'shots' => [['id' => 's1', 'speech' => [['speaker' => 'c1', 'words' => 'Aku lagi nunggu.']]]]];
        $speech = app(ElevenSpeech::class);
        foreach ([1, 2] as $attempt) {
            $speech->prepare($project, $plan, $storage->path(''), fn () => true);
        }
        $this->assertSame([self::ONE], $this->spent);
        $manifest = $storage->get('speech_inputs.json');
        $this->assertStringNotContainsString(self::ONE, $manifest);
        $row = json_decode($manifest, true)['s1_1'];
        $this->assertSame('voice123', $row['voice']);
        $this->assertFileExists($row['path']);
    }
}
