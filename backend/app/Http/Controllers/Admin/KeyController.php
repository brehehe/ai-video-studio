<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KkEvent;
use App\Models\KkKey;
use App\Models\KkPool;
use App\Models\KkSnapshot;
use App\Services\Kriukarta\BudgetLedger;
use App\Services\Kriukarta\ElevenLabsException;
use App\Services\Kriukarta\KeyManager;
use App\Services\Kriukarta\KriukartaSettings;
use App\Support\KriukartaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class KeyController extends Controller
{
    public function __construct(private readonly KeyManager $keys, private readonly KriukartaSettings $settings) {}

    private function admin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function payload(KkKey $key): array
    {
        $key->loadMissing('pool');
        $available = null;
        if ($key->pool_id) {
            try {
                $available = app(BudgetLedger::class)->availability($key);
            } catch (\Throwable) {
            }
        }

        return [
            'id' => $key->id,
            'label' => $key->label,
            'masked_suffix' => $key->masked_suffix,
            'purpose' => $key->purpose,
            'environment' => $key->environment,
            'priority' => $key->priority,
            'enabled' => $key->enabled,
            'status' => $key->status,
            'problem' => $key->problem,
            'pool_id' => $key->pool_id,
            'workspace' => $key->pool?->provider_workspace_id,
            'service_account_user_id' => $key->service_account_user_id,
            'provider_key_id' => $key->provider_key_id,
            'own_limit' => $key->own_limit,
            'own_used' => $key->own_used,
            'internal_cap' => $key->internal_cap,
            'sync_at' => $key->sync_at?->toIso8601String(),
            'expires_at' => $key->expires_at?->toIso8601String(),
            'cooldown_until' => $key->cooldown_until?->toIso8601String(),
            'allowed_permissions' => $key->allowed_permissions ?? [],
            'capabilities' => $key->capabilities ?? [],
            'availability' => $available,
            'created_at' => $key->created_at?->toIso8601String(),
            'updated_at' => $key->updated_at?->toIso8601String(),
        ];
    }

    public function index(Request $request): Response
    {
        $this->admin($request);
        $teamId = KriukartaContext::teamId();
        $keys = KkKey::query()->where('team_id', $teamId)->with('pool')->orderBy('priority')->orderBy('created_at')->get();
        $audits = KkEvent::query()->where('team_id', $teamId)->where('stage', 'like', 'admin.%')
            ->orderByDesc('created_at')->limit(60)->get()->map(fn ($e) => [
                'id' => $e->id, 'stage' => $e->stage, 'fields' => $e->safe_fields, 'created_at' => $e->created_at?->toIso8601String(),
            ])->all();
        $pools = KkPool::query()->where('team_id', $teamId)->get()->map(fn ($p) => [
            'id' => $p->id, 'workspace' => $p->provider_workspace_id, 'tier' => $p->tier,
            'plan_limit' => $p->plan_limit, 'plan_used' => $p->plan_used, 'sync_at' => $p->sync_at?->toIso8601String(),
            'status' => $p->status, 'unit' => $p->unit, 'reset_at' => $p->reset_at?->toIso8601String(),
        ])->all();

        return Inertia::render('Kriukarta/Admin/Keys', [
            'keys' => $keys->map(fn (KkKey $k) => $this->payload($k))->all(),
            'audits' => $audits,
            'pools' => $pools,
            'ttsLiveEnv' => (bool) config('kriukarta.tts.live'),
            'ttsLiveRequested' => $this->settings->ttsLiveRequested(),
            'localFallback' => $this->settings->localFallbackEnabled(),
        ]);
    }

    private function validateKeyInput(Request $request, bool $withToken = true): array
    {
        $rules = [
            'label' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9 _.\-]+$/'],
            'environment' => ['sometimes', 'string', 'in:production,staging,test'],
            'purpose' => ['sometimes', 'string', 'max:80'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'internal_cap' => ['nullable', 'numeric', 'min:1'],
            'enabled' => ['sometimes', 'boolean'],
            'service_account_user_id' => ['nullable', 'string', 'max:128', 'regex:/^[\w-]{1,128}$/'],
            'provider_key_id' => ['nullable', 'string', 'max:128', 'regex:/^[\w-]{1,128}$/'],
        ];
        if ($withToken) {
            $rules['token'] = ['required', 'string', 'min:12', 'max:512', 'regex:/^[^\s]+$/'];
        }
        return Validator::make($request->all(), $rules)->validate();
    }

    public function store(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $this->validateKeyInput($request, true);
        $key = $this->keys->addKey($data);
        $verified = false;
        $problem = null;
        try {
            $key = $this->keys->syncKey($key);
            $verified = $key->status === 'active';
            $problem = $key->problem;
        } catch (ElevenLabsException $e) {
            $problem = $e->errorCode;
            $key = $key->fresh();
        }

        return response()->json([
            'key' => $this->payload($key),
            'verified' => $verified,
            'problem' => $problem,
        ], 201);
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $this->admin($request);
        $model = KkKey::query()->where('team_id', KriukartaContext::teamId())->findOrFail($key);
        $data = Validator::make($request->all(), [
            'label' => ['sometimes', 'string', 'max:80', 'regex:/^[A-Za-z0-9 _.\-]+$/'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'enabled' => ['sometimes', 'boolean'],
            'internal_cap' => ['nullable', 'numeric', 'min:1'],
            'cooldown_until' => ['nullable', 'date'],
        ])->validate();
        $model = $this->keys->updatePolicy($model, $data);

        return response()->json(['key' => $this->payload($model)]);
    }

    public function verify(Request $request, string $key): JsonResponse
    {
        $this->admin($request);
        $model = KkKey::query()->where('team_id', KriukartaContext::teamId())->findOrFail($key);
        try {
            $model = $this->keys->syncKey($model);
            return response()->json(['ok' => true, 'key' => $this->payload($model)]);
        } catch (ElevenLabsException $e) {
            return response()->json(['ok' => false, 'error' => $e->errorCode, 'key' => $this->payload($model->fresh())], 422);
        }
    }

    public function sync(Request $request, string $key): JsonResponse
    {
        return $this->verify($request, $key);
    }

    public function disable(Request $request, string $key): JsonResponse
    {
        $this->admin($request);
        $model = KkKey::query()->where('team_id', KriukartaContext::teamId())->findOrFail($key);
        $model = $this->keys->disable($model);

        return response()->json(['ok' => true, 'key' => $this->payload($model)]);
    }

    public function rotate(Request $request, string $key): JsonResponse
    {
        $this->admin($request);
        $model = KkKey::query()->where('team_id', KriukartaContext::teamId())->findOrFail($key);
        $data = Validator::make($request->all(), ['token' => ['required', 'string', 'min:12', 'max:512', 'regex:/^[^\s]+$/']])->validate();
        try {
            $model = $this->keys->rotate($model, $data['token']);
            return response()->json(['ok' => true, 'key' => $this->payload($model)]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (ElevenLabsException $e) {
            return response()->json(['ok' => false, 'error' => $e->errorCode], 422);
        }
    }
}
