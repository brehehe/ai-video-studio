<?php

namespace Tests\Feature;

use App\Jobs\RunNonuProjectJob;
use App\Models\Character;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Animation\KaggleQuota;
use App\Services\Nonu\KaggleMotion;
use App\Services\Nonu\NonuStorage;
use App\Services\Nonu\WarungAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IllustratedScriptTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = <<<'MD'
# 🎬 Senja di tepi danau
**Visual:** Gambar cat air\
**Durasi:** 16 detik
**Rasio:** 16:9 (lanskap)
**Jumlah:** 2 karakter dan 2 scene
## 1. Karakter
| Karakter | Penampilan | Suara |
| --- | --- | --- |
| **Nita, 26 tahun** | Gadis berkacamata | Ramah |
| **Pak Adi, 59 tahun** | Penjaga | Berat |
## 2. Narasi cerita
Matahari hampir tenggelam.
## 3. Storyboard dan dialog
### Scene 01 — Bertemu
**Durasi 00–08 detik**
**Visual:** Nita di tepi danau.
**Dialog**
- **Pak Adi:** “Sudah sore.”
- **Nita:** “Tunggu!”
**Kamera:** Lebar
### Scene 02 — Pulang
**Durasi:** 8 detik
**Dialog**
- **Nita:** “Yuk.”
Nita mengambil tasnya.
- **Pak Adi:** “Ayo kita pulang!”
**Ending:** Keduanya tersenyum.
MD;

    protected function setUp(): void
    {
        parent::setUp();
        $storage = Storage::fake('local');
        config(['filesystems.disks.local.root' => $storage->path('')]);
        Queue::fake();
        $this->actingAs(User::factory()->create());
    }

    private function image(string $kind): string
    {
        return $this->post('/nonu/scripts/image', ['file' => UploadedFile::fake()->image('tes.jpg', 80, 120), 'label' => 'Foto', 'kind' => $kind])->assertCreated()->json('data.id');
    }

    public function test_warung_audio_export_uses_only_the_project_owners_library(): void
    {
        $owner = auth()->id();
        $image = $this->image('illustration');
        $input = ['script' => self::SCRIPT, 'images' => [$image, $image], 'warung_audio' => true, 'idempotency_key' => 'audio1'];
        $this->postJson('/nonu/scripts/run', $input)->assertUnprocessable()->assertJsonValidationErrors('warung_audio');
        Queue::assertNothingPushed();
        foreach (['gerobak.wav', 'warung.wav', 'denting.wav'] as $name) {
            Storage::disk('local')->put("nonu/sound-library/$owner/warung/$name", 'test-'.$name);
        }
        $id = $this->postJson('/nonu/scripts/run', $input)->assertCreated()
            ->assertJsonPath('data.options.artwork.warung_audio', true)->json('data.id');
        $work = NonuStorage::workAbs($id);
        WarungAudio::stage($owner, $work);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($work.'/warung.zip'));
        $this->assertSame(3, $zip->numFiles);
        $this->assertSame('test-warung.wav', $zip->getFromName('assets/warung.wav'));
        $zip->close();
        $url = "/nonu/projects/$id/exports/warung";
        $this->get($url)->assertDownload();
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        $this->assertFalse(WarungAudio::available(auth()->id()));
    }

    public function test_preview_respects_custom_art_and_keeps_actions_separate(): void
    {
        $this->postJson('/nonu/scripts/preview', ['script' => self::SCRIPT])->assertOk()
            ->assertJsonPath('data.title', 'Senja di tepi danau')->assertJsonPath('data.style', 'Gambar cat air')
            ->assertJsonPath('data.cast.1.name', 'Pak Adi')->assertJsonPath('data.cast.1.age', 59)
            ->assertJsonPath('data.scenes.1.start', 8)->assertJsonPath('data.scenes.1.duration_sec', 8)
            ->assertJsonPath('data.scenes.1.notes.0.after', 1)->assertJsonCount(2, 'data.scenes.1.lines')
            ->assertJsonPath('data.scenes.1.lines.1.words', 'Ayo kita pulang!');
        Queue::assertNothingPushed();
        foreach ([['00–08', '02–08'], ['16 detik', '14 detik'], ['Pak Adi:**', 'Adi:**'], ['16:9', '2:3'], ['Scene 02', 'Scene 03']] as [$from,$to]) {
            $this->postJson('/nonu/scripts/preview', ['script' => str_replace($from, $to, self::SCRIPT)])->assertUnprocessable();
        }
    }

    public function test_queue_keeps_roles_timing_and_sources_across_edits(): void
    {
        $id = $this->image('illustration');
        $portrait = $this->image('character');
        $body = ['script' => self::SCRIPT, 'images' => [$id, $id], 'motion' => true, 'portraits' => [$portrait, null], 'idempotency_key' => 'a',
            'focus' => [['0' => ['x' => .4, 'y' => .3]], []], 'voices' => ['F2', 'M1']];
        $project = $this->postJson('/nonu/scripts/run', $body)->assertCreated()->assertJsonPath('data.artwork_style', 'Gambar cat air')
            ->assertJsonPath('data.options.artwork.motion', true)->assertJsonPath('data.options.ratio', '16:9')->assertJsonPath('data.scenes.0.parsed_scene_prompt.direction.art.cast.Nita.x', .4)
            ->assertJsonPath('data.scenes.0.narration_text', "Pak Adi: \"Sudah sore.\"\nNita: \"Tunggu!\"")->json('data');
        $this->postJson('/nonu/scripts/run', $body)->assertOk()->assertJsonPath('data.id', $project['id']);
        Queue::assertPushed(RunNonuProjectJob::class, 1);
        $body['parent_id'] = $project['id'];
        $body['idempotency_key'] = 'b';
        $body['script'] = str_replace('Yuk.', 'Mari.', self::SCRIPT);
        $this->postJson('/nonu/scripts/run', $body)->assertCreated()->assertJsonPath('data.options.parent_id', $project['id']);
        $this->assertCount(2, Character::where('user_id', auth()->id())->get());
        $this->assertSame(self::SCRIPT, VideoProject::findOrFail($project['id'])->options['artwork']['script']);
        $this->getJson('/nonu/tasks?images=1')->assertJsonCount(2, 'data');
        $this->actingAs(User::factory()->create());
        $this->postJson('/nonu/scripts/run', $body)->assertNotFound();
        unset($body['parent_id']);
        $this->postJson('/nonu/scripts/run', $body)->assertNotFound();
        $this->getJson('/nonu/tasks?images=1')->assertJsonCount(0, 'data');
    }

    public function test_rejects_missing_images_invalid_focus_and_unknown_voice(): void
    {
        $id = $this->image('illustration');
        $body = ['script' => self::SCRIPT, 'images' => [$id, $id], 'idempotency_key' => 'a'];
        foreach ([['images' => [$id]], ['voices' => ['invalid']], ['focus' => [['steam' => ['x' => 4, 'y' => 0]]]]] as $invalid) {
            $this->postJson('/nonu/scripts/run', $invalid + $body)->assertUnprocessable();
        }
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('video_projects', 0);
    }

    public function test_gpu_job_is_private_and_uses_only_scene_assets_and_directions(): void
    {
        $id = $this->image('illustration');
        $body = ['script' => self::SCRIPT, 'images' => [$id, $id], 'idempotency_key' => 'gpu', 'motion' => true, 'full_motion' => true,
            'motion_prompts' => ['She waves.', null]];
        config(['animation.kaggle.enabled' => false]);
        $this->postJson('/nonu/scripts/run', $body)->assertUnprocessable()->assertJsonValidationErrors('full_motion');
        Queue::assertNothingPushed();
        config(['animation.kaggle.enabled' => true, 'animation.kaggle.username' => 'tester', 'animation.kaggle.key' => 'KGAT_testkey', 'animation.kaggle.cli' => PHP_BINARY, 'animation.kaggle.dataset' => null]);
        $this->postJson('/nonu/scripts/run', ['motion_prompts' => [str_repeat('u', 1201)]] + $body)->assertUnprocessable();
        $projectId = $this->postJson('/nonu/scripts/run', $body)->assertCreated()->assertJsonPath('data.options.artwork.motion', false)
            ->assertJsonPath('data.options.artwork.full_motion', true)->assertJsonPath('data.options.artwork.motion_prompts.0', 'She waves.')->json('data.id');
        $project = VideoProject::findOrFail($projectId);
        $quota = app(KaggleQuota::class);
        $motion = new class($quota) extends KaggleMotion
        {
            public array $steps = [];

            public array $uploads = [];

            public string $status = 'RUNNING';

            protected function cli(string $dir, array $args): string
            {
                $this->steps[] = $args;
                if ($args[1] === 'create') {
                    $this->uploads = array_map('basename', glob($dir.'/input/*'));
                    $this->manifest = file_get_contents($dir.'/input/motion.json');
                }
                if ($args[1] === 'output') {
                    $clips = [];
                    foreach (json_decode($this->manifest, true)['scenes'] as $scene) {
                        $name = 'motion_'.$scene['number'].'.mp4';
                        $clips[] = ['name' => $name, 'frames' => 97];
                        touch($dir.'/clips/'.$name);
                    }
                    file_put_contents($dir.'/clips/motion_result.json', json_encode(['gpu' => 'GPU', 'clips' => $clips, 'seconds' => 120]));
                }

                return match (implode(' ', array_slice($args, 0, 2))) {
                    'datasets status' => 'ready','kernels push' => 'successfully pushed','kernels status' => 'KernelWorkerStatus.'.$this->status, default => 'ok',
                };
            }

            public string $manifest;
        };
        $this->assertFalse($motion->advance($project));
        $this->assertSame(['dataset-metadata.json', 'motion.json', 'scene_1.png', 'scene_2.png'], $motion->uploads);
        $this->assertNotContains('--public', $motion->steps[0]);
        $this->assertStringNotContainsString('Sudah sore', $motion->manifest);
        $this->assertStringContainsString('Nita mengambil tasnya', $motion->manifest);
        $this->assertFalse($motion->advance($project));
        $metadata = json_decode(file_get_contents(NonuStorage::projectAbs($projectId).'/kaggle/kernel/kernel-metadata.json'), true);
        $this->assertTrue($metadata['is_private'] && $metadata['enable_gpu']);
        $this->assertContains('NvidiaTeslaT4', $motion->steps[2]);
        $this->assertFalse($motion->advance($project));
        $motion->status = 'COMPLETE';
        $this->assertTrue($motion->advance($project));
        $this->assertTrue($motion->advance($project));
        $this->assertSame(120, $quota->state()['used_seconds']);
        $this->assertCount(6, $motion->steps);
        $project->update(['status' => 'completed']);
        $body['parent_id'] = $projectId;
        $body['idempotency_key'] = 'sound-revision';
        $id = $this->postJson('/nonu/scripts/run', $body)->assertCreated()->json('data.id');
        $this->assertTrue($motion->advance(VideoProject::findOrFail($id)));
        $this->assertCount(6, $motion->steps);
        $body['motion_takes'] = [null, ['seed' => 75911, 'frames' => 120]];
        $body['idempotency_key'] = 'invalid-take';
        $this->postJson('/nonu/scripts/run', $body)->assertUnprocessable();
        $body['motion_takes'][1]['frames'] = 121;
        $body['motion_prompts'][1] = 'She grabs a bag.';
        $body['idempotency_key'] = 'last-scene';
        $id = $this->postJson('/nonu/scripts/run', $body)->assertCreated()->json('data.id');
        $revision = VideoProject::findOrFail($id);
        $this->assertFalse($motion->advance($revision));
        $this->assertSame(75911, json_decode($motion->manifest, true)['scenes'][0]['seed']);
        $this->assertSame(['dataset-metadata.json', 'motion.json', 'scene_2.png'], $motion->uploads);
        $this->assertFalse($motion->advance($revision));
        $this->assertTrue($motion->advance($revision));
        $info = json_decode(file_get_contents(NonuStorage::projectAbs($id).'/kaggle/clips/motion_result.json'), true);
        $this->assertTrue($info['clips'][0]['reused']);
        $this->assertSame('motion_2.mp4', $info['clips'][1]['name']);
        $this->assertSame(240, $quota->state()['used_seconds']);
    }
}
