<?php

namespace Tests\Feature;

use App\Jobs\ProduceStudioTask;
use App\Jobs\RunNonuProjectJob;
use App\Models\Character;
use App\Models\StudioTask;
use App\Models\User;
use App\Services\Nonu\CharacterVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudioTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $disk = Storage::fake('local');
        config(['filesystems.disks.local.root' => $disk->path('')]);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
    }

    public function test_generated_image_can_be_saved_as_character_and_reused_as_reference(): void
    {
        $this->postJson('/nonu/tasks', ['kind' => 'character', 'prompt' => 'Ayu tersenyum', 'seed' => 32])->assertAccepted();
        Queue::assertPushed(ProduceStudioTask::class);
        $task = StudioTask::sole();
        $this->get('/nonu/tasks/'.$task->id.'/image')->assertNotFound();
        $image = UploadedFile::fake()->image('ayu.png', 80, 90);
        $task->update(['status' => 'ready', 'path' => $image->store('nonu/assets', 'local'), 'result' => ['vision' => ['shirt' => '123ABC']]]);
        $this->get($task->url)->assertOk();
        $this->postJson('/nonu/tasks', ['kind' => 'storyboard', 'reference_id' => $task->id])->assertAccepted()->assertJsonPath('data.input.prompt', 'Susun cerita pendek berdasarkan ilustrasi ini. Ayu tersenyum');
        $this->postJson('/nonu/tasks', ['kind' => 'storyboard'])->assertUnprocessable();
        $char = $this->postJson('/nonu/characters', ['name' => 'Ayu', 'age' => 27, 'references' => [$task->id],
            'voice_profile_id' => 'F2', 'profile' => ['personality' => 'ceria']])->assertCreated()
            ->assertJsonPath('data.appearance.locked', true)->assertJsonPath('data.appearance.shirt', '123ABC')->json('data');
        $this->postJson('/nonu/characters', ['name' => 'Ayu Biru', 'profile' => ['outfit' => 'baju biru'], 'references' => [$task->id]])->assertCreated()->assertJsonPath('data.appearance.shirt', '2F72B8');
        $this->postJson('/nonu/characters', ['name' => 'Ayu Hijau', 'shirt_color' => '#458956', 'profile' => ['outfit' => 'baju biru'], 'references' => [$task->id]])->assertCreated()->assertJsonPath('data.appearance.shirt', '458956');
        $variant = $this->postJson('/nonu/characters', ['name' => 'Ayu Dua', 'references' => [$task->id], 'voice_profile_id' => 'F1',
            'appearance' => ['height' => 170, 'hair' => 'sanggul', 'skin' => '#c98e63', 'pants' => '#15151F', 'pitch' => 1.02, 'speed' => 1.1]])
            ->assertCreated()->json('data');
        $spec = app(CharacterVault::class)->engineSpec(Character::findOrFail($variant['id']), '3d_cartoon');
        $this->assertSame('C98E63', $spec['skin']);
        $this->assertSame('sanggul', $spec['hair']);
        $this->assertSame('15151F', $spec['pants']);
        $this->assertSame(1.0, $spec['scale']);
        $this->assertSame(1.1, $spec['speed']);
        $this->assertSame(1.02, $spec['pitch']);
        $this->assertSame('F1', $spec['voice']);
        $this->getJson('/nonu/tasks?q=AYU&kind=character')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/nonu/tasks?q=ayu&kind=illustration')->assertOk()->assertJsonCount(0, 'data');
        $this->get($char['asset_url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $project = $this->postJson('/nonu/projects', ['title' => 'Cerita Ayu', 'narrative_raw' => 'Ayu berjalan.', 'ratio' => '16:9', 'caption' => 'srt_only', 'characters' => [['id' => $char['id']]],
            'global_asset_id' => $task->id, 'scenes' => [['narration_text' => 'Ayu berjalan', 'camera' => 'dekat'], ['narration_text' => 'Ayu menyapa']]])
            ->assertCreated()->assertJsonPath('data.options.ratio', '16:9')->assertJsonPath('data.scenes.0.parsed_scene_prompt.direction.camera', 'dekat')
            ->assertJsonPath('data.scenes.1.parsed_scene_prompt.source_asset_id', $task->id)->json('data');
        Queue::assertPushed(RunNonuProjectJob::class);
        $this->get($project['scenes'][0]['illustration_url'])->assertOk();
        $this->actingAs(User::factory()->create());
        $this->get($task->url)->assertNotFound();
        $this->get('/nonu/tasks')->assertJsonCount(0, 'data');
        $this->postJson('/nonu/projects', ['global_asset_id' => $task->id, 'narrative_raw' => 'X'])->assertNotFound();
        $this->postJson('/nonu/characters', ['name' => 'Ayu', 'references' => [$task->id]])->assertNotFound();
        $this->postJson('/nonu/tasks', ['kind' => 'character', 'prompt' => 'Gambar baru', 'reference_id' => $task->id])->assertNotFound();
        $this->get($char['asset_url'])->assertForbidden();
    }

    public function test_upload_validation_and_storyboard_submission(): void
    {
        $this->postJson('/nonu/tasks', ['kind' => 'character', 'file' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')])->assertUnprocessable();
        $this->post('/nonu/tasks', ['kind' => 'illustration', 'file' => UploadedFile::fake()->image('kampung.jpg')])->assertAccepted();
        $this->assertTrue(Storage::disk('local')->exists(StudioTask::sole()->path));
        $this->postJson('/nonu/tasks', ['kind' => 'storyboard', 'prompt' => 'Sari beli bakso', 'duration' => 15, 'automatic' => true,
            'characters' => [['name' => 'Sari']], 'reference' => '/etc/passwd'])->assertAccepted()->assertJsonMissingPath('data.input.reference');
        Queue::assertPushed(ProduceStudioTask::class, 2);
    }

    public function test_copy_preserves_old_illustrations_and_does_not_update_parent(): void
    {
        $payload = ['title' => 'Lama', 'narrative_raw' => 'Pagi hari', 'scenes' => [['narration_text' => 'Matahari terbit']]];
        $src = $this->post('/nonu/projects', $payload + ['illustrations' => [UploadedFile::fake()->image('pagi.png')]])->assertCreated()->json('data');
        $payload['parent_id'] = $src['id'];
        $payload['title'] = 'Baru';
        $payload['scenes'][0]['source_scene_id'] = $src['scenes'][0]['id'];
        $result = $this->postJson('/nonu/projects', $payload)->assertCreated()->json('data');
        $this->assertNotEquals($src['id'], $result['id']);
        $this->get($result['scenes'][0]['illustration_url'])->assertOk();
        $this->getJson('/nonu/projects/'.$src['id'])->assertJsonPath('data.title', 'Lama');
    }

    public function test_audio_only_scene_and_invalid_inputs(): void
    {
        $this->post('/nonu/projects', [
            'scenes' => json_encode([['narration_text' => '']]),
            'recordings' => [UploadedFile::fake()->create('dialog.wav', 5, 'audio/wav')],
        ])->assertCreated()->assertJsonPath('data.scenes.0.narration_text', '[Transkripsi otomatis]');
        Queue::assertPushed(RunNonuProjectJob::class);
        $this->postJson('/nonu/projects', ['title' => 'Fail', 'narrative_raw' => 'Teks', 'scenes' => [['narration_text' => '', 'camera' => 'invalid']]])->assertUnprocessable();
        $this->postJson('/nonu/characters', ['name' => 'Dummy', 'shirt_color' => 'invalid'])->assertUnprocessable();
    }

    public function test_automatic_storyboard_starts_one_render_and_manual_waits_for_review(): void
    {
        config(['cache.stores.redis' => ['driver' => 'array'], 'animation.tools_dir' => Storage::disk('local')->path(''), 'animation.python' => '/usr/bin/python3']);
        Storage::disk('local')->put('creative.py', <<<'PYTHON'
import json,sys
task = json.load(sys.stdin)
print(json.dumps(dict(names=['Ayu'],scenes=[dict(narration_text='Ayu: Halo!',duration_sec=5,location='gang',camera='dekat')])))
PYTHON);
        foreach ([false, true] as $auto) {
            $id = $this->postJson('/nonu/tasks', ['kind' => 'storyboard', 'prompt' => 'Ayu menyapa', 'duration' => 10, 'automatic' => $auto])->assertAccepted()->json('data.id');
            $job = new ProduceStudioTask($id);
            app()->call([$job, 'handle']);
            app()->call([$job, 'handle']);
            $task = StudioTask::findOrFail($id);
            $this->assertSame('ready', $task->status);
            $this->assertSame($auto, isset($task->result['project_id']));
        }
        Queue::assertPushed(RunNonuProjectJob::class, 1);
        $this->assertDatabaseCount('video_projects', 1);
    }
}
