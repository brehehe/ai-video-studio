<?php

namespace Tests\Feature;

use App\Models\KkProject;
use App\Models\KkRevision;
use App\Services\Kriukarta\KriukartaPaths;
use App\Services\Kriukarta\SubtitleBuilder;
use App\Services\Kriukarta\TimelineCompiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class TimelineSubtitleTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    public function test_subtitle_cards_are_two_lines_and_srt_monotonic(): void
    {
        $builder = app(SubtitleBuilder::class);
        $words = $builder->words('Nala bertanya, “Bu, kok bagian tengahnya bolong?”', 0.5, 2.4, null);
        $this->assertNotEmpty($words);
        $prev = 0.5;
        foreach ($words as $w) {
            $this->assertGreaterThanOrEqual($prev - 0.001, $w['start']);
            $this->assertGreaterThan($w['start'], $w['end']);
            $prev = $w['start'];
        }
        $cards = $builder->cards(0, $words, 0.5, 2.9);
        $this->assertNotEmpty($cards);
        $last = 0;
        foreach ($cards as $card) {
            $this->assertLessThanOrEqual(2, count($card['lines']));
            $this->assertGreaterThanOrEqual($last, $card['start']);
            $this->assertGreaterThan($card['start'], $card['end']);
            $last = $card['end'];
        }
        $srt = $builder->srt($cards);
        $this->assertStringContainsString('-->', $srt);
        $this->assertMatchesRegularExpression('/\d{2}:\d{2}:\d{2},\d{3} --> \d{2}:\d{2}:\d{2},\d{3}/', $srt);
    }

    public function test_timeline_compiler_builds_contiguous_frames_and_assets(): void
    {
        [$user, $team, $catalog] = $this->setUpKriukarta();
        $project = KkProject::query()->create(['team_id' => $team->id, 'owner_id' => $user->id, 'title' => 'Rapat Tanpa Kursi']);
        $revision = KkRevision::query()->create([
            'team_id' => $team->id, 'project_id' => $project->id, 'revision_no' => 1,
            'title' => 'Rapat Tanpa Kursi', 'narrative' => 'Rapat malam ini di balai warga.', 'profile' => [],
            'cast_version' => 1, 'catalog_id' => $catalog->id, 'manifest_hash' => $catalog->manifest_hash,
            'hash_input' => hash('sha256', 'timeline-test'), 'status' => 'timing', 'progress' => 73, 'idempotency_key' => 'timeline-'.uniqid(),
        ]);
        $relDir = 'cache/test-timeline';
        $absDir = KriukartaPaths::cacheDir('test-timeline');
        $segs = [];
        $texts = ['Rapat malam ini di balai warga.', 'Pak Wibowo berpesan di grup warga.'];
        foreach ($texts as $i => $text) {
            $wavRel = $relDir.'/seg-'.$i.'.wav';
            $wavAbs = KriukartaPaths::absolutePrivate($wavRel);
            $this->makeWav48k($wavAbs, 24000, 220);
            file_put_contents($absDir.'/seg-'.$i.'.json', json_encode(['duration_sec' => 0.5, 'samples' => 24000, 'alignment' => null]));
            $segs[] = [
                'id' => 'seg-'.$i, 'seq' => $i, 'speaker' => $i === 1 ? 4 : -1, 'display_text' => $text, 'spoken_text' => $text,
                'audio_path' => $wavRel, 'cache_hit' => false, 'cost_estimate' => 0, 'cost_actual' => 0, 'voice_snapshot' => [],
            ];
        }
        $shots = [
            ['seq' => 0, 'nomor' => 0, 'pemeran' => [4], 'suara' => -1, 'lokasi' => 'balai-warga', 'cahaya' => 'malam', 'gerak' => 'berdiri', 'emosi' => 'normal', 'benda' => '', 'efek' => '', 'kamera' => 'mendekat', 'teks' => $texts[0]],
            ['seq' => 1, 'nomor' => 1, 'pemeran' => [4, 3], 'suara' => 4, 'lokasi' => 'balai-warga', 'cahaya' => 'malam', 'gerak' => 'duduk', 'emosi' => 'senang', 'benda' => 'perabot/kursi-kayu', 'efek' => 'tanya', 'kamera' => 'diam', 'teks' => $texts[1]],
        ];
        $voices = [0 => ['role_slug' => 'narator', 'voice_name' => 'Narator'], 1 => ['role_slug' => 'pak-wibowo', 'voice_name' => 'Pak Wibowo']];
        $timeline = app(TimelineCompiler::class)->compile($revision, $segs, $shots, $voices);
        $this->assertSame(24, $timeline['fps']);
        $this->assertSame(48000, $timeline['sample_rate']);
        $this->assertSame(720, $timeline['width']);
        $this->assertSame(1280, $timeline['height']);
        $this->assertGreaterThan(0, $timeline['frames']);
        $this->assertCount(2, $timeline['shots']);
        $this->assertSame(0, $timeline['shots'][0]['start_frame']);
        $this->assertSame($timeline['frames'], $timeline['shots'][1]['end_frame_exclusive']);
        $this->assertSame($timeline['shots'][0]['end_frame_exclusive'], $timeline['shots'][1]['start_frame']);
        foreach ($timeline['shots'] as $shot) {
            $this->assertGreaterThan($shot['start_frame'], $shot['end_frame_exclusive']);
            $this->assertSame('04_Latar/malam/balai-warga.jpg', $shot['plate']['background_file']);
        }
        $this->assertCount(2, $timeline['shots'][1]['actors']);
        $this->assertSame('tiga-kanan', $timeline['shots'][1]['actors'][0]['view']);
        $this->assertSame('tiga-kiri', $timeline['shots'][1]['actors'][1]['view']);
        $this->assertSame('perabot/kursi-kayu', $timeline['shots'][1]['props'][0]['asset']);
        $this->assertSame('malam', $timeline['shots'][1]['plate']['weather']);
        $this->assertNotEmpty($timeline['audio']['music']['tracks']);
        $this->assertNotEmpty($timeline['audio']['sfx']);
        $this->assertNotEmpty($timeline['cues']);
        $last = 0.0;
        foreach ($timeline['cues'] as $cue) {
            $this->assertGreaterThanOrEqual($last - 0.001, $cue['start']);
            $this->assertGreaterThan($cue['start'], $cue['end']);
            $this->assertLessThanOrEqual(2, count($cue['lines']));
            $last = $cue['end'];
        }
        $this->assertSame($timeline['frames'] * 2000, $timeline['total_samples']);
        $this->assertSame('ceria', $timeline['audio']['music']['mood']);
    }
}
