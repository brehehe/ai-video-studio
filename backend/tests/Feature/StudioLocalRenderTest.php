<?php

namespace Tests\Feature;

use App\Models\AnimationProject;
use App\Models\User;
use App\Services\Animation\AnimationStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudioLocalRenderTest extends TestCase
{
    use RefreshDatabase;

    public static function examples(): array
    {
        return [
            'termos' => ['Nenek membawa termos ungu di halaman', 15, 'halaman', 'botol', 'canvas2d'],
            'memancing' => ['Kakek Memancing di Kolam Susu', 30, 'kebun', 'cookie', 'canvas2d'],
            'mencari' => ['Sari mencari kucing di kebun', 15, 'kebun', 'cat', 'canvas2d'],
            'tamu' => ['Bel Pintu Misterius', 30, 'gang', 'bel', 'canvas2d', ['actor_voices' => ['ibu' => 'F2', 'raka' => 'F4'], 'narrator_voice' => 'F5']],
            'belpendek' => ['Bel Pintu Misterius', 15, 'gang', 'bel', 'canvas2d'],
            'uangpendek' => ['Ayah Menanam Uang', 15, 'kebun', 'uang', 'canvas2d'],
            'beraspendek' => ['Ibu Menggoreng Beras', 15, 'dapur', 'beras', 'canvas2d'],
            'sambal' => ['Ibu Menanam Cabai', 30, 'halaman', 'tunas', 'canvas2d'],
            'tunggal' => ['Ayah Menanam Uang', 15, 'kebun', 'uang', 'canvas2d', ['narration' => 'single', 'narrator_voice' => 'F5', 'background' => 'soft']],
            'koin' => ['Ayah Menanam Uang', 30, 'kebun', 'uang', 'canvas2d'],
            'cabai' => ['Ibu menanam sayur di halaman rumah, kemudian Bapak datang membawa terasi dan ingin menanamnya supaya bisa langsung panen sambal.', 15, 'halaman', 'tunas', 'canvas2d'],
            'panjang' => ['Ibu menanam cabai', 60, 'halaman', 'tunas', 'canvas2d'],
            'nasi' => ['Ibu Menggoreng Beras', 30, 'dapur', 'beras', 'canvas2d'],
            'cerita' => ['Komedi Raka dan Sari berebut buku di kelas. Ternyata buku itu kosong. Tanpa narator.', 30, 'kelas', 'buku', 'canvas2d'],
            'ayah' => ['Ayah Menanam Uang', 30, 'kebun', 'uang'],
            'ibu' => ['Ibu Menggoreng Beras', 30, 'dapur', 'beras'],
            'kuah' => ['Dika minta sedikit kuah bakso pada Bang Udin. “Bang, itu kuah apa obat mata?”', 15, 'gang', 'tetes'],
            'sepatu' => ['Raka lupa sepatu olahraga di lapangan dan hanya membawa tali sepatu di tas, Bu Guru terkejut.', 15, 'lapangan', 'tali'],
            'pohon' => ['Buat video edukasi 20 detik tentang mengapa bayangan pohon berubah arah dari pagi ke sore, dengan satu narator Indonesia dan demonstrasi di halaman rumah.', 20, 'halaman', 'pohon'],
            'buku' => ['Komedi Raka dan Sari berebut buku di kelas. Ternyata buku itu kosong. Tanpa narator.', 30, 'kelas', 'buku'],
        ];
    }

    #[DataProvider('examples')]
    public function test_authenticated_render(string $idea, int $seconds, string $location, string $object, string $engine = 'blender3d', array $audio = []): void
    {
        if (getenv('STUDIO_RENDER_TEST') !== '1') {
            $this->markTestSkipped('Render CPU opsional di lingkungan pengujian privat.');
        }
        $this->assertSame('testing', app()->environment());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['cache.stores.redis' => ['driver' => 'array'], 'queue.default' => 'sync', 'animation.kaggle.enabled' => false]);
        $user = User::factory()->create();
        $response = $this->actingAs($user)->postJson('/studio/projects', ['prompt' => $idea, 'options' => ['duration_seconds' => $seconds, 'seed' => 62, 'fps' => 30, 'quality' => 'final', 'visual_engine' => $engine, ...$audio]]);
        $response->assertCreated();
        $project = AnimationProject::findOrFail($response->json('data.id'));
        $path = AnimationStorage::jobAbs($project->id, $project->active_job_id);
        fwrite(STDERR, $path."\n");
        $this->assertSame('ready', $project->status, $project->message);
        $plan = $project->activeRevision->plan;
        $this->assertSame($engine, $plan['options']['visual_engine']);
        if (isset($audio['actor_voices'])) {
            $report = json_decode(file_get_contents($path.'/mix_report.json'), true);
            $this->assertSame('misteri', $report['buses']['music']['mode']);
            $this->assertSame(['motor', 'bel', 'langkah', 'buka_pintu', 'tutup_pintu', 'bel', 'buka_pintu'], array_column($report['sfx_cues'], 'sound'));
            foreach ($report['speech_schedule'] as $line) {
                $this->assertSame('Supertonic 3 '.($audio['actor_voices'][$line['speaker']] ?? $audio['narrator_voice']), $line['model']);
            }
        } elseif ($audio) {
            $report = json_decode(file_get_contents($path.'/mix_report.json'), true);
            $this->assertSame($audio['background'], $report['buses']['music']['mode']);
            $this->assertSame(['narrator'], array_unique(array_column($report['speech_schedule'], 'speaker')));
            $this->assertSame($audio['narrator_voice'], $plan['narrator']['voice']);
        }
        $this->assertFileExists($path.'/cover.png');
        $this->assertSame('ollama_local', $plan['planner']['mode']);
        $this->assertSame($location, $plan['shots'][0]['set']);
        if (isset($plan['illustration']['items'][0]['recipe'])) {
            $this->assertSame($object, $plan['illustration']['items'][0]['recipe']['bentuk']);
        } elseif (isset($plan['illustration'])) {
            $this->assertContains($object, array_column($plan['illustration']['items'], 'icon'));
        } else {
            $this->assertContains($object, array_merge(...array_column($plan['shots'], 'props')));
        }
        $this->assertSame($seconds * 30, $project->settings['verified']['frames']);
        $export = $project->exports()->where('kind', 'mp4')->firstOrFail();
        $this->get("/studio/projects/{$project->id}/exports/{$export->id}")->assertOk();
    }
}
