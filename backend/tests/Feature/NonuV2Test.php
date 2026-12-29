<?php

namespace Tests\Feature;

use App\Jobs\RunNonuProjectJob;
use App\Models\Character;
use App\Models\ProjectScene;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Nonu\CharacterVault;
use App\Services\Nonu\NonuPipeline;
use App\Services\Nonu\NonuProjectManager;
use App\Services\Nonu\NonuScriptParser;
use App\Services\Nonu\NonuVoiceMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NonuV2Test extends TestCase
{
    use RefreshDatabase;

    private function user(?string $email = null): User
    {
        return User::factory()->create(['email' => $email ?: ('n' . uniqid() . '@test.local')]);
    }

    private function tempStorage(): string
    {
        $tmp = sys_get_temp_dir() . '/nonu_test_' . uniqid();
        @mkdir($tmp, 0775, true);
        config(['filesystems.disks.local.root' => $tmp]);
        Storage::forgetDisk('local');

        return $tmp;
    }

    public function test_halaman_nonu_dan_pustaka_karakter_global(): void
    {
        $u = $this->user();
        $this->actingAs($u)->get('/nonu')->assertOk()->assertInertia(fn ($page) => $page
            ->component('NonuStudio')
            ->has('config.styles', 2)
            ->has('config.voices', 10)
            ->has('characters', 5));
        $this->assertDatabaseHas('characters', ['name' => 'Sari', 'is_saved' => true, 'user_id' => null]);
        $this->assertDatabaseHas('characters', ['name' => 'Penjual Bakso', 'age' => 56]);
    }

    public function test_voice_mapper_usia_gender_dan_parser_terstruktur(): void
    {
        $vm = NonuVoiceMapper::map(56, 'laki-laki');
        $this->assertSame('M1', $vm['voice']);
        $this->assertLessThan(1.0, $vm['pitch']);
        $this->assertSame('F2', NonuVoiceMapper::map(28, 'perempuan', 'Sari')['voice']);
        $this->assertSame('M5', NonuVoiceMapper::map(10, 'laki-laki', 'Dika')['voice']);
        $this->assertSame('F3', NonuVoiceMapper::map(28, 'perempuan', 'Sari', null, 'F3')['voice']);
        $this->assertSame('perempuan', NonuVoiceMapper::detectGender('Ibu Rina'));
        $this->assertSame('laki-laki', NonuVoiceMapper::detectGender('Penjual Bakso'));

        $parser = new NonuScriptParser();
        $text = "Judul: Bakso Sore di Kampung\nGaya Visual: Manusia Realistis\nNarasi:\nScene 1: Sari: \"Pak, satu bakso hangat.\"\nScene 2: Penjual Bakso: \"Siap, sebentar.\"\nKarakter:\n- Sari (28 Tahun) [Perempuan]\n- Penjual Bakso (56 Tahun) - kumis, celemek biru\nVoice Over:\nNarator: M2\nSari: F2\nPenjual Bakso: M1";
        $p = $parser->parseStructured($text);
        $this->assertSame('Bakso Sore di Kampung', $p['title']);
        $this->assertSame('human_realistic', $p['visual_style']);
        $this->assertCount(2, $p['characters']);
        $this->assertSame('Sari', $p['characters'][0]['name']);
        $this->assertSame(28, $p['characters'][0]['age']);
        $this->assertSame(56, $p['characters'][1]['age']);
        $this->assertStringContainsString('celemek biru', (string) $p['characters'][1]['description']);
        $this->assertSame('M2', $p['voice_over']['narrator']);
        $this->assertSame('F2', $p['voice_over']['sari']);
        $scenes = $parser->splitScenes($p['narrative_raw']);
        $this->assertCount(2, $scenes);
        $this->assertStringContainsString('satu bakso hangat', $scenes[0]);
        $this->assertGreaterThan(2.0, $parser->estimateDurationSec($scenes[0]));
    }

    public function test_karakter_draft_sheet_svg_alias_dan_promote_ke_library(): void
    {
        $tmp = $this->tempStorage();
        $u = $this->user();
        $vault = app(CharacterVault::class);
        $c = $vault->createDraft($u, ['name' => 'Penjual Bakso Keliling', 'age' => 58, 'gender' => 'laki-laki', 'description' => 'kumis dan celemek biru'], 'human_realistic', false);
        $this->assertFalse($c->is_saved);
        $this->assertSame('human_realistic', $c->style_type);
        $this->assertSame('M1', $c->voice_profile_id);
        $this->assertStringContainsString('Penjual Bakso Keliling', (string) $c->prompt_dna);
        $this->assertNotNull($c->asset_path);
        $this->assertFileExists($tmp . '/' . $c->asset_path);
        $svg = file_get_contents($tmp . '/' . $c->asset_path);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('Penjual Bakso Keliling', $svg);

        $sari = $vault->findLibraryMatch($u, '@sari');
        $this->assertNotNull($sari);
        $this->assertNull($vault->findLibraryMatch($u, 'Penjual Bakso Keliling'));
        $promoted = $vault->promote($c, $u);
        $this->assertTrue($promoted->is_saved);
        $this->assertNotNull($vault->findLibraryMatch($u, 'penjual bakso keliling'));

        $other = $this->user();
        $this->actingAs($other)->postJson("/nonu/characters/{$c->id}/save")->assertStatus(403);
        $this->actingAs($u)->get("/nonu/characters/{$c->id}/asset")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($other)->get("/nonu/characters/{$c->id}/asset")->assertStatus(403);
    }

    public function test_endpoint_parse_dan_tambah_karakter(): void
    {
        $tmp = $this->tempStorage();
        $u = $this->user();
        $res = $this->actingAs($u)->postJson('/nonu/parse', [
            'text' => "Judul: Hujan di Sekolah\nGaya Visual: 3D Cartoon\nNarasi:\nScene 1: Sari: \"Hujan turun.\"\nScene 2: Narator: Sari membuka payung.\nKarakter:\n- Sari (28 Tahun)\n- Jaka (32 Tahun)",
        ]);
        $res->assertOk()->assertJsonPath('data.title', 'Hujan di Sekolah')
            ->assertJsonPath('data.visual_style', '3d_cartoon')
            ->assertJsonCount(2, 'data.scenes')
            ->assertJsonCount(2, 'data.characters')
            ->assertJsonPath('data.characters.0.match_saved_id', Character::where('name', 'Sari')->whereNull('user_id')->first()->id)
            ->assertJsonPath('data.characters.1.gender', 'laki-laki');
        $this->assertSame('M3', $res->json('data.characters.1.voice_profile_id'));

        $created = $this->actingAs($u)->postJson('/nonu/characters', [
            'name' => 'Bang Jago', 'age' => 24, 'gender' => 'laki-laki', 'description' => 'pemuda ceria', 'style_type' => '3d_cartoon', 'save' => true,
        ]);
        $created->assertStatus(201)->assertJsonPath('data.name', 'Bang Jago')->assertJsonPath('data.is_saved', true)
            ->assertJsonPath('data.voice_profile_id', 'M4');
        $this->assertFileExists($tmp . '/nonu/characters/' . $created->json('data.id') . '.svg');
        $this->actingAs($u)->getJson('/nonu/characters')->assertOk()->assertJsonFragment(['name' => 'Bang Jago']);
    }

    public function test_buat_proyek_nonu_lengkap_dengan_ilustrasi_dan_relasi_karakter(): void
    {
        Queue::fake();
        $tmp = $this->tempStorage();
        $u = $this->user();
        $sari = Character::whereNull('user_id')->where('name', 'Sari')->firstOrFail();
        $file = UploadedFile::fake()->image('ilustrasi.png', 300, 400);
        $payload = [
            'title' => 'Bakso Sore di Kampung',
            'visual_style' => 'human_realistic',
            'narrative_raw' => "Sore hari di kampung. Sari memesan bakso.",
            'narrator_voice' => 'F1',
            'bgm' => '1',
            'title_mode' => 'hook',
            'intro_text' => 'Selamat datang.',
            'outro_text' => '',
            'idempotency_key' => 'nonu-idem-1',
            'characters' => json_encode([['id' => $sari->id], ['name' => 'Penjual Bakso Keliling', 'age' => 56, 'gender' => 'laki-laki', 'description' => 'kumis, celemek biru']]),
            'scenes' => json_encode([
                ['narration_text' => 'Sari: "Pak, satu bakso hangat ya."', 'duration_sec' => 5, 'action_emotion' => 'memesan dengan ramah'],
                ['narration_text' => 'Penjual Bakso Keliling: "Siap, sebentar ya."', 'duration_sec' => 4.5, 'action_emotion' => 'tersenyum ramah'],
            ]),
            'scene_images' => [0 => $file],
        ];
        $res = $this->actingAs($u)->post('/nonu/projects', $payload, ['Accept' => 'application/json', 'Idempotency-Key' => 'nonu-idem-1']);
        $res->assertStatus(201)->assertJsonPath('data.status', 'processing')->assertJsonPath('data.title', 'Bakso Sore di Kampung')
            ->assertJsonCount(2, 'data.scenes')->assertJsonPath('data.scenes.0.narration_text', 'Sari: "Pak, satu bakso hangat ya."');
        $pid = $res->json('data.id');
        $this->assertDatabaseHas('video_projects', ['id' => $pid, 'visual_style' => 'human_realistic', 'status' => 'processing']);
        $project = VideoProject::with('scenes.characters')->findOrFail($pid);
        $this->assertCount(2, $project->scenes);
        $scene1 = $project->scenes->firstWhere('scene_order', 1);
        $this->assertNotNull($scene1->illustration_image_path);
        $this->assertFileExists($tmp . '/' . $scene1->illustration_image_path);
        $this->assertNull($project->scenes->firstWhere('scene_order', 2)->illustration_image_path);
        $draft = Character::where('name', 'Penjual Bakso Keliling')->firstOrFail();
        $this->assertFalse($draft->is_saved);
        $this->assertSame('human_realistic', $draft->style_type);
        $this->assertContains($sari->id, $scene1->characters->pluck('id')->all());
        $scene2 = $project->scenes->firstWhere('scene_order', 2);
        $this->assertContains($draft->id, $scene2->characters->pluck('id')->all());
        $this->assertSame('F1', $project->options['narrator_voice']);
        $this->assertTrue($project->options['bgm']);
        $this->assertSame('Selamat datang.', $project->options['intro_text']);
        Queue::assertPushed(RunNonuProjectJob::class, 1);

        // idempoten: permintaan sama tidak membuat proyek ganda
        $again = $this->actingAs($u)->post('/nonu/projects', $payload, ['Accept' => 'application/json', 'Idempotency-Key' => 'nonu-idem-1']);
        $again->assertStatus(200)->assertJsonPath('data.id', $pid);
        $this->assertSame(1, VideoProject::query()->count());
        Queue::assertPushed(RunNonuProjectJob::class, 1);

        // kepemilikan
        $other = $this->user();
        $this->actingAs($other)->getJson("/nonu/projects/{$pid}")->assertNotFound();
        $this->actingAs($other)->get("/nonu/projects/{$pid}/exports/mp4")->assertNotFound();
        $this->actingAs($u)->getJson("/nonu/projects/{$pid}")->assertOk()->assertJsonPath('data.id', $pid)
            ->assertJsonPath('data.characters.0.owned', false);
    }

    public function test_upload_ilustrasi_tidak_valid_ditolak(): void
    {
        Queue::fake();
        $this->tempStorage();
        $u = $this->user();
        $bad = UploadedFile::fake()->create('virus.txt', 2, 'text/plain');
        $res = $this->actingAs($u)->post('/nonu/projects', [
            'title' => 'Tes', 'visual_style' => '3d_cartoon', 'narrative_raw' => 'Sari berjalan.',
            'scenes' => json_encode([['narration_text' => 'Sari berjalan.', 'duration_sec' => 4]]),
            'characters' => json_encode([]),
            'scene_images' => [0 => $bad],
        ], ['Accept' => 'application/json']);
        $res->assertStatus(422);
        $this->assertSame(0, VideoProject::query()->count());
    }

    public function test_api_v1_nonu_capabilities_dan_proyek(): void
    {
        Queue::fake();
        $this->tempStorage();
        $u = $this->user();
        $this->actingAs($u, 'sanctum')->getJson('/api/v1/nonu/capabilities')->assertOk()
            ->assertJsonPath('nonu.version', '2.0')->assertJsonCount(2, 'nonu.styles')->assertJsonPath('nonu.narrator_voice', 'M2');
        $this->actingAs($u, 'sanctum')->getJson('/api/v1/characters')->assertOk()->assertJsonCount(5, 'data');
        $char = $this->actingAs($u, 'sanctum')->postJson('/api/v1/characters', ['name' => 'Mbak Rina', 'age' => 26, 'gender' => 'perempuan', 'save' => true]);
        $char->assertStatus(201)->assertJsonPath('data.voice_profile_id', 'F2');
        $store = $this->actingAs($u, 'sanctum')->postJson('/api/v1/nonu/projects', [
            'title' => 'Rina di Pasar', 'visual_style' => '3d_cartoon',
            'narrative_raw' => 'Rina membeli sayur di pasar.',
            'characters' => [['name' => 'Mbak Rina', 'age' => 26, 'gender' => 'perempuan']],
        ]);
        $store->assertStatus(201)->assertJsonPath('data.status', 'processing');
        $id = $store->json('data.id');
        $this->actingAs($u, 'sanctum')->getJson("/api/v1/nonu/projects/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->actingAs($u, 'sanctum')->postJson("/api/v1/nonu/projects/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'draft');
        $this->actingAs($u, 'sanctum')->postJson("/api/v1/nonu/projects/{$id}/render")->assertStatus(202)->assertJsonPath('data.status', 'processing');
        $other = $this->user();
        $this->actingAs($other, 'sanctum')->getJson("/api/v1/nonu/projects/{$id}")->assertNotFound();
    }

    public function test_frame_bounds_pipeline_nonu(): void
    {
        $plan = ['fps' => 30, 'shots' => [['ms' => 2550], ['ms' => 2250], ['ms' => 1550], ['ms' => 2350], ['ms' => 1300], ['ms' => 3200], ['ms' => 1800]]];
        $this->assertSame([0, 77, 144, 191, 261, 300, 396, 450], NonuPipeline::frameBounds($plan));
        $this->assertSame([0, 150, 300], NonuPipeline::frameBounds(['fps' => 30, 'shots' => [['ms' => 5000], ['ms' => 5000]]]));
    }
}
