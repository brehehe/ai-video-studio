<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Jobs\ProduceStudioTask;
use App\Models\Character;
use App\Models\StudioTask;
use App\Models\VideoProject;
use App\Services\Nonu\NonuStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudioTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'kind' => 'nullable|in:character,illustration,storyboard']);
        $query = StudioTask::where('user_id', $request->user()->id);
        if ($request->boolean('images')) {
            $query->where('status', 'ready')->whereNotNull('path');
        }
        if (! empty($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }
        if (filled($filters['q'] ?? null)) {
            $query->whereLike('input->prompt', '%'.$filters['q'].'%');
        }

        return response()->json($query->orderByDesc('id')->simplePaginate(24));
    }

    public function image(Request $request, string $task): BinaryFileResponse
    {
        $image = StudioTask::imageFor($request->user(), $task);

        return response()->file(NonuStorage::abs($image->path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'kind' => 'required|in:character,illustration,storyboard',
            'prompt' => $request->input('kind') === 'storyboard' ? 'required_without:reference_id|nullable|string|max:5000' : 'required_without:file|nullable|string|max:5000',
            'style' => 'sometimes|in:paint,3d,anime,cinema',
            'shape' => 'sometimes|in:portrait,landscape,square',
            'seed' => 'nullable|integer|min:0|max:2147483647',
            'file' => 'prohibited_if:kind,storyboard|file|mimes:png,jpg,jpeg,webp|max:8192|dimensions:max_width=4096,max_height=4096',
            'reference_id' => 'nullable|uuid', 'parent_id' => 'nullable|uuid',
            'duration' => 'sometimes|integer|min:10|max:120',
            'theme' => 'nullable|string|max:120', 'instructions' => 'nullable|string|max:600',
            'revise' => 'nullable|integer|min:1|max:10', 'automatic' => 'sometimes|boolean', 'title' => 'nullable|string|max:120',
            'characters' => 'array|max:8', 'characters.*' => 'array:id,name,age,gender,description,voice_profile_id',
            'characters.*.id' => 'nullable|uuid', 'characters.*.name' => 'required|string|max:60',
            'characters.*.age' => 'nullable|integer|min:1|max:120', 'characters.*.gender' => 'nullable|string|max:25',
            'characters.*.voice_profile_id' => 'nullable|string|max:24', 'characters.*.description' => 'nullable|string|max:500',
            'visual_style' => 'sometimes|in:3d_cartoon,human_realistic', 'ratio' => 'sometimes|in:9:16,16:9,1:1',
            'resolution' => 'sometimes|in:hd,fullhd',
            'music_mode' => 'sometimes|in:komedi,soft,misteri', 'sfx' => 'sometimes|boolean',
            'caption' => 'sometimes|in:burned_and_srt,srt_only,none', 'bgm' => 'sometimes|boolean',
            'narrator_voice' => 'nullable|string|max:20', 'title_mode' => 'sometimes|in:hook,none',
            'intro_text' => 'nullable|string|max:240', 'outro_text' => 'nullable|string|max:240',
        ]);
        if (! empty($data['parent_id'])) {
            VideoProject::where('user_id', $user->id)->findOrFail($data['parent_id']);
        }
        if (! empty($data['reference_id'])) {
            $source = StudioTask::imageFor($user, $data['reference_id']);
            if ($data['kind'] === 'storyboard' && blank($data['prompt'] ?? null)) {
                $context = $source->result['vision']['description'] ?? $source->input['prompt'] ?? '';
                if (blank($context) || $context === 'Referensi unggahan') {
                    throw ValidationException::withMessages(['prompt' => 'Tambahkan deskripsi karena gambar belum berhasil dianalisis.']);
                }
                $data['prompt'] = 'Susun cerita pendek berdasarkan ilustrasi ini. '.mb_substr($context, 0, 1200);
            }
        }
        foreach ($data['characters'] ?? [] as $i => $row) {
            if (! empty($row['id'])) {
                $c = Character::where(fn ($q) => $q->where('user_id', $user->id)->orWhere(fn ($s) => $s->whereNull('user_id')->where('is_saved', true)))->findOrFail($row['id']);
                $data['characters'][$i] = $c->only(['id', 'name', 'age', 'gender', 'description', 'voice_profile_id']) + ['profile' => $c->appearance['profile'] ?? null];
            }
        }
        $upload = $request->file('file');
        unset($data['file']);
        $data['upload'] = (bool) $upload;
        $data['prompt'] ??= 'Referensi unggahan';
        $data['seed'] ??= random_int(1, 2147483647);
        $data += ['duration' => 30, 'style' => '3d', 'shape' => 'portrait', 'characters' => []];
        $task = new StudioTask(['user_id' => $user->id, 'kind' => $data['kind'], 'input' => $data, 'status' => 'queued']);
        if ($upload) {
            $path = $upload->store('nonu/assets/'.$user->id, NonuStorage::disk());
            abort_unless($path, 503, 'Unggahan gagal disimpan.');
            $task->path = $path;
        }
        $task->save();
        ProduceStudioTask::dispatch($task->id)->onQueue(config('animation.queue'));

        return response()->json(['data' => $task], 202);
    }
}
