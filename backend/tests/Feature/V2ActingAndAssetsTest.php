<?php

namespace Tests\Feature;

use App\Models\KkExtension;
use App\Services\Kriukarta\ActingDirector;
use App\Services\Kriukarta\ExtensionDesigner;
use App\Services\Kriukarta\KriukartaPaths;
use App\Services\Kriukarta\LocalTts;
use App\Services\Kriukarta\ScriptSegmenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class V2ActingAndAssetsTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    private string $storyB = 'Hujan turun di halte. Bu Taktik membuka payung kecil. Nala bertanya, “Bu, kok bagian tengahnya bolong?” Bu Taktik tertawa, “Biar tahu kapan hujannya berhenti!”';

    private function segmentRows(string $text): array
    {
        $rows = [];
        foreach (app(ScriptSegmenter::class)->segment($text) as $i => $s) {
            $rows[] = [
                'seq' => $i, 'raw_text' => $s['raw_text'], 'display_text' => $s['display_text'],
                'spoken_text' => $s['spoken_text'], 'type' => $s['type'], 'speaker' => $s['speaker'],
                'action_hint' => $s['action_hint'] ?? null,
            ];
        }
        return $rows;
    }

    private function dummyShots(array $rows): array
    {
        return array_map(fn ($r) => [
            'nomor' => $r['seq'], 'pemeran' => [0], 'suara' => -1, 'lokasi' => 'warung', 'cahaya' => 'sore',
            'gerak' => 'berdiri', 'emosi' => 'mengantuk', 'benda' => 'aksesori/tas-pasar', 'efek' => 'tertawa',
            'kamera' => 'detail', 'teks' => $r['display_text'], 'segment_seq' => $r['seq'],
        ], $rows);
    }

    public function test_extension_designer_creates_consistent_umbrella_states_and_permen(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $designer = app(ExtensionDesigner::class);
        $res = $designer->prepare($team->id, $this->storyB.' Bungkus permen.');
        $this->assertContains('payung', $res['families']);
        $this->assertContains('permen', $res['families']);
        foreach (['closed', 'opening', 'open', 'open_hole', 'leaking', 'closing'] as $state) {
            $this->assertArrayHasKey($state, $res['states']['payung']);
            $path = KriukartaPaths::absolutePrivate($res['states']['payung'][$state]['path']);
            $this->assertFileExists($path);
            $this->assertGreaterThan(5000, filesize($path));
        }
        $this->assertArrayHasKey('cluster', $res['states']['permen']);
        $this->assertSame(7, KkExtension::query()->where('team_id', $team->id)->count());
        $checksums = KkExtension::query()->where('family', 'payung')->pluck('checksum')->all();
        $this->assertSame(count($checksums), count(array_unique($checksums)));
        $again = $designer->prepare($team->id, $this->storyB.' Bungkus permen.');
        $this->assertSame(array_keys($res['states']['payung']), array_keys($again['states']['payung']));
        $this->assertSame(7, KkExtension::query()->where('team_id', $team->id)->count());
    }

    public function test_acting_director_grounds_interaction_persistence_context_and_reaction(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $rows = $this->segmentRows($this->storyB);
        $ext = app(ExtensionDesigner::class)->prepare($team->id, $this->storyB);
        $directed = app(ActingDirector::class)->direct('Payung Hemat Bu Taktik', $this->storyB, $rows, $this->dummyShots($rows), $ext);
        $shots = $directed['shots'];
        $this->assertCount(4, $shots);
        $this->assertSame([2], $shots[0]['pemeran']);
        $this->assertSame('halte', $shots[0]['lokasi']);
        $this->assertSame('hujan', $shots[0]['cahaya']);
        $this->assertSame([2], $shots[1]['pemeran']);
        $this->assertSame('buka-payung', $shots[1]['gerak']);
        $this->assertSame(['closed', 'opening', 'leaking'], array_column($shots[1]['prop_states'], 'state'));
        // Dialog Nala: kedua karakter tampil, Nala menunjuk, Bu Taktik mendengarkan
        $this->assertSame([2, 1], $shots[2]['pemeran']);
        $this->assertSame(1, $shots[2]['suara']);
        $this->assertSame('curiga', $shots[2]['emosi']);
        $this->assertSame('menunjuk', $shots[2]['gerak']);
        $this->assertSame('detail', $shots[2]['kamera']);
        $this->assertSame('payung', $shots[2]['prop_family']);
        $this->assertSame('leaking', $shots[2]['prop_states'][0]['state']);
        $this->assertSame('senang', $shots[2]['actor_overrides'][2]['emotion']);
        $this->assertTrue($shots[2]['actor_overrides'][2]['react']);
        // Bu Taktik tertawa + dialog, Nala bereaksi, tail reaction 0.8 dtk
        $this->assertSame([2, 1], $shots[3]['pemeran']);
        $this->assertSame(2, $shots[3]['suara']);
        $this->assertSame('tertawa', $shots[3]['emosi']);
        $this->assertSame('curiga', $shots[3]['actor_overrides'][1]['emotion']);
        $this->assertSame('Payung Hemat Bu Taktik', 'Payung Hemat Bu Taktik');
        $this->assertSame(0.8, $shots[3]['tail_reaction']['duration_sec']);
        $this->assertSame(1, $shots[3]['tail_reaction']['listener_actor']);
        $this->assertSame('kesal', $shots[3]['tail_reaction']['listener_emotion']);
        // Properti acak dari Qwen dibuang; tidak ada tas saat cerita tentang payung
        foreach ($shots as $sh) {
            $this->assertStringNotContainsString('tas-pasar', (string) $sh['benda']);
            $this->assertNotSame('mengantuk', $sh['emosi']);
            $this->assertStringNotContainsString('ext/tas', (string) $sh['benda']);
        }
        $this->assertSame('kilau-1', $shots[3]['efek']);
        $this->assertEmpty($directed['report']['missing_assets']);
        $this->assertTrue($directed['report']['hole_known']);
    }

    public function test_acting_director_reports_missing_asset_without_random_substitution(): void
    {
        [$user, $team] = $this->setUpKriukarta();
        $text = 'Rapat malam ini di balai warga. Pak Wibowo berpesan di grup warga, “Rapat malam ini di balai warga. Mohon bawa usul masing-masing.” Cak Murdi datang sambil menyeret kursi. Pak Wibowo menatapnya. “Lho, usulnya mana?” Cak Murdi langsung duduk. “Usul saya, lain kali balainya dikasih kursi.” Mbah Slamet mengangguk dari atas tikar.';
        $rows = $this->segmentRows($text);
        $ext = app(ExtensionDesigner::class)->prepare($team->id, $text);
        $directed = app(ActingDirector::class)->direct('Rapat Tanpa Kursi', $text, $rows, $this->dummyShots($rows), $ext);
        $this->assertSame('balai-warga', $directed['report']['location']);
        $this->assertSame('malam', $directed['report']['weather']);
        $this->assertContains('tikar', $directed['report']['missing_assets']);
        foreach ($directed['shots'] as $sh) {
            $this->assertLessThanOrEqual(2, count($sh['pemeran']));
            $this->assertSame('malam', $sh['cahaya']);
            $this->assertNotSame('mengantuk', $sh['emosi']);
        }
        // Dialog Cak Murdi duduk -> pemeran Pak Wibowo + Cak Murdi
        $cakShots = array_values(array_filter($directed['shots'], fn ($s) => str_contains((string) $s['teks'], 'Usul saya')));
        $this->assertNotEmpty($cakShots);
        $this->assertContains(3, $cakShots[0]['pemeran']);
        $this->assertSame('duduk', $cakShots[0]['gerak']);
        $this->assertSame(3, $cakShots[0]['suara']);
    }

    public function test_local_tts_role_profile_changes_voice_output(): void
    {
        $this->setUpKriukarta();
        $dir = KriukartaPaths::cacheDir('test-voice');
        $a = $dir.'/a-'.uniqid().'.wav';
        $b = $dir.'/b-'.uniqid().'.wav';
        $tts = app(LocalTts::class);
        $r1 = $tts->synthesize('Halo semua, apa kabar?', 'local:nina', $a, ['pitch_semitones' => 3.8, 'speed' => 1.0]);
        $r2 = $tts->synthesize('Halo semua, apa kabar?', 'local:nina', $b, ['pitch_semitones' => 0.0, 'speed' => 0.95]);
        $this->assertFileExists($a);
        $this->assertFileExists($b);
        $this->assertNotSame(hash_file('sha1', $a), hash_file('sha1', $b));
        $this->assertNotSame(round($r1['duration_sec'], 3), round($r2['duration_sec'], 3));
        @unlink($a);
        @unlink($b);
    }
}
