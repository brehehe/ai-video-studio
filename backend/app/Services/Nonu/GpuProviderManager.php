<?php

namespace App\Services\Nonu;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GpuProviderManager
{
    public function hfSpaceStatus(): array
    {
        $id = (string) config('services.hf_space.id', 'Totiyono832/Toti');
        $token = (string) config('services.hf_space.token', '');
        $cached = Cache::get('worker:hf_space:status');
        if (is_array($cached) && (time() - (int) ($cached['checked_at'] ?? 0)) < 45) {
            return $cached;
        }
        $out = ['provider' => 'hf_space', 'configured' => true, 'id' => $id,
            'url' => 'https://huggingface.co/spaces/'.$id, 'available' => false,
            'state' => 'unknown', 'reason' => null, 'checked_at' => time()];
        try {
            $req = Http::timeout(8)->acceptJson();
            if ($token !== '') {
                $req = $req->withToken($token);
            }
            $res = $req->get('https://huggingface.co/api/spaces/'.$id);
            if (! $res->successful()) {
                $out['reason'] = 'HuggingFace API HTTP '.$res->status();
            } else {
                $data = $res->json();
                $stage = (string) ($data['runtime']['stage'] ?? 'UNKNOWN');
                $hw = $data['runtime']['hardware']['current'] ?? ($data['runtime']['hardware']['requested'] ?? null);
                $out['state'] = $stage;
                $out['hardware'] = $hw;
                $out['subdomain'] = $data['subdomain'] ?? null;
                if ($stage === 'RUNNING') {
                    $out['available'] = true;
                    $out['api_base'] = 'https://'.($data['subdomain'] ?? strtolower(str_replace('_', '-', explode('/', $id)[1])).'.hf.space');
                } elseif ($stage === 'NO_APP_FILE') {
                    $out['reason'] = 'Space belum memiliki app.py (status NO_APP_FILE). Unggah app.py worker ke Space.';
                } else {
                    $out['reason'] = 'Space belum siap (status '.$stage.').';
                }
            }
        } catch (\Throwable $e) {
            $out['reason'] = 'Gagal cek HuggingFace Space: '.mb_substr($e->getMessage(), 0, 160);
        }
        Cache::put('worker:hf_space:status', $out, 60);

        return $out;
    }

    public function colabStatus(): array
    {
        $enabled = (bool) config('services.worker.colab_enabled', true);
        $hb = Cache::get('worker:heartbeat:latest:colab');
        $online = is_array($hb) && (time() - (int) ($hb['at'] ?? 0)) <= 120;
        $out = ['provider' => 'colab', 'configured' => $enabled, 'available' => $enabled && $online,
            'state' => ! $enabled ? 'disabled' : ($online ? 'online' : 'waiting_worker'),
            'online' => $online, 'last_seen' => is_array($hb) ? ($hb['at'] ?? null) : null,
            'worker' => is_array($hb) ? ($hb['worker'] ?? null) : null,
            'quota_remaining' => is_array($hb) ? ($hb['quota_remaining'] ?? null) : null,
            'reason' => ! $enabled ? 'COLAB_WORKER_ENABLED=false.' : ($online ? null : 'Belum ada heartbeat worker Colab (jalankan notebook Colab).')];

        return $out;
    }

    public function kaggleStatus(): array
    {
        $a = app(KaggleMotion::class)->availability();
        $q = app(\App\Services\Animation\KaggleQuota::class)->state();

        return ['provider' => 'kaggle', 'configured' => (bool) $q['configured'] || config('animation.kaggle.enabled'),
            'available' => (bool) $a['available'], 'state' => $a['available'] ? 'ready' : 'unavailable',
            'reason' => $a['reason'], 'remaining_seconds' => $q['remaining_seconds'] ?? null,
            'in_cooldown' => $q['in_cooldown'] ?? false];
    }

    public function statuses(): array
    {
        $providers = [
            'kaggle' => $this->kaggleStatus(),
            'hf_space' => $this->hfSpaceStatus(),
            'colab' => $this->colabStatus(),
        ];
        $order = array_values(array_filter((array) config('services.worker.provider_order', ['kaggle', 'hf_space', 'colab']),
            fn ($p) => isset($providers[$p])));
        $selected = null;
        foreach ($order as $p) {
            if ($p === 'kaggle' ? $providers[$p]['available'] : ($p === 'hf_space' ? $providers[$p]['available'] : ($providers[$p]['configured']))) {
                $selected = $p;
                break;
            }
        }

        return ['order' => $order, 'selected' => $selected, 'providers' => $providers,
            'token_configured' => (string) config('services.worker.token') !== ''];
    }

    /** Provider eksternal (selain Kaggle) sesuai urutan; HF Space dipilih bila RUNNING, jika tidak Colab (jika diaktifkan). */
    public function externalProvider(): string
    {
        $order = array_values(array_filter((array) config('services.worker.provider_order', ['kaggle', 'hf_space', 'colab']),
            fn ($p) => in_array($p, ['hf_space', 'colab'], true)));
        $hf = $this->hfSpaceStatus();
        if (in_array('hf_space', $order, true) && $hf['available']) {
            return 'hf_space';
        }
        $colab = $this->colabStatus();
        if (in_array('colab', $order, true) && $colab['configured']) {
            return 'colab';
        }
        throw new RuntimeException('Tidak ada GPU worker eksternal yang siap: HF Space: '.($hf['reason'] ?? '-').'; Colab: '.($colab['reason'] ?? '-'));
    }
}
