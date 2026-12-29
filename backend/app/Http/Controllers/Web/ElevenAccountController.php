<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ElevenAccount;
use App\Services\Nonu\ElevenSpeech;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ElevenAccountController extends Controller
{
    public function __construct(private ElevenSpeech $speech) {}

    private function owned(Request $request, int $account): ElevenAccount
    {
        return ElevenAccount::where('user_id', $request->user()->id)->findOrFail($account);
    }

    private function call(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            $message = $e::class === RuntimeException::class ? $e->getMessage() : 'Gagal memproses permintaan ElevenLabs.';
            throw ValidationException::withMessages(['eleven' => $message]);
        }
    }

    public function index(Request $request)
    {
        return response()->json(['data' => $this->speech->accounts($request->user()->id)])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        abort_unless($request->isSecure() || in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true), 403, 'Gunakan HTTPS atau akses lokal untuk menyimpan key.');
        $key = $request->input('api_key');
        $request->json()->remove('api_key');
        $request->request->remove('api_key');
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_-]{16,256}$/D', $key)) {
            throw ValidationException::withMessages(['api_key' => 'Format API key tidak valid.']);
        }
        $data = $request->validate(['label' => 'required|string|max:80', 'priority' => 'required|integer|min:1|max:999', 'reserve' => 'required|integer|min:0|max:10000000']);
        $this->call(fn () => $this->speech->connect($request->user(), $data['label'], $key, $data['reserve'], $data['priority']));

        return $this->index($request);
    }

    public function update(Request $request, int $account)
    {
        $a = $this->owned($request, $account);
        $data = $request->validate(['enabled' => 'sometimes|boolean', 'priority' => 'sometimes|integer|min:1|max:999', 'reserve' => 'sometimes|integer|min:0|max:10000000']);
        $a->forceFill($data)->save();

        return $this->index($request);
    }

    public function refresh(Request $request, int $account)
    {
        $this->call(fn () => $this->speech->refresh($this->owned($request, $account), true));

        return $this->index($request);
    }

    public function destroy(Request $request, int $account)
    {
        $this->owned($request, $account)->delete();

        return $this->index($request);
    }

    public function preview(Request $request)
    {
        $data = $request->validate(['voice' => 'required|string|alpha_dash:ascii|max:100', 'model' => 'required|in:eleven_v3,eleven_multilingual_v2', 'text' => 'required|string|max:150']);
        $sample = $this->call(fn () => $this->speech->generate($request->user()->id, $data['voice'], $data['model'], $data['text']));

        return response()->json(['data' => 'data:audio/mpeg;base64,'.base64_encode($sample)])->header('Cache-Control','no-store');
    }
}
