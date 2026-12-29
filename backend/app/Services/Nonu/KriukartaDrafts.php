<?php

namespace App\Services\Nonu;

use App\Jobs\GenerateKriukartaDraftJob;
use App\Jobs\RunKriukartaConceptJob;
use App\Models\KriukartaDraft;
use App\Models\User;
use App\Models\VideoProject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Draf episode Kriukarta: naskah dibuat per adegan, bisa diedit & disimpan satu per satu,
 * lalu digabung menjadi satu episode utuh untuk dirender.
 */
class KriukartaDrafts
{
    public function __construct(
        private KriukartaStudio $studio,
        private KriukartaConcept $concept,
        private NonuProjectManager $manager,
    ) {}

    /**
     * @param  array{title:string,concept:string,duration_sec:int,ratio:string,caption:string,title_mode:string,cast_ids:array<int,string>}  $input
     */
    public function create(User $user, array $input): KriukartaDraft
    {
        if ($this->studio->characters($user)->isEmpty() && (int) $this->studio->owner()?->id === (int) $user->id) {
            $this->studio->install();
        }
        $draft = KriukartaDraft::query()->create([
            'user_id' => $user->id,
            'title' => mb_substr(trim($input['title']), 0, 120),
            'concept' => mb_substr(trim($input['concept']), 0, 2000),
            'duration_sec' => (int) ($input['duration_sec'] ?? 30),
            'ratio' => $input['ratio'] ?? '16:9',
            'caption' => $input['caption'] ?? 'burned_and_srt',
            'title_mode' => $input['title_mode'] ?? 'hook',
            'cast_ids' => array_values(array_filter($input['cast_ids'] ?? [])),
            'scenes' => [],
            'status' => 'generating',
        ]);
        GenerateKriukartaDraftJob::dispatch($draft->id)->onQueue((string) config('animation.queue', 'animation'));

        return $draft;
    }

