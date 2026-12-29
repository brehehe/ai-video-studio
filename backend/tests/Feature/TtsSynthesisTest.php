<?php

namespace Tests\Feature;

use App\Models\KkProject;
use App\Models\KkRequest;
use App\Models\KkReservation;
use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Services\Kriukarta\KriukartaPaths;
use App\Services\Kriukarta\KriukartaSettings;
use App\Services\Kriukarta\LocalTts;
use App\Services\Kriukarta\TtsException;
use App\Services\Kriukarta\TtsSynthesisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class TtsSynthesisTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    private function makeRevisionSegment($team, $user, string $text = 'Halo dari Kriukarta.', string $workspace = 'ws_test_1'): array
    {
        $catalog = $this->catalogForTeam($team);
        $project = KkProject::query()->create(['team_id' => $team->id, 'owner_id' => $user->id, 'title' => 'Tes TTS']);
        $revision = KkRevision::query()->create([
            'team_id' => $team->id, 'project_id' => $project->id, 'revision_no' => 1, 'title' => 'Tes TTS', 'narrative' => $text,
            'profile' => [], 'cast_version' => 1, 'catalog_id' => $catalog->id, 'manifest_hash' => $catalog->manifest_hash,
            'hash_input' => hash('sha256', 'x'), 'status' => 'synthesizing', 'progress' => 55, 'idempotency_key' => 'idem-'.uniqid(),
        ]);
        $segment = KkSegment::query()->create([
            'team_id' => $team->id, 'revision_id' => $revision->id, 'seq' => 0, 'source_start' => 0, 'source_end' => strlen($text),
            'raw_text' => $text, 'display_text' => $text, 'spoken_text' => $text, 'type' => 'narration', 'speaker' => '-1',
            'voice_snapshot' => [], 'status' => 'pending',
        ]);
        $voice = [
            'provider' => 'elevenlabs', 'voice_id' => 'voice_narrator_01', 'provider_voice_id' => 'voice_narrator_01',
            'voice_name' => 'Rony', 'role_slug' => 'narator', 'role_id' => -1, 'model_id' => 'eleven_multilingual_v2',
            'settings' => ['stability' => 0.51, 'similarity_boost' => 0.76, 'speed' => 1.01],
            'workspace' => $workspace, 'pool_id' => null, 'voice_row_id' => null, 'cast_version' => 1, 'fallback' => false,
        ];
        $segment->forceFill(['voice_snapshot' => $voice])->save();

        return [$revision, $segment->fresh(), $voice];
    }

    private function wavBytes(int $samples = 48000): string
    {
        $tmp = '/tmp/kk-test-'.uniqid().'.wav';
        $this->makeWav48k($tmp, $samples, 220);
        $bytes = file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }

    private function speechResponse(string $text, ?string $mode = 'ok'): array
    {
        return [
            'audio_base64' => base64_encode($this->wavBytes(48000)),
            'alignment' => [
                'characters' => preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY),
                'character_start_times_seconds' => array_map(fn ($i) => round($i * 0.04, 3), range(0, mb_strlen($text) - 1)),
                'character_end_times_seconds' => array_map(fn ($i) => round(($i + 1) * 0.04, 3), range(0, mb_strlen($text) - 1)),
            ],
            'normalized_alignment' => null,
        ];
    }

    public function test_local_tts_generates_wav_and_estimated_alignment(): void
    {
        $this->setUpKriukarta();
        $dir = KriukartaPaths::cacheDir('test-local');
        $out = $dir.'/local-'.uniqid().'.wav';
        $result = app(LocalTts::class)->synthesize('Halo semua, selamat pagi.', 'local:omar', $out);
        $this->assertFileExists($out);
        $this->assertGreaterThan(0.3, $result['duration_sec']);
        $this->assertStringStartsWith('piper-', $result['engine']);
        $this->assertSame(mb_strlen('Halo semua, selamat pagi.'), count($result['alignment']['characters']));
        $this->assertSame(count($result['alignment']['characters']), count($result['alignment']['character_end_times_seconds']));
        @unlink($out);
    }

    public function test_live_disabled_never_calls_elevenlabs_and_waits_setup(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        [$revision, $segment, $voice] = $this->makeRevisionSegment($team, $user);
        config(['kriukarta.tts.live' => false]);
        Http::fake();
        try {
            app(TtsSynthesisService::class)->synthesize($revision, $segment, $voice);
            $this->fail('Seharusnya menunggu setup');
        } catch (TtsException $e) {
            $this->assertSame('TTS_NOT_LIVE', $e->errorCode);
            $this->assertSame('waiting_setup', $e->waitingState);
        }
        Http::assertNothingSent();
        $this->assertSame(0, KkReservation::query()->count());
    }

    public function test_elevenlabs_success_reserves_confirms_and_cache_hit_skips_second_call(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team, ['provider_workspace_id' => 'ws_test_1', 'plan_limit' => 10000, 'plan_used' => 1000, 'sync_at' => now()]);
        $key = $this->createTestKey($team, $pool, ['own_limit' => 5000, 'own_used' => 100, 'internal_cap' => 4000]);
        [$revision, $segment, $voice] = $this->makeRevisionSegment($team, $user);
        config(['kriukarta.tts.live' => true, 'kriukarta.episode_credit_ceiling' => 1000, 'kriukarta.rate_ceiling' => 1.0]);
        app(KriukartaSettings::class)->set('tts_live_enabled', true);
        $this->fakeElevenLabs([
            'https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response($this->speechResponse($segment->spoken_text)),
        ]);
        $service = app(TtsSynthesisService::class);
        $first = $service->synthesize($revision, $segment, $voice);
        $this->assertFalse($first['cache_hit']);
        $this->assertSame('ready', $first['status']);
        $this->assertFileExists(KriukartaPaths::absolutePrivate($first['path']));
        $this->assertSame('elevenlabs', $first['provider']);
        $this->assertNotNull($first['alignment']);
        $this->assertSame(1, KkReservation::query()->count());
        $res = KkReservation::query()->firstOrFail();
        $this->assertSame('confirmed', $res->state);
        $this->assertSame(22.0, (float) $res->actual); // ceil(20 chars * 1 * 1.1)
        $this->assertSame(1, KkRequest::query()->count());
        $this->assertSame('received', KkRequest::query()->first()->status);
        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_contains($req->url(), 'with-timestamps') && $req->hasHeader('xi-api-key', app(\App\Services\Kriukarta\KeyManager::class)->token($key)));
        $payload = Http::recorded()[0][0]->data();
        $this->assertArrayNotHasKey('language_code', $payload);
        $this->assertSame('eleven_multilingual_v2', $payload['model_id']);

        $second = $service->synthesize($revision, $segment, $voice);
        $this->assertTrue($second['cache_hit']);
        $this->assertSame(1, KkReservation::query()->count());
        $this->assertSame(1, KkRequest::query()->count());
        Http::assertSentCount(1);

        $otherKey = $service->cacheKey($team->id, $voice, $segment->spoken_text.'!');
        $this->assertNotSame($service->cacheKey($team->id, $voice, $segment->spoken_text), $otherKey);
        $changedVoice = $voice;
        $changedVoice['settings']['speed'] = 1.2;
        $this->assertNotSame($service->cacheKey($team->id, $voice, $segment->spoken_text), $service->cacheKey($team->id, $changedVoice, $segment->spoken_text));
    }

    public function test_ambiguous_timeout_holds_reservation_and_never_retries_post(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team, ['provider_workspace_id' => 'ws_test_1']);
        $key = $this->createTestKey($team, $pool);
        [$revision, $segment, $voice] = $this->makeRevisionSegment($team, $user);
        config(['kriukarta.tts.live' => true, 'kriukarta.episode_credit_ceiling' => 1000]);
        app(KriukartaSettings::class)->set('tts_live_enabled', true);
        $this->fakeElevenLabs([
            'https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response(['detail' => ['code' => 'internal_error']], 500),
        ]);
        $service = app(TtsSynthesisService::class);
        try {
            $service->synthesize($revision, $segment, $voice);
            $this->fail('Seharusnya ambiguous');
        } catch (TtsException $e) {
            $this->assertSame('TTS_AMBIGUOUS', $e->errorCode);
            $this->assertSame('waiting_reconciliation', $e->waitingState);
        }
        $this->assertSame(1, KkReservation::query()->count());
        $this->assertSame('ambiguous', KkReservation::query()->first()->state);
        $this->assertSame('ambiguous', KkRequest::query()->first()->status);
        Http::assertSentCount(1);
        try {
            $service->synthesize($revision, $segment, $voice);
            $this->fail('Tidak boleh mengulang POST ambigu');
        } catch (TtsException $e) {
            $this->assertSame('TTS_AMBIGUOUS', $e->errorCode);
        }
        Http::assertSentCount(1);
        $this->assertFileExists(KriukartaPaths::cacheDir('tts/'.$team->id).'/'.$service->cacheKey($team->id, $voice, $segment->spoken_text).'.pending');
    }

    public function test_confirmed_rejections_release_hold_and_handle_auth_and_rate_limit(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team, ['provider_workspace_id' => 'ws_test_1']);
        $key = $this->createTestKey($team, $pool);
        [$revision, $segment, $voice] = $this->makeRevisionSegment($team, $user);
        config(['kriukarta.tts.live' => true, 'kriukarta.episode_credit_ceiling' => 1000]);
        app(KriukartaSettings::class)->set('tts_live_enabled', true);
        $this->fakeElevenLabs([
            'https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response(['detail' => ['code' => 'invalid_voice']], 422),
        ]);
        $service = app(TtsSynthesisService::class);
        try {
            $service->synthesize($revision, $segment, $voice);
            $this->fail('Seharusnya ditolak');
        } catch (TtsException $e) {
            $this->assertSame('ELEVEN_422_INVALID', $e->errorCode);
            $this->assertSame('failed', $e->waitingState);
        }
        $this->assertSame('rejected', KkReservation::query()->first()->state);
        $this->assertSame(0.0, (float) KkReservation::query()->first()->actual);
        $this->assertSame('rejected', KkRequest::query()->first()->status);

        // 401 on a fresh segment disables key
        $text2 = 'Kalimat kedua untuk uji autentikasi.';
        $second = KkSegment::query()->create([
            'team_id' => $revision->team_id, 'revision_id' => $revision->id, 'seq' => 1, 'source_start' => 0, 'source_end' => strlen($text2),
            'raw_text' => $text2, 'display_text' => $text2, 'spoken_text' => $text2, 'type' => 'narration', 'speaker' => '-1',
            'voice_snapshot' => $voice, 'status' => 'pending',
        ]);
        $this->fakeElevenLabs(['https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response(['detail' => ['code' => 'invalid_api_key']], 401)]);
        try {
            $service->synthesize($revision, $second, $voice);
            $this->fail('Seharusnya 401');
        } catch (TtsException $e) {
            $this->assertSame('ELEVEN_401_AUTH', $e->errorCode);
            $this->assertSame('waiting_setup', $e->waitingState);
        }
        $key->refresh();
        $this->assertFalse($key->enabled);
        $this->assertSame('auth_failed', $key->status);
    }

    public function test_rate_limit_sets_cooldown_and_waits_quota(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $pool = $this->createPool($team, ['provider_workspace_id' => 'ws_test_1']);
        $key = $this->createTestKey($team, $pool);
        [$revision, $segment, $voice] = $this->makeRevisionSegment($team, $user);
        config(['kriukarta.tts.live' => true, 'kriukarta.episode_credit_ceiling' => 1000]);
        app(KriukartaSettings::class)->set('tts_live_enabled', true);
        $this->fakeElevenLabs([
            'https://api.elevenlabs.io/v1/text-to-speech/*' => Http::response(['detail' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '45']),
        ]);
        try {
            app(TtsSynthesisService::class)->synthesize($revision, $segment, $voice);
            $this->fail('Seharusnya 429');
        } catch (TtsException $e) {
            $this->assertSame('ELEVEN_429_RATE', $e->errorCode);
            $this->assertSame('waiting_quota', $e->waitingState);
        }
        $key->refresh();
        $this->assertNotNull($key->cooldown_until);
        $this->assertTrue($key->cooldown_until->isFuture());
        $this->assertSame(0.0, (float) KkReservation::query()->first()->actual);
    }
}
