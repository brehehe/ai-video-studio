<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KkAsset;
use App\Models\KkExtension;
use App\Services\Kriukarta\AssetCatalog;
use App\Support\KriukartaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AssetController extends Controller
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(Request $request, AssetCatalog $catalog): Response
    {
        $this->admin($request);
        $teamId = KriukartaContext::teamId();
        $summary = $catalog->summary($teamId);
        $catalogRow = $catalog->activeCatalog($teamId);
        $cacheKey = 'kriukarta:asset_check:'.$teamId.':'.($catalogRow?->id ?? 'none');
        $check = Cache::get($cacheKey);
        if (! is_array($check)) {
            $check = $catalog->check();
            Cache::put($cacheKey, $check, now()->addSeconds(120));
        }
        $q = trim((string) $request->query('q', ''));
        $kind = trim((string) $request->query('kind', ''));
        $assets = [];
        if ($catalogRow) {
            $query = KkAsset::query()->where('team_id', $teamId)->where('catalog_id', $catalogRow->id);
            if ($q !== '') {
                $query->where(function ($w) use ($q) {
                    $w->where('logical_id', 'ilike', '%'.$q.'%')->orWhere('relative_path', 'ilike', '%'.$q.'%');
                });
            }
            if ($kind !== '') {
                $query->where('kind', $kind);
            }
            $assets = $query->orderBy('kind')->orderBy('relative_path')->limit(120)->get()->map(function (KkAsset $a) {
                $ext = strtolower(pathinfo($a->relative_path, PATHINFO_EXTENSION));
                $previewable = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'wav', 'mp3'], true);
                return [
                    'id' => $a->id, 'kind' => $a->kind, 'logical_id' => $a->logical_id, 'variant' => $a->variant,
                    'relative_path' => $a->relative_path, 'bytes' => $a->bytes, 'checksum' => $a->checksum,
                    'previewable' => $previewable, 'ext' => $ext,
                    'url' => $previewable ? route('kk.asset.file', ['path' => $a->relative_path]) : null,
                ];
            })->all();
        }
        $levels = KkAsset::query()->when($catalogRow, fn ($q2) => $q2->where('catalog_id', $catalogRow->id))
            ->selectRaw('kind, count(*) as n')->groupBy('kind')->orderBy('kind')->pluck('n', 'kind')->all();

        $extensions = KkExtension::query()->where('team_id', $teamId)->orderBy('family')->orderBy('state')->get()->map(fn (KkExtension $e) => [
            'id' => $e->id, 'family' => $e->family, 'state' => $e->state, 'slug' => $e->slug,
            'label' => $e->meta['label'] ?? $e->state, 'relative_path' => $e->private_path,
            'url' => route('kk.extension.file', ['path' => $e->private_path]),
            'checksum' => $e->checksum, 'bytes' => $e->bytes, 'meta' => $e->meta,
        ])->all();

        return Inertia::render('Kriukarta/Admin/Assets', [
            'summary' => $summary,
            'check' => $check,
            'assets' => $assets,
            'extensions' => $extensions,
            'q' => $q,
            'kind' => $kind,
            'kinds' => $levels,
        ]);
    }

    public function reindex(Request $request, AssetCatalog $catalog): JsonResponse
    {
        $this->admin($request);
        $result = $catalog->import();
        $teamId = KriukartaContext::teamId();
        Cache::forget('kriukarta:asset_check:'.$teamId.':'.$result['catalog_id']);
        $check = $catalog->check();

        return response()->json(['ok' => true, 'result' => $result, 'check' => $check, 'summary' => $catalog->summary($teamId)]);
    }
}