    /**
     * Dipanggil GenerateKriukartaDraftJob: buat naskah AI lalu simpan ke draf.
     */
    public function generate(KriukartaDraft $draft): void
    {
        $draft->update(['status' => 'generating', 'error' => null]);
        try {
            $user = User::query()->findOrFail($draft->user_id);
            $plan = $this->concept->generate($user, [
                'title' => $draft->title, 'concept' => $draft->concept, 'duration_sec' => $draft->duration_sec,
                'ratio' => $draft->ratio, 'caption' => $draft->caption, 'title_mode' => $draft->title_mode,
                'cast_ids' => $draft->cast_ids ?? [],
            ]);
            $draft->update([
                'logline' => $plan['logline'] ?? $draft->concept,
                'scenes' => $plan['scenes'] ?? [],
                'status' => 'ready', 'error' => null,
            ]);
        } catch (\Throwable $e) {
            $draft->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 240)]);
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function payload(KriukartaDraft $draft, bool $withScenes = true): array
    {
        $base = [
            'id' => $draft->id, 'title' => $draft->title, 'concept' => $draft->concept,
            'logline' => $draft->logline, 'duration_sec' => $draft->duration_sec, 'ratio' => $draft->ratio,
            'caption' => $draft->caption, 'title_mode' => $draft->title_mode,
            'status' => $draft->status, 'error' => $draft->error,
            'assembled_project_id' => $draft->assembled_project_id,
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ];
        if (! $withScenes) {
            return $base + ['scenes_count' => count((array) ($draft->scenes ?? []))];
        }
        $scenes = [];
        $total = 0.0;
        foreach (array_values((array) ($draft->scenes ?? [])) as $i => $scene) {
            $prepared = $this->concept->prepareScene((array) $scene, $draft->ratio, $i);
            $total += (float) ($prepared['duration_sec'] ?? 0);
            $scenes[] = $prepared;
        }

        return array_merge($base, ['scenes' => $scenes, 'duration_sec' => (int) round($total)]);
    }

    /** JSON alur siap pakai untuk arsip / integrasi Remotion–HyperFrames. @return array<string,mixed> */
    public function exportPayload(KriukartaDraft $draft): array
    {
        $data = $this->payload($draft, true);
        $scenes = [];
        foreach ($data['scenes'] as $i => $scene) {
            $sfx = [];
            foreach (($scene['details'] ?? []) as $detail) {
                $map = ['call_split' => 'dering', 'phone_buzz' => 'getar', 'eat' => 'gigit', 'pay' => 'koin'];
                $type = (string) ($detail['type'] ?? '');
                if (isset($map[$type])) {
                    $sfx[] = $map[$type];
                }
            }
            $scenes[] = [
                'index' => $i + 1, 'title' => $scene['title'] ?? 'Adegan '.($i + 1), 'setting' => $scene['setting'] ?? 'warung',
                'duration_sec' => $scene['duration_sec'] ?? 7.5, 'denah' => $scene['denah'] ?? '', 'action' => $scene['action'] ?? '',
                'props' => $scene['props'] ?? [], 'blocking' => $scene['blocking'] ?? [], 'cast' => $scene['cast'] ?? [],
                'lines' => $scene['lines'] ?? [], 'fx' => $scene['fx'] ?? '', 'details' => $scene['details'] ?? [],
                'layers' => $scene['layers'] ?? [], 'camera' => $scene['camera'] ?? 'lebar',
                'table' => (bool) ($scene['table'] ?? false), 'sfx' => array_values(array_unique($sfx)),
            ];
        }

        return [
            'format' => 'kriukarta-json-1', 'generated_at' => now()->toIso8601String(),
            'title' => $data['title'], 'concept' => $data['concept'], 'logline' => $data['logline'],
            'duration_sec' => $data['duration_sec'], 'ratio' => $data['ratio'], 'caption' => $data['caption'],
            'title_mode' => $data['title_mode'], 'renderer' => 'remotion', 'fallback_renderer' => 'hyperframes',
            'style' => (string) config('kriukarta.style'), 'slogan' => (string) config('kriukarta.slogan'),
            'scenes' => $scenes,
        ];
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function updateScene(KriukartaDraft $draft, int $index, array $data): KriukartaDraft
    {
        $scenes = array_values((array) ($draft->scenes ?? []));
        if (! isset($scenes[$index])) {
            throw ValidationException::withMessages(['scene' => 'Adegan tidak ditemukan.']);
        }
        $catalog = collect($this->studio->catalog());
        $byName = $catalog->keyBy('name');
        $speakable = $catalog->pluck('name')->reject(fn ($n) => $n === 'Kasbon')->values()->all();
        $scene = $scenes[$index];

        if (isset($data['title'])) {
            $title = trim((string) $data['title']);
            if ($title === '') {
                throw ValidationException::withMessages(['title' => 'Judul adegan tidak boleh kosong.']);
            }
            $scene['title'] = mb_substr($title, 0, 60);
        }
        if (isset($data['setting'])) {
            if (! in_array($data['setting'], ['warung', 'gang', 'halaman'], true)) {
                throw ValidationException::withMessages(['setting' => 'Latar tidak dikenal.']);
            }
            $scene['setting'] = $data['setting'];
        }
        if (isset($data['action'])) {
            $action = trim(preg_replace('/\s+/u', ' ', (string) $data['action']) ?? '');
            if (mb_strlen($action) < 4) {
                throw ValidationException::withMessages(['action' => 'Tulis aksi & detail visual adegan.']);
            }
            $scene['action'] = mb_substr($action, 0, 240);
        }
        if (isset($data['denah'])) {
            $scene['denah'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $data['denah']) ?? ''), 0, 180);
        }
        if (isset($data['props']) && is_array($data['props'])) {
            $props = [];
            foreach ($data['props'] as $prop) {
                $p = mb_strtolower(trim(preg_replace('/[^\pL\pN\s\-]/u', '', (string) $prop) ?? ''));
                if ($p !== '' && mb_strlen($p) <= 24 && ! in_array($p, $props, true)) {
                    $props[] = $p;
                }
            }
            $scene['props'] = array_slice($props, 0, 6);
        }
        if (isset($data['blocking']) && is_array($data['blocking'])) {
            $blocking = [];
            $seenBlk = [];
            foreach ($data['blocking'] as $blk) {
                if (! is_array($blk)) {
                    continue;
                }
                $bName = trim((string) ($blk['name'] ?? ''));
                $bPos = (string) ($blk['posisi'] ?? '');
                $bPose = (string) ($blk['pose'] ?? '');
                if ($bName === '' || isset($seenBlk[$bName]) || ! in_array($bPos, ['kiri', 'tengah', 'kanan'], true) || ! in_array($bPose, ['duduk', 'berdiri'], true)) {
                    continue;
                }
                $seenBlk[$bName] = true;
                $blocking[] = ['name' => $bName, 'posisi' => $bPos, 'pose' => $bPose];
            }
            $scene['blocking'] = array_values(array_filter($blocking, fn ($b) => in_array($b['name'], $catalog->pluck('name')->all(), true)));
        }
        if (isset($data['duration_sec'])) {
            $dur = (float) $data['duration_sec'];
            if ($dur < 4 || $dur > 20) {
                throw ValidationException::withMessages(['duration_sec' => 'Durasi adegan 4–20 detik.']);
            }
            $scene['duration_sec'] = round($dur, 1);
        }
        if (isset($data['fx'])) {
            $fx = strtoupper(trim((string) $data['fx']));
            $scene['fx'] = mb_substr(preg_replace('/[^\pL\pN!?\- ]/u', '', $fx) ?? '', 0, 16);
        }
        $cast = array_values(array_intersect(array_map('strval', (array) ($scene['cast'] ?? [])), $catalog->pluck('name')->all()));
        if (isset($data['lines']) && is_array($data['lines'])) {
            $lines = [];
            $budget = 14;
            foreach ($data['lines'] as $line) {
                if (! is_array($line) || count($lines) >= 3) {
                    continue;
                }
                $speaker = trim((string) ($line['speaker'] ?? ''));
                if (! in_array($speaker, $speakable, true)) {
                    throw ValidationException::withMessages(['lines' => 'Pembicara tidak valid: '.$speaker]);
                }
                $words = trim(preg_replace('/\s+/u', ' ', (string) ($line['words'] ?? '')) ?? '');
                $words = trim(str_replace(['"', '“', '”'], '', $words), ' .,;:-');
                if ($words === '') {
                    continue;
                }
                $parts = preg_split('/\s+/u', $words) ?: [];
                if (count($parts) > $budget) {
                    $words = implode(' ', array_slice($parts, 0, max(1, $budget)));
                    $budget = 0;
                } else {
                    $budget -= count($parts);
                }
                if ($budget <= 0 && count($lines) >= 1) {
                    break;
                }
                if (! preg_match('/[.!?…]$/u', $words)) {
                    $words .= '.';
                }
                $lines[] = ['speaker' => $speaker, 'words' => mb_substr($words, 0, 140)];
                if (! in_array($speaker, $cast, true)) {
                    $cast[] = $speaker;
                }
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['lines' => 'Minimal satu baris dialog yang valid.']);
            }
            $scene['lines'] = $lines;
        }
        if (isset($data['cast']) && is_array($data['cast'])) {
            $picked = array_values(array_intersect(array_map('strval', $data['cast']), $catalog->pluck('name')->all()));
            if ($picked !== []) {
                $cast = $picked;
            }
        }
        $speakerNames = array_column((array) ($scene['lines'] ?? []), 'speaker');
        $scene['cast'] = array_values(array_slice(array_unique(array_merge($speakerNames, $cast)), 0, 4));
        $scene = $this->concept->prepareScene($scene, $draft->ratio, $index);
        $scenes[$index] = $scene;
        $draft->update([
            'scenes' => $scenes,
            'duration_sec' => (int) round(array_sum(array_column($scenes, 'duration_sec'))),
            'status' => 'ready', 'error' => null,
        ]);

        return $draft->fresh();
    }

    /** Gabungkan seluruh adegan draf menjadi satu episode dan jadwalkan render. */
    public function assemble(KriukartaDraft $draft, ?string $idempotencyKey = null): VideoProject
    {
        $draft = $draft->fresh();
        $scenes = array_values((array) ($draft->scenes ?? []));
        if ($draft->status !== 'ready' || count($scenes) < 1) {
            throw ValidationException::withMessages(['draft' => 'Naskah belum siap atau belum memiliki adegan.']);
        }
        $key = 'kriukarta-draft-'.($idempotencyKey ?: Str::uuid());
        $existing = VideoProject::query()->where('user_id', $draft->user_id)->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }
        $prepared = [];
        $total = 0.0;
        foreach ($scenes as $i => $scene) {
            $s = $this->concept->prepareScene((array) $scene, $draft->ratio, $i);
            $prepared[] = $s;
            $total += (float) $s['duration_sec'];
        }
        $plan = [
            'title' => $draft->title, 'concept' => $draft->concept, 'logline' => $draft->logline ?: $draft->concept,
            'source' => 'draft-episode', 'style' => (string) config('kriukarta.style'), 'slogan' => (string) config('kriukarta.slogan'),
            'duration_sec' => (int) round($total), 'ratio' => $draft->ratio, 'scenes' => $prepared,
        ];
        $token = (string) Str::uuid();
        Cache::put('kriukarta:plan:'.$token, ['user_id' => $draft->user_id, 'input' => [], 'plan' => $plan], Carbon::now()->addMinutes(90));
        $placeholder = VideoProject::query()->create([
            'user_id' => $draft->user_id, 'title' => mb_substr($draft->title, 0, 120),
            'narrative_raw' => trim(($draft->logline ?: '')."\n\n".$draft->concept),
            'visual_style' => '2d_cartoon', 'status' => 'processing', 'stage' => 'storyboard', 'progress' => 1,
            'message' => 'Menggabungkan adegan draf menjadi satu episode…',
            'options' => ['ratio' => $draft->ratio, 'caption' => $draft->caption, 'title_mode' => $draft->title_mode, 'artwork' => ['images' => [], 'style' => '2d_cartoon']],
            'settings' => [], 'idempotency_key' => $key,
        ]);
        $input = [
            'title' => $draft->title, 'concept' => $draft->concept, 'duration_sec' => (int) round($total),
            'ratio' => $draft->ratio, 'caption' => $draft->caption, 'title_mode' => $draft->title_mode,
            'cast_ids' => $draft->cast_ids ?? [], 'plan_token' => $token, 'idempotency_key' => $key,
        ];
        RunKriukartaConceptJob::dispatch($placeholder->id, $draft->user_id, $input)->onQueue((string) config('animation.queue', 'animation'));
        $draft->update(['assembled_project_id' => $placeholder->id]);
        $placeholder->wasRecentlyCreated = true;

        return $placeholder;
    }
}
