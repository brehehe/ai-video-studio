<?php

namespace Tests\Feature;

use App\Jobs\GenerateKriukartaDraftJob;
use App\Jobs\RunKriukartaConceptJob;
use App\Jobs\RunNonuProjectJob;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Nonu\ConceptDirector;
use App\Services\Nonu\KriukartaChoreography;
use App\Services\Nonu\KriukartaConcept;
use App\Services\Nonu\KriukartaDrafts;
use App\Services\Nonu\KriukartaStudio;
use App\Services\Nonu\NonuStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KriukartaDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $storage = Storage::fake('local');
        config(['filesystems.disks.local.root' => $storage->path('')]);
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA ignore_check_constraints = ON');
        }
        Queue::fake();
        $this->actingAs(User::factory()->create(['email' => 'owner@studio.local']));
    }

    /** @return array<string,mixed> */
    private function plan(): array
    {
        return [
            'title' => 'Telepon dari Warung', 'concept' => 'HP Jebri bergetar lalu Bu Taktik menelepon Nala.',
            'logline' => 'Telepon dari warung bikin kacau.', 'source' => 'test',
            'style' => (string) config('kriukarta.style'), 'slogan' => (string) config('kriukarta.slogan'),
            'duration_sec' => 15, 'ratio' => '16:9',
            'scenes' => [
                [
                    'title' => 'HP Bergetar', 'setting' => 'warung',
                    'action' => 'HP Jebri bergetar di meja, Bu Taktik menelepon Nala.',
                    'denah' => 'Meja di tengah, Jebri duduk di kiri, Bu Taktik berdiri di kanan.',
                    'props' => ['meja', 'hp'], 'blocking' => [
                        ['name' => 'Jebri Kilat', 'posisi' => 'kiri', 'pose' => 'duduk'],
                        ['name' => 'Bu Taktik', 'posisi' => 'tengah', 'pose' => 'berdiri'],
                        ['name' => 'Nala Nalar', 'posisi' => 'kanan', 'pose' => 'berdiri'],
                    ],
                    'cast' => ['Jebri Kilat', 'Bu Taktik', 'Nala Nalar'],
                    'lines' => [
                        ['speaker' => 'Jebri Kilat', 'words' => 'HP-ku bergetar, Bu!'],
                        ['speaker' => 'Bu Taktik', 'words' => 'Tenang, aku menelepon Nala.'],
                    ],
                    'fx' => 'BRRRT!', 'duration_sec' => 7.5,
                ],
                [
                    'title' => 'Bayar Bakwan', 'setting' => 'warung',
                    'action' => 'Kasbon menyuap bakwan, Jebri membayar dengan koin ke Bu Taktik.',
                    'cast' => ['Jebri Kilat', 'Bu Taktik', 'Kasbon'],
                    'lines' => [
                        ['speaker' => 'Bu Taktik', 'words' => 'Gorengannya tetap bayar, Nak.'],
                        ['speaker' => 'Jebri Kilat', 'words' => 'Ini uangnya, Bu.'],
                    ],
                    'fx' => 'KRIUK!', 'duration_sec' => 7.5,
                ],
            ],
        ];
    }

    public function test_choreography_mengenali_detail_visual(): void
    {
        $choreo = app(KriukartaChoreography::class);
        $scene = $choreo->enrich([
            'action' => 'HP Jebri bergetar, Bu Taktik menelepon Nala. Kasbon menyuap bakwan. Jebri membayar koin.',
            'cast' => ['Jebri Kilat', 'Bu Taktik', 'Nala Nalar', 'Kasbon'],
            'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'Aku bayar sekarang.']],
            'duration_sec' => 8, 'setting' => 'warung',
        ]);
        $types = array_column($scene['details'], 'type');
        $this->assertContains('call_split', $types);
        $this->assertContains('eat', $types);
        $this->assertContains('pay', $types);
        $eat = collect($scene['details'])->firstWhere('type', 'eat');
        $this->assertSame('Kasbon', $eat['target']);
    }

    public function test_layout_menghormati_blocking_duduk_dan_meja(): void
    {
        $studio = app(KriukartaStudio::class);
        $studio->install();
        $layers = $studio->layout(['Jebri Kilat', 'Bu Taktik', 'Kasbon'], '16:9', [
            ['name' => 'Jebri Kilat', 'posisi' => 'kiri', 'pose' => 'duduk'],
            ['name' => 'Bu Taktik', 'posisi' => 'kanan', 'pose' => 'berdiri'],
        ], ['meja']);
        $map = collect($layers)->keyBy('name');
        $this->assertSame('duduk', $map['Jebri Kilat']['posture']);
        $this->assertLessThanOrEqual(0.62, $map['Jebri Kilat']['height']);
        $this->assertLessThan(0.36, $map['Jebri Kilat']['x']);
        $this->assertSame('berdiri', $map['Bu Taktik']['posture']);
        $this->assertGreaterThan(0.64, $map['Bu Taktik']['x']);
        $this->assertTrue($studio->tableNeeded($layers, ['meja']));
    }

    public function test_draf_bisa_diedit_per_adegan_lalu_digabung(): void
    {
        app(KriukartaStudio::class)->install();
        $plan = $this->plan();
        $this->mock(ConceptDirector::class, function ($mock) use ($plan) {
            $mock->shouldReceive('generate')->once()->andReturn($plan);
        });

        $created = $this->postJson('/nonu/kriukarta/drafts', [
            'title' => 'Telepon dari Warung', 'concept' => $plan['concept'], 'duration_sec' => 15,
            'ratio' => '16:9', 'caption' => 'burned_and_srt', 'title_mode' => 'hook', 'cast_ids' => [],
        ])->assertStatus(202);
        $draftId = $created->json('data.id');
        $job = Queue::pushed(GenerateKriukartaDraftJob::class)->first();
        $this->assertNotNull($job);
        $job->handle(app(KriukartaDrafts::class));

        $draft = $this->getJson('/nonu/kriukarta/drafts/'.$draftId)->assertOk();
        $draft->assertJsonPath('data.status', 'ready')->assertJsonCount(2, 'data.scenes');
        $types0 = array_column($draft->json('data.scenes.0.details'), 'type');
        $this->assertContains('call_split', $types0);

        // Edit adegan 1 (indeks 0) lalu simpan: detail visual dihitung ulang.
        $edited = $this->patchJson("/nonu/kriukarta/drafts/$draftId/scenes/0", [
            'title' => 'HP Bergetar Keras', 'setting' => 'gang', 'duration_sec' => 8,
            'action' => 'HP Jebri bergetar, Jebri menunjuk layar lalu membayar koin ke Bu Taktik.',
            'fx' => 'BRRRT!',
            'denah' => 'Meja di tengah, Jebri duduk di kiri, Bu Taktik berdiri di kanan.',
            'props' => ['meja', 'hp', 'koin'],
            'blocking' => [
                ['name' => 'Jebri Kilat', 'posisi' => 'kiri', 'pose' => 'duduk'],
                ['name' => 'Bu Taktik', 'posisi' => 'kanan', 'pose' => 'berdiri'],
                ['name' => 'Kasbon', 'posisi' => 'tengah', 'pose' => 'berdiri'],
            ],
            'cast' => ['Jebri Kilat', 'Bu Taktik', 'Kasbon'],
            'lines' => [['speaker' => 'Jebri Kilat', 'words' => 'HP-ku bergetar!']],
        ])->assertOk();
        $edited->assertJsonPath('data.scenes.0.title', 'HP Bergetar Keras')
            ->assertJsonPath('data.scenes.0.setting', 'gang')
            ->assertJsonPath('data.scenes.0.duration_sec', 8)
            ->assertJsonPath('data.scenes.0.denah', 'Meja di tengah, Jebri duduk di kiri, Bu Taktik berdiri di kanan.')
            ->assertJsonPath('data.scenes.0.table', true)
            ->assertJsonPath('data.scenes.0.layers.0.posture', 'duduk');
        $typesEdited = array_column($edited->json('data.scenes.0.details'), 'type');
        $this->assertContains('phone_buzz', $typesEdited);
        $this->assertContains('pay', $typesEdited);
        $this->assertSame(16, $edited->json('data.duration_sec'));

        // Gabungkan semua adegan menjadi satu episode.
        $assemble = $this->postJson("/nonu/kriukarta/drafts/$draftId/assemble", ['idempotency_key' => 'gabung-1'])->assertStatus(202);
        $projectId = $assemble->json('data.id');
        $runJob = Queue::pushed(RunKriukartaConceptJob::class)->first();
        $this->assertNotNull($runJob);
        $runJob->handle(app(KriukartaConcept::class));

        $project = VideoProject::findOrFail($projectId);
        $this->assertSame('processing', $project->status);
        $this->assertSame('2d_cartoon', $project->visual_style);
        $this->assertSame('remotion', $project->options['artwork']['renderer']);
        $this->assertSame(2, $project->scenes()->count());
        $hfScenes = $project->options['artwork']['hyperframes']['scenes'];
        $this->assertCount(2, $hfScenes);
        $actionTypes0 = array_column($hfScenes[0]['actions'], 'type');
        $this->assertContains('phone_buzz', $actionTypes0);
        $this->assertContains('pay', $actionTypes0);
        $actionTypes1 = array_column($hfScenes[1]['actions'], 'type');
        $this->assertContains('eat', $actionTypes1);
        $this->assertContains('pay', $actionTypes1);
        $sounds = array_column($project->options['artwork']['sfx_cues'], 'sound');
        $this->assertContains('getar', $sounds);
        $this->assertContains('gigit', $sounds);
        $this->assertContains('koin', $sounds);
        $this->assertSame('nonu/kriukarta/bg/gang.png', $hfScenes[0]['background']);
        $this->assertTrue($hfScenes[0]['table']);
        $this->assertSame('duduk', $hfScenes[0]['layers'][0]['posture']);
        $json = $this->getJson("/nonu/kriukarta/drafts/$draftId/json")->assertOk();
        $json->assertJsonPath('format', 'kriukarta-json-1')
            ->assertJsonPath('renderer', 'remotion')
            ->assertJsonPath('scenes.0.table', true)
            ->assertJsonPath('scenes.0.blocking.0.pose', 'duduk')
            ->assertJsonPath('scenes.0.denah', 'Meja di tengah, Jebri duduk di kiri, Bu Taktik berdiri di kanan.');
        $this->assertDatabaseHas('kriukarta_drafts', ['id' => $draftId, 'assembled_project_id' => $projectId]);
        $this->assertFileExists(NonuStorage::abs($project->scenes()->first()->illustration_image_path));
        Queue::assertPushed(RunNonuProjectJob::class, fn ($j) => $j->projectId === $projectId);

        // Proyek lain (pengguna lain) tidak boleh membaca draf ini.
        $this->actingAs(User::factory()->create(['email' => 'lain@example.test']));
        $this->getJson('/nonu/kriukarta/drafts/'.$draftId)->assertNotFound();
    }
}
