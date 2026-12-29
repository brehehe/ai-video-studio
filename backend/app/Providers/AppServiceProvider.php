<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->environment('testing') && ! config('kriukarta.test_real_queue')) {
            config([
                'queue.connections.kk-heavy.driver' => 'sync',
                'queue.connections.kk-control.driver' => 'sync',
                'queue.connections.kk-tts.driver' => 'sync',
                'queue.connections.redis.driver' => 'sync',
            ]);
        }
    }

    public function boot(): void
    {
        Gate::define('kk-admin', fn (User $user) => $user->isAdmin());
        Gate::define('kk-projects', function (User $user, \App\Models\KkProject $project) {
            return $project->team_id === \App\Support\KriukartaContext::teamId() && $project->owner_id === $user->id;
        });

        Event::listen(Looping::class, function (Looping $event) {
            try {
                Cache::put('kriukarta:worker:heartbeat:'.gethostname(), [
                    'at' => now()->toIso8601String(),
                    'connection' => $event->connectionName,
                    'queue' => $event->queue ?? null,
                ], 180);
            } catch (\Throwable) {
            }
        });
    }
}
