<?php

namespace App\Services;

use App\Jobs\RenderStudioV7;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

final class StudioV7
{
    public const QUEUE = 'studio-v7';
    public const PROFILES = ['uji', 'draft', 'preview', 'final'];

    public function tool(string $path = 'bin/studio'): string
    {
        return base_path('tools/studio-v7/'.$path);
    }

    public function connection(): array
    {
        $name = config('queue.default');
        $options = config("queue.connections.$name");
        if (!in_array($options['driver'] ?? null, ['database', 'redis'], true)) {
            throw new RuntimeException('Gunakan queue database atau redis V6 yang sudah berfungsi. Mode sync ditolak.');
        }
        return $options;
    }

    public function directory(string $id): string
    {
        if (!Str::isUuid($id)) {
            throw new RuntimeException('ID render tidak valid.');
        }
        return storage_path('app/studio-v7/'.$id);
    }

    private function state(string $id, string $value): void
    {
        $path = $this->directory($id).'/state';
        if (file_put_contents($path.'.new', $value, LOCK_EX) === false || !rename($path.'.new', $path)) {
            throw new RuntimeException('Tidak dapat memperbarui status.');
        }
    }

    public function status(string $id): array
    {
        $base = $this->directory($id);
        if (!is_file($base.'/state')) {
            throw new RuntimeException('ID render tidak ditemukan.');
        }
        $state = trim(file_get_contents($base.'/state'));
        $path = $base.'/result/status.json';
        $data = is_file($path) ? json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR) : [];
        $data['status'] = $state === 'running' ? ($data['status'] ?? 'running') : $state;
        return $data;
    }

    /** Only pass paths selected by the application, never a path from request input. */
    public function submit(string $json, string $profile = 'preview', ?string $trustedWav = null): string
    {
        if (!in_array($profile, self::PROFILES, true) || strlen($json) > 65536) {
            throw new RuntimeException('Profil atau ukuran JSON tidak sesuai.');
        }
        $this->connection();
        $id = (string) Str::uuid();
        $dir = $this->directory($id);
        if (!mkdir($dir, 0750, true)) {
            throw new RuntimeException('Gagal membuat direktori render.');
        }
        try {
            if (file_put_contents($dir.'/story.json', $json) === false) {
                throw new RuntimeException('Tidak dapat menyimpan cerita.');
            }
            $validate = new Process([$this->tool(), 'validate', $dir.'/story.json'], base_path());
            $validate->setTimeout(15)->mustRun();
            if ($trustedWav !== null) {
                $real = realpath($trustedWav);
                $store = realpath(storage_path('app'));
                $demo = realpath($this->tool('contoh/nia.wav'));
                if (!$real || !$store || ($real !== $demo && !str_starts_with($real, $store.DIRECTORY_SEPARATOR))
                    || !is_file($real) || filesize($real) > 33554432 || !copy($real, $dir.'/voice.wav')) {
                    throw new RuntimeException('Pilih WAV lokal dari storage/app berukuran maksimal 32 MiB.');
                }
            }
            $this->state($id, 'queued');
            Bus::dispatch((new RenderStudioV7($id, $profile))->onQueue(self::QUEUE));
            return $id;
        } catch (\Throwable $e) {
            $this->markFailed($id);
            throw $e;
        }
    }

    public function run(string $id, string $profile): void
    {
        $dir = $this->directory($id);
        if (!in_array($profile, self::PROFILES, true) || $this->status($id)['status'] !== 'queued') {
            return;
        }
        $this->state($id, 'running');
        $command = [$this->tool(), 'render', $dir.'/story.json', '--profile', $profile,
            '--threads', '4', '--out', $dir.'/result'];
        if (is_file($dir.'/voice.wav')) {
            array_push($command, '--wav', $dir.'/voice.wav');
        }
        $process = new Process($command, base_path(), ['HOME' => $dir]);
        $process->setTimeout(6900);
        $process->mustRun();
        if (!is_file($dir.'/result/video.mp4') || $this->status($id)['status'] !== 'completed') {
            throw new RuntimeException('Video belum lolos pemeriksaan.');
        }
        $this->state($id, 'completed');
    }

    public function markFailed(string $id): void
    {
        $this->state($id, 'failed');
    }
}
