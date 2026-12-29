<?php

namespace App\Support;

use App\Models\Team;
use App\Models\TeamMember;
use Illuminate\Support\Facades\Auth;

class KriukartaContext
{
    public static function teamId(): string
    {
        $user = Auth::user();
        if ($user) {
            $teamId = TeamMember::query()->where('user_id', $user->id)->orderBy('created_at')->value('team_id');
            if ($teamId) {
                return (string) $teamId;
            }
        }
        $team = Team::query()->orderBy('created_at')->first();
        if (! $team) {
            $team = Team::query()->create(['name' => 'Kriukarta Studio', 'slug' => 'kriukarta-studio']);
        }

        return (string) $team->id;
    }

    public static function userId(): ?string
    {
        $id = Auth::id();
        if ($id) {
            return (string) $id;
        }

        return null;
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return app(\App\Services\Kriukarta\KriukartaSettings::class)->get($key, $default);
    }
}
