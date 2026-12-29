<?php

namespace Tests\Feature;

use App\Models\KkArtifact;
use App\Models\KkRevision;
use App\Services\Kriukarta\AudioTools;
use App\Services\Kriukarta\KriukartaPaths;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class LocalPipelineTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    public function test_full_local_pipeline_renders_real_mp4_without_paid_credits(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        config([
            'kriukarta.planner' => 'fixture',
            'kriukarta.tts.live' => false,
            'kriukarta.tts.local_fallback' => true,
            'kriukarta.width' => 1080,
            'kriukarta.height' => 1920,
            'kriukarta.fps' => 24,
        ]);
        app(\App\Services\Kriukarta\KriukartaSettings::class)->set('local_fallback_enabled', true);
        $payload = ['judul' => 'Uji Lokal Dua Adegan', 'narasi' => 'Hujan turun di halte. Bu Taktik tersenyum.'];
        $res = $this->postJson('/studio/kriukarta/episodes', $payload, ['Idempotency-Key' => 'local-e2e-'.uniqid()]);
        $res->assertStatus(202);
        $revision = KkRevision::query()->findOrFail($res->json('revision_id'));
        $this->assertSame('ready', $revision->status, 'status='.$revision->status.' err='.$revision->error_code.' '.$revision->error_message);
        $this->assertSame(100, $revision->progress);
        $this->assertSame(2, $revision->segments()->count());
        $this->assertSame(2, $revision->shots()->count());
        $this->assertSame(0, \App\Models\KkReservation::query()->count(), 'mode lokal tidak membuat reservasi kredit');

        $video = KkArtifact::query()->where('revision_id', $revision->id)->where('kind', 'video')->firstOrFail();
        $clean = KkArtifact::query()->where('revision_id', $revision->id)->where('kind', 'video_clean')->firstOrFail();
        $abs = KriukartaPaths::absolutePrivate($video->private_path);
        $this->assertFileExists($abs);
        $this->assertGreaterThan(10000, filesize($abs));
        $probe = AudioTools::probe($abs);
        $v = collect($probe['streams'])->firstWhere('codec_type', 'video');
        $a = collect($probe['streams'])->firstWhere('codec_type', 'audio');
        $this->assertSame('h264', $v['codec_name']);
        $this->assertSame(1080, (int) $v['width']);
        $this->assertSame(1920, (int) $v['height']);
        $this->assertSame('aac', $a['codec_name']);
        $this->assertSame(48000, (int) $a['sample_rate']);
        $qc = KkArtifact::query()->where('revision_id', $revision->id)->where('kind', 'qc')->firstOrFail();
        $qcData = json_decode(file_get_contents(KriukartaPaths::absolutePrivate($qc->private_path)), true);
        $this->assertTrue($qcData['ok']);
        foreach (['visual_ground_contact', 'visual_prop_attachment', 'visual_prop_consistency', 'visual_emotion_context', 'subtitle_qc'] as $vc) {
            $this->assertTrue($qcData['checks'][$vc]['ok'], $vc);
        }
        $this->assertSame(1080, (int) $qcData['width']);
        $this->assertSame(1920, (int) $qcData['height']);
        $this->assertSame(2, count(glob(KriukartaPaths::artifactDir($team->id, $revision->project_id, $revision->id).'/shot-*.jpg')));
        foreach (['video', 'video_clean', 'poster', 'srt', 'narration', 'mix', 'timeline', 'storyboard', 'qc', 'report'] as $kind) {
            $this->assertNotNull(KkArtifact::query()->where('revision_id', $revision->id)->where('kind', $kind)->first(), 'artifact hilang: '.$kind);
        }
        $this->artisan('kriukarta:verify', ['revision' => $revision->id])->assertExitCode(0);
        $this->get('/studio/kriukarta/episodes/'.$revision->project_id)->assertOk();
    }
}
