<?php

namespace Tests\Feature;

use App\Services\Kriukarta\PlannerException;
use App\Services\Kriukarta\PlannerService;
use App\Services\Kriukarta\ScriptSegmenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\KriukartaTestHelpers;
use Tests\TestCase;

class PlannerTest extends TestCase
{
    use RefreshDatabase, KriukartaTestHelpers;

    private function segmentsFor(string $text): array
    {
        $rows = [];
        foreach (app(ScriptSegmenter::class)->segment($text) as $i => $s) {
            $rows[] = ['seq' => $i, 'raw_text' => $s['raw_text'], 'display_text' => $s['display_text'], 'spoken_text' => $s['spoken_text'], 'type' => $s['type'], 'speaker' => $s['speaker']];
        }
        return $rows;
    }

    private function validReply(int $count, int $offset = 0): array
    {
        $shots = [];
        for ($i = 0; $i < $count; $i++) {
            $shots[] = [
                'nomor' => $offset + $i, 'pemeran' => [2], 'suara' => -1, 'lokasi' => 'halte', 'cahaya' => 'sore',
                'gerak' => 'berdiri', 'emosi' => 'senang', 'benda' => $i === 1 ? 'aksesori/payung' : '', 'efek' => '', 'kamera' => 'mendekat',
            ];
        }
        return ['shots' => $shots];
    }

    public function test_ollama_planner_validates_and_enriches_shots_with_compact_prompt(): void
    {
        $this->setUpKriukarta();
        $segments = $this->segmentsFor('Hujan turun di halte. Bu Taktik membuka payung kecil.');
        $reply = $this->validReply(count($segments));
        Http::fake(['http://127.0.0.1:11434/api/chat' => Http::response(['model' => 'qwen3:4b', 'message' => ['content' => json_encode($reply)], 'total_duration' => 1000000, 'eval_count' => 50])]);
        $result = app(PlannerService::class)->plan('Payung Hemat Bu Taktik', $segments);
        $this->assertCount(2, $result['shots']);
        $this->assertSame('hujan', $result['shots'][0]['cahaya']);
        $this->assertSame('hujan', $result['shots'][1]['cahaya']);
        $this->assertSame('aksesori/payung-kecil', $result['shots'][1]['benda']);
        $this->assertSame(0, $result['shots'][0]['nomor']);
        Http::assertSent(function (Request $request) {
            $data = $request->data();
            $this->assertSame('qwen3:4b', $data['model']);
            $this->assertFalse($data['stream']);
            $this->assertFalse($data['think']);
            $this->assertIsArray($data['format']);
            $this->assertStringContainsString('/no_think', $data['messages'][0]['content']);
            $this->assertStringContainsString('/no_think', $data['messages'][1]['content']);
            $this->assertStringNotContainsString('"format"', $data['messages'][1]['content']);
            $this->assertLessThan(9000, strlen($data['messages'][0]['content'].$data['messages'][1]['content']));
            return true;
        });
    }

    public function test_planner_retries_once_with_error_code_after_invalid_response(): void
    {
        $this->setUpKriukarta();
        $segments = $this->segmentsFor('Hujan turun di halte. Bu Taktik membuka payung kecil.');
        $good = json_encode($this->validReply(2));
        $bad = json_encode(['shots' => []]);
        Http::fakeSequence('http://127.0.0.1:11434/api/chat')->push(['message' => ['content' => $bad]], 200)->push(['message' => ['content' => $good]], 200);
        $result = app(PlannerService::class)->plan('Payung Hemat Bu Taktik', $segments);
        $this->assertCount(2, $result['shots']);
        Http::assertSentCount(2);
        $requests = Http::recorded();
        $this->assertStringContainsString('SHOT_COUNT', $requests[1][0]->data()['messages'][0]['content']);
    }

    public function test_planner_fails_after_second_invalid_response_without_exporting_demo(): void
    {
        $this->setUpKriukarta();
        $segments = $this->segmentsFor('Hujan turun di halte.');
        Http::fake(['http://127.0.0.1:11434/api/chat' => Http::response(['message' => ['content' => '{"shots": [{"nomor": 99}]}']], 200)]);
        try {
            app(PlannerService::class)->plan('Judul', $segments);
            $this->fail('Seharusnya gagal');
        } catch (PlannerException $e) {
            $this->assertSame('PLANNER_INVALID', $e->errorCode);
        }
        Http::assertSentCount(2);
    }

    public function test_planner_handles_ollama_outage_and_invalid_json_retry(): void
    {
        $this->setUpKriukarta();
        $segments = $this->segmentsFor('Hujan turun di halte. Bu Taktik membuka payung kecil.');
        $good = json_encode($this->validReply(2));
        Http::fakeSequence('http://127.0.0.1:11434/api/chat')->push(['message' => ['content' => 'bukan json']], 200)->push(['message' => ['content' => $good]], 200);
        $result = app(PlannerService::class)->plan('Judul', $segments);
        $this->assertCount(2, $result['shots']);
        Http::assertSentCount(2);
    }

    public function test_fixture_planner_produces_shots_without_network(): void
    {
        $this->setUpKriukarta();
        config(['kriukarta.planner' => 'fixture']);
        Http::fake(['*' => Http::response([], 500)]);
        $segments = $this->segmentsFor('Hujan turun di halte. Bu Taktik membuka payung kecil.');
        $result = app(PlannerService::class)->plan('Judul', $segments);
        $this->assertCount(2, $result['shots']);
        $this->assertSame('fixture', $result['meta']['driver']);
        Http::assertNothingSent();
    }
}
