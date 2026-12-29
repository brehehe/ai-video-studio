<?php

namespace Tests\Feature;

use App\Jobs\GenerateKriukartaPlanJob;
use App\Jobs\RunKriukartaConceptJob;
use App\Jobs\RunNonuProjectJob;
use App\Models\Character;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Nonu\ConceptDirector;
use App\Services\Nonu\KriukartaConcept;
use App\Services\Nonu\KriukartaStudio;
use App\Services\Nonu\NonuStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KriukartaConceptTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $storage = Storage::fake('local');
        config(['filesystems.disks.local.root' => $storage->path('')]);
        if (DB::getDriverName() === 'sqlite') {
            // Migrasi constraint 2d_cartoon hanya berjalan di PostgreSQL; longgarkan cek SQLite untuk tes.
            DB::statement('PRAGMA ignore_check_constraints = ON');
        }
        Queue::fake();
        $this->user = User::factory()->create(['email' => 'owner@studio.local']);
        $this->actingAs($this->user);
    }

    /** @return array<string,mixed> */
    private function plan(): array
    {
        return [
            'title' => 'Kasbon, Satpam Bakwan',
            'concept' => 'Jebri minta kasbon bakwan ke Bu Taktik.',
            'logline' => 'Kasbon menjaga bakwan dengan caranya sendiri.',
            'source' => 'test',
            'style' => (string) config('kriukarta.style'),
            'slogan' => (string) config('kriukarta.slogan'),
            'duration_sec' => 15,
            'ratio' => '16:9',
            'scenes' => [
                [
                    'title' => 'Ide Cepat', 'setting' => 'warung', 'action' => 'Jebri menunjuk ponsel dengan yakin, Kasbon menatap bakwan.',
                    'cast' => ['Jebri Kilat', 'Bu Taktik', 'Kasbon'],
                    'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'Bu, aku punya ide cepat!']],
                    'fx' => 'JRENG!', 'duration_sec' => 7.5,
                ],
                [
                    'title' => 'Punchline', 'setting' => 'gang', 'action' => 'Bu Taktik tersenyum bijak, Jebri menggaruk kepala.',
                    'cast' => ['Bu Taktik', 'Jebri Kilat'],
                    'lines' => [
                        ['speaker' => 'Bu Taktik', 'words' => 'Jangan lupa bayar, ya.'],
                        ['speaker' => 'Jebri Kilat', 'words' => 'Siap, Bu!'],
                    ],
                    'fx' => '', 'duration_sec' => 7.5,
                ],
            ],
        ];
    }

    private function fakeDirector(): void
    {
        $plan = $this->plan();
        $this->mock(ConceptDirector::class, function ($mock) use ($plan) {
            $mock->shouldReceive('generate')->once()->andReturn($plan);
        });
    }

    public function test_setup_mengimpor_15_tokoh_dan_latar_2d(): void
    {
        $result = app(KriukartaStudio::class)->install();
        $this->assertSame(15, $result['characters']);
        $this->assertSame(3, $result['backgrounds']);
        $this->assertSame(15, Character::query()->where('style_type', '2d_cartoon')->count());
        $this->assertFileExists(NonuStorage::abs('nonu/kriukarta/bg/warung.png'));
        $this->assertFileExists(NonuStorage::abs('nonu/kriukarta/chars/01-Jebri-Kilat.png'));

        $again = app(KriukartaStudio::class)->install();
        $this->assertSame(15, $again['characters']);
        $this->assertSame(15, Character::query()->where('style_type', '2d_cartoon')->count());
    }

    public function test_pratinjau_dan_jalankan_konsep_kriukarta_lewat_antrean(): void
    {
        app(KriukartaStudio::class)->install();
        $this->fakeDirector();
        $payload = [
            'title' => 'Kasbon, Satpam Bakwan',
            'concept' => 'Jebri minta kasbon bakwan ke Bu Taktik, lalu Kasbon ikut memakan bakwannya.',
            'duration_sec' => 15, 'ratio' => '16:9', 'cast_ids' => [],
        ];

        // 1) Pratinjau naskah berjalan di antrean (tidak menahan request web).
        $this->postJson('/nonu/kriukarta/preview', $payload)->assertStatus(202)->assertJsonPath('data.status', 'pending');
        $planJob = Queue::pushed(GenerateKriukartaPlanJob::class)->first();
        $this->assertNotNull($planJob);
        $planJob->handle(app(KriukartaConcept::class));
        $status = $this->getJson('/nonu/kriukarta/preview/'.$planJob->token)->assertOk();
        $status->assertJsonPath('data.status', 'ready')->assertJsonPath('data.plan.title', 'Kasbon, Satpam Bakwan');
        $token = $status->json('data.plan.plan_token');
        $this->assertNotEmpty($token);

        // 2) Jalankan video: langsung mengembalikan placeholder, naskah & adegan disiapkan di antrean.
        $run = $this->postJson('/nonu/kriukarta/run', $payload + ['plan_token' => $token, 'idempotency_key' => 'kriukarta-test-1'])->assertStatus(202);
        $id = $run->json('data.id');
        $runJob = Queue::pushed(RunKriukartaConceptJob::class)->first();
        $this->assertNotNull($runJob);
        $runJob->handle(app(KriukartaConcept::class));

        $project = VideoProject::findOrFail($id);
        $this->assertSame('processing', $project->status);
        $this->assertSame('queued', $project->stage);
        $this->assertSame('2d_cartoon', $project->visual_style);
        $this->assertSame('16:9', $project->options['ratio']);
        $this->assertSame('fullhd', $project->options['resolution']);
        $this->assertSame('local', $project->options['artwork']['speech_model']);
        $this->assertSame('remotion', $project->options['artwork']['renderer']);
        $this->assertSame('kriukarta_2d_layers', $project->options['artwork']['hyperframes']['engine']);
        $hfScenes = $project->options['artwork']['hyperframes']['scenes'];
        $this->assertCount(2, $hfScenes);
        $this->assertSame('nonu/kriukarta/bg/warung.png', $hfScenes[0]['background']);
        $this->assertCount(3, $hfScenes[0]['layers']);
        $this->assertNotEmpty($hfScenes[0]['beats']);
        $this->assertSame('nonu/kriukarta/bg/gang.png', $hfScenes[1]['background']);
        $this->assertContains('kring', array_column($project->options['artwork']['sfx_cues'], 'sound'));
        $this->assertSame(['Jebri Kilat', 'Bu Taktik', 'Kasbon'], array_column($hfScenes[0]['layers'], 'name'));
        $this->assertSame(2, $project->scenes()->count());

        $first = $project->scenes()->first();
        $this->assertNotNull($first->illustration_image_path);
        $this->assertFileExists(NonuStorage::abs($first->illustration_image_path));
        $this->assertSame('Jebri Kilat', $first->parsed_scene_prompt['direction']['art']['lines'][0]['speaker'] ?? null);
        Queue::assertPushed(RunNonuProjectJob::class, fn ($job) => $job->projectId === $id);

        // 3) Permintaan ulang dengan idempotency key sama mengembalikan proyek yang sama.
        $this->postJson('/nonu/kriukarta/run', $payload + ['idempotency_key' => 'kriukarta-test-1'])
            ->assertOk()->assertJsonPath('data.id', $id);
    }
}
