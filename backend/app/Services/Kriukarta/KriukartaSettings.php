<?php

namespace App\Services\Kriukarta;

use App\Models\KkSetting;
use App\Support\KriukartaContext;
use Illuminate\Support\Str;

class KriukartaSettings
{
    public function get(string $key, mixed $default = null): mixed
    {
        $teamId = KriukartaContext::teamId();
        $row = KkSetting::query()->where('team_id', $teamId)->where('key', $key)->first();
        if (! $row) {
            return $default;
        }
        $value = $row->value;
        if (is_array($value) && array_key_exists('value', $value)) {
            return $value['value'];
        }

        return $value;
    }

    public function set(string $key, mixed $value): void
    {
        $teamId = KriukartaContext::teamId();
        KkSetting::query()->updateOrCreate(
            ['team_id' => $teamId, 'key' => $key],
            ['value' => ['value' => $value]],
        );
    }

    public function castVersion(): int
    {
        return (int) $this->get('cast_version', 1);
    }

    public function bumpCastVersion(): int
    {
        $next = $this->castVersion() + 1;
        $this->set('cast_version', $next);

        return $next;
    }

    public function ttsLiveRequested(): bool
    {
        return (bool) $this->get('tts_live_enabled', false);
    }

    public function localFallbackEnabled(): bool
    {
        return (bool) config('kriukarta.tts.local_fallback', true) && (bool) $this->get('local_fallback_enabled', true);
    }
}
