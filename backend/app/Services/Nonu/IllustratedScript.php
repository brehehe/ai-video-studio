<?php

namespace App\Services\Nonu;

use Illuminate\Validation\ValidationException;

class IllustratedScript
{
    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['script' => $message]);
        }
    }

    public function parse(string $script): array
    {
        $meta = [];
        $cast = [];
        $story = [];
        $scenes = [];
        $section = 'header';
        $index = -1;
        $cursor = 0;
        $dialog = false;
        $field = '';
        foreach (preg_split('/\R/u', $script) as $raw) {
            $line = trim(str_replace(['**', '__', '\\', '：'], ['', '', '', ':'], $raw));
            $line = trim(preg_replace('/^(?:#+\s*|[-*•]\s+)/u', '', $line));
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:\d+[.)]\s*)?(Karakter|Characters?|Narasi(?: cerita)?|Story(?:board)?(?: dan dialog)?|Adegan)\s*:?\s*$/iu', $line, $m)) {
                $section = match (mb_strtolower($m[1])) {
                    'karakter','character','characters' => 'cast',
                    'narasi','narasi cerita','story' => 'story',
                    default => 'scenes'
                };

                continue;
            }
            if (preg_match('/^(?:scene|adegan)\s*(\d+)\b\s*[.:—–-]*\s*(.*)$/iu', $line, $m)) {
                $section = 'scenes';
                $dialog = false;
                $field = '';
                $index++;
                $this->check((int) $m[1] === $index + 1 && $index < 10, 'Nomor adegan harus berurutan dari 1. Maksimal 10 adegan.');
                $scenes[] = ['title' => $m[2] ?: 'Adegan '.($index + 1), 'lines' => [], 'visual' => '', 'ekspresi' => '', 'kamera' => '', 'sfx' => '', 'ending' => '', 'notes' => []];

                continue;
            }
            if ($section === 'header') {
                if (preg_match('/^(judul|genre|visual|gaya visual|durasi|rasio|jumlah|lokasi)\s*:\s*(.+)$/iu', $line, $m)) {
                    $key = mb_strtolower($m[1]);
                    $meta[$key === 'gaya visual' ? 'visual' : $key] = $m[2];
                } else {
                    $meta['judul'] ??= trim(preg_replace('/^[^\pL\pN]+/u', '', $line));
                }
            } elseif ($section === 'cast') {
                $parts = array_map('trim', explode('|', trim($line, '| ')));
                if (preg_match('/^(?:karakter|nama|character|[-: ]+)$/iu', $parts[0])) {
                    continue;
                }
                $this->check(count($parts) >= 2 && preg_match('/^(.+?)(?:\s*[,(\-]\s*(\d+)\s*(?:tahun|thn|th)?\s*\)?)?$/iu', $parts[0], $m) === 1, 'Gunakan baris tabel nama dan usia | penampilan | kepribadian dan suara.');
                $name = trim($m[1]);
                $key = mb_strtolower($name);
                $this->check(! isset($cast[$key]) && ! in_array($key, ['narator', 'narrator']) && preg_match("/^[\pL][\pL\pN .'-]{1,39}$/u", $name) === 1, 'Nama pemeran tidak valid atau berulang di baris '.$parts[0]);
                $age = isset($m[2]) ? (int) $m[2] : null;
                $this->check($age === null || ($age >= 1 && $age <= 120), "Usia $name tidak valid.");
                $traits = implode(', ', array_slice($parts, 2));
                $look = $parts[1];
                $gender = preg_match('/\b(istri|wanita|perempuan|gadis)\b/iu', $look) ? 'perempuan' : NonuVoiceMapper::detectGender($name, $look);
                $voice = NonuVoiceMapper::map($age, $gender, $name, $traits)['voice'];
                $cast[$key] = compact('name', 'age', 'gender', 'look', 'traits', 'voice');
            } elseif ($section === 'story') {
                $story[] = $line;
            } elseif ($index >= 0) {
                $scene = &$scenes[$index];
                if (preg_match('/^durasi\s*:?\s*(?:(\d+)\s*[-–—]\s*)?(\d+)\s*(?:detik|s|seconds?)?$/iu', $line, $m)) {
                    $start = $m[1] !== '' ? (int) $m[1] : $cursor;
                    $end = $m[1] !== '' ? (int) $m[2] : $cursor + (int) $m[2];
                    $this->check(! isset($scene['duration_sec']) && $start === $cursor && $end - $start >= 2 && $end - $start <= 20, 'Periksa rentang waktu adegan '.($index + 1).'. Setiap adegan harus berdurasi 2–20 detik tanpa jeda atau tumpang tindih.');
                    $scene['start'] = $start;
                    $scene['duration_sec'] = $end - $start;
                    $cursor = $end;

                    continue;
                } elseif (preg_match('/^(visual|ekspresi|kamera|camera|sound effects?|sfx|efek suara|ending|penutup|dialog|dialogue)\s*(?::\s*(.*))?$/iu', $line, $m)) {
                    $field = match (mb_strtolower($m[1])) {
                        'sound effect','sound effects','efek suara' => 'sfx','camera' => 'kamera','penutup' => 'ending','dialogue' => 'dialog',default => mb_strtolower($m[1])
                    };
                    $dialog = $field === 'dialog';
                    if (! $dialog) {
                        $scene[$field] = trim($scene[$field].' '.($m[2] ?? ''));
                    }
                    if (! $dialog || empty($m[2])) {
                        continue;
                    }
                    $line = $m[2];
                } elseif (! $dialog && $field !== '') {
                    $scene[$field] = trim($scene[$field].' '.$line);

                    continue;
                }
                if (preg_match('/^([^:]+):\s*(.*)$/u', $line, $m)) {
                    $key = mb_strtolower(trim($m[1]));
                    $speaker = in_array($key, ['narator', 'narrator']) ? 'Narator' : ($cast[$key]['name'] ?? null);
                    $this->check((bool) $speaker, 'Penutur belum terdaftar di tabel karakter. Periksa '.$m[1].'.');
                    $words = trim(preg_replace('/^[“"]|[”"]$/u', '', trim($m[2])));
                    $this->check($words !== '' && mb_strlen($words) <= 150, "Periksa panjang ucapan $speaker. Maksimal 150 karakter per baris.");
                    $scene['lines'][] = compact('speaker', 'words');
                    $dialog = true;
                } else {
                    $this->check(! preg_match('/^[“"]/u', $line), 'Cantumkan nama penutur sebelum setiap ucapan.');
                    $scene['notes'][] = ['after' => count($scene['lines']), 'text' => $line];
                }
                unset($scene);
            }
        }
        $this->check(count($cast) > 0 && count($cast) <= 4, 'Isi tabel dengan 1–4 karakter.');
        $this->check(count($scenes) > 0 && $cursor <= 120, 'Isi adegan dengan total waktu maksimal 120 detik.');
        foreach ($scenes as $i => $row) {
            $this->check(isset($row['duration_sec']) && count($row['lines']) >= 1 && count($row['lines']) <= 4, 'Adegan '.($i + 1).' membutuhkan durasi dan 1–4 baris dialog.');
        }
        if (isset($meta['durasi'])) {
            $this->check((int) $meta['durasi'] === $cursor, "Total waktu adegan $cursor detik berbeda dari durasi naskah.");
        }
        if (isset($meta['jumlah'])) {
            if (preg_match('/(\d+)\s*karakter/i', $meta['jumlah'], $m)) {
                $this->check(count($cast) === (int) $m[1], 'Jumlah karakter berbeda dari tabel.');
            }
            if (preg_match('/(\d+)\s*(?:scene|adegan)/i', $meta['jumlah'], $m)) {
                $this->check(count($scenes) === (int) $m[1], 'Jumlah adegan berbeda dari naskah.');
            }
        }
        $this->check(preg_match('/^(9:16|16:9|1:1)\b/', str_replace(' ', '', $meta['rasio'] ?? '9:16'), $m) === 1, 'Pilih rasio 9:16, 16:9 atau 1:1.');

        return ['title' => mb_substr($meta['judul'] ?? 'Cerita bergambar', 0, 120), 'ratio' => $m[1], 'duration' => $cursor, 'style' => $meta['visual'] ?? 'Sesuai gambar', 'genre' => $meta['genre'] ?? '', 'location' => $meta['lokasi'] ?? '', 'story' => implode("\n\n", $story), 'cast' => array_values($cast), 'scenes' => $scenes];
    }
}
