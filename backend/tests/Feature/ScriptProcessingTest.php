<?php

namespace Tests\Feature;

use App\Services\Kriukarta\CharacterResolver;
use App\Services\Kriukarta\Pronunciation;
use App\Services\Kriukarta\ScriptInput;
use App\Services\Kriukarta\ScriptSegmenter;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ScriptProcessingTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    public function test_input_requires_exactly_title_and_narrative(): void
    {
        $valid = ScriptInput::validate(['judul' => 'Payung Hemat', 'narasi' => 'Hujan turun di halte.']);
        $this->assertSame('Payung Hemat', $valid['judul']);
        foreach ([
            [['judul' => '', 'narasi' => 'x']],
            [['judul' => 'x', 'narasi' => '   ']],
            [['judul' => str_repeat('a', 101), 'narasi' => 'ok']],
            [['judul' => 'ok', 'narasi' => str_repeat('a', 6001)]],
            [['judul' => 'ok', 'narasi' => 'ok', 'extra' => 'no']],
            [['judul' => "ok\x01", 'narasi' => 'ok']],
        ] as [$bad]) {
            try {
                ScriptInput::validate($bad);
                $this->fail('Input invalid seharusnya ditolak');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_segmentation_covers_story_and_attributes_quotes(): void
    {
        $this->setUpKriukarta();
        $story = json_decode(file_get_contents(resource_path('kriukarta/cerita.json')), true);
        $seg = app(ScriptSegmenter::class)->segment($story['narasi']);
        $nonWs = fn (string $s) => preg_replace('/\s+/u', '', $s);
        $this->assertSame($nonWs($story['narasi']), $nonWs(implode('', array_column($seg, 'raw_text'))));
        $this->assertGreaterThan(10, count($seg));
        $previousEnd = 0;
        foreach ($seg as $s) {
            $this->assertGreaterThanOrEqual($previousEnd, $s['source_start']);
            $this->assertSame($s['source_start'] + strlen($s['raw_text']), $s['source_end']);
            $previousEnd = $s['source_end'];
        }
        $bangBon = array_values(array_filter($seg, fn ($s) => str_contains($s['display_text'], 'Uangnya habis')));
        $this->assertNotEmpty($bangBon);
        $this->assertSame('dialogue', $bangBon[0]['type']);
        $this->assertSame(6, $bangBon[0]['speaker']); // Bang Bon
        $nala = array_values(array_filter($seg, fn ($s) => str_contains($s['display_text'], 'Kemarin Bapak sendiri')));
        $this->assertNotEmpty($nala);
        $this->assertSame(1, $nala[0]['speaker']); // Nala Nalar
        $this->assertStringNotContainsString('“', $bangBon[0]['display_text']);
    }

    public function test_payung_story_keeps_rain_and_halte_and_attribution(): void
    {
        $this->setUpKriukarta();
        $story = json_decode(file_get_contents(resource_path('kriukarta/hujan.json')), true);
        $seg = app(ScriptSegmenter::class)->segment($story['narasi']);
        $texts = array_column($seg, 'display_text');
        $this->assertContains('Bu, kok bagian tengahnya bolong?', $texts);
        $this->assertContains('Biar tahu kapan hujannya berhenti!', $texts);
        $nala = array_values(array_filter($seg, fn ($s) => str_contains($s['display_text'], 'bagian tengahnya')));
        $bu = array_values(array_filter($seg, fn ($s) => str_contains($s['display_text'], 'kapan hujannya')));
        $this->assertSame(1, $nala[0]['speaker']);
        $this->assertSame(2, $bu[0]['speaker']);
        $this->assertSame([], app(CharacterResolver::class)->mentioned('Aku bayar kasbon kemarin sore.'));
        $this->assertContains(25, app(CharacterResolver::class)->mentioned('Kasbon langsung menggondol bungkus kerupuknya.'));
    }

    public function test_explicit_speaker_prefix_and_pronunciation_dictionary(): void
    {
        $this->setUpKriukarta();
        $seg = app(ScriptSegmenter::class)->segment('Nala: Kok begitu? Harga Rp2.000 dan Rp50.000, Pak RT. Nomor 020.');
        $this->assertSame('dialogue', $seg[0]['type']);
        $this->assertSame(1, $seg[0]['speaker']);
        $this->assertSame('Kok begitu?', $seg[0]['display_text']);
        $this->assertSame('dua ribu rupiah', Pronunciation::apply('Rp2.000'));
        $this->assertSame('lima puluh ribu rupiah', Pronunciation::apply('Rp50.000'));
        $this->assertSame('Pak er te', Pronunciation::apply('Pak RT'));
        $this->assertSame('nol dua nol', Pronunciation::apply('020'));
        $allSpoken = implode(' ', array_column($seg, 'spoken_text'));
        $this->assertStringContainsString('dua ribu rupiah', $allSpoken);
        $this->assertStringContainsString('lima puluh ribu rupiah', $allSpoken);
    }

    public function test_attribution_clauses_become_action_hints_instead_of_narration(): void
    {
        $this->setUpKriukarta();
        $story = json_decode(file_get_contents(resource_path('kriukarta/hujan.json')), true);
        $seg = app(ScriptSegmenter::class)->segment($story['narasi']);
        $this->assertCount(4, $seg);
        $texts = array_column($seg, 'display_text');
        $this->assertNotContains('Nala bertanya,', $texts);
        $this->assertNotContains('Bu Taktik tertawa,', $texts);
        $nala = $seg[2];
        $this->assertSame('dialogue', $nala['type']);
        $this->assertSame(1, $nala['speaker']);
        $this->assertSame('Nala bertanya,', $nala['action_hint']);
        $this->assertSame('Bu, kok bagian tengahnya bolong?', $nala['display_text']);
        $bu = $seg[3];
        $this->assertSame('dialogue', $bu['type']);
        $this->assertSame(2, $bu['speaker']);
        $this->assertSame('Bu Taktik tertawa,', $bu['action_hint']);
        $this->assertStringStartsWith('Biar tahu', $bu['display_text']);
        $this->assertSame(preg_replace('/\s+/u', '', $story['narasi']), preg_replace('/\s+/u', '', implode('', array_column($seg, 'raw_text'))));
    }

    public function test_long_segments_split_without_losing_text_or_offsets(): void
    {
        $this->setUpKriukarta();
        $long = str_repeat('Jebri berlari cepat sekali membawa banyak paket dan melewati gang sempit. ', 4);
        $seg = app(ScriptSegmenter::class)->segment(trim($long));
        $this->assertGreaterThan(1, count($seg));
        $this->assertSame(preg_replace('/\s+/u', '', trim($long)), preg_replace('/\s+/u', '', implode('', array_column($seg, 'raw_text'))));
        foreach ($seg as $s) {
            $this->assertGreaterThanOrEqual(0, $s['source_start']);
            $this->assertLessThanOrEqual(strlen(trim($long)), $s['source_end']);
        }
    }
}
