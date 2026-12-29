<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Nonu\KriukartaConcept;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class GenerateKriukartaPlanJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 560;

    public bool $failOnTimeout = true;

    public int $tries = 1;

    /**
     * @param  array<string,mixed>  $input
     */
    public function __construct(public string $token, public int $userId, public array $input) {}

    public function handle(KriukartaConcept $concept): void
    {
        $key = 'kriukarta:preview:'.$this->token;
        $user = User::query()->find($this->userId);
        if (! $user) {
            return;
        }
        try {
            $plan = $concept->generate($user, $this->input);
            Cache::put($key, ['status' => 'ready', 'user_id' => $user->id, 'plan' => $plan], Carbon::now()->addMinutes(45));
        } catch (\Throwable $e) {
            Cache::put($key, ['status' => 'failed', 'user_id' => $user->id, 'error' => mb_substr($e->getMessage(), 0, 240)], Carbon::now()->addMinutes(45));
        }
    }

    public function failed(?\Throwable $error): void
    {
        Cache::put('kriukarta:preview:'.$this->token, [
            'status' => 'failed', 'user_id' => $this->userId, 'error' => mb_substr((string) $error?->getMessage(), 0, 240),
        ], Carbon::now()->addMinutes(45));
    }
}
