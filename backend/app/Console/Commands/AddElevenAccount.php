<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Nonu\ElevenSpeech;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('studio:eleven-add {--user= : Email pengguna studio}')]
#[Description('Hubungkan satu workspace ElevenLabs dengan input API key tersembunyi')]
class AddElevenAccount extends Command
{
    public function handle(ElevenSpeech $speech): int
    {
        $user = $this->option('user') ? User::where('email', $this->option('user'))->firstOrFail() : User::sole();
        $this->line('Buka https://elevenlabs.io/app/developers/api-keys');
        $this->line('Izin yang diperlukan untuk studio adalah User → Read, Voices → Read dan Text to Speech → Access.');
        $this->line('Tempel key lengkap saja. Terminal akan menyembunyikan input saat Anda menempelkan key.');
        $label = trim((string) $this->ask('Nama akun'));
        $key = trim((string) $this->secret('API key', false));
        if (! $label || mb_strlen($label) > 80 || ! preg_match('/^[a-zA-Z0-9_-]{16,256}$/D', $key)) {
            $this->error('Nama atau API key tidak valid.');

            return self::FAILURE;
        }
        try {
            $account = $speech->connect($user, $label, $key, 500, 10);
        } catch (\Throwable $e) {
            $this->error($e::class === \RuntimeException::class ? $e->getMessage() : 'Gagal menyimpan akun.');

            return self::FAILURE;
        }
        $this->info('Terhubung. Sisa kredit '.$account->remaining.'. Tersedia '.count($account->voices ?? []).' suara.');
        $this->line('Buka Naskah Bergambar → ElevenLabs dan dengarkan contoh untuk menguji izin sintesis. Contoh memakai kredit.');

        return self::SUCCESS;
    }
}
