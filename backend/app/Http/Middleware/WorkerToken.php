<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WorkerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.worker.token', '');
        if ($expected === '') {
            return response()->json(['message' => 'WORKER_API_TOKEN belum diatur di server.'], 503);
        }
        $token = (string) ($request->bearerToken() ?: $request->header('X-Worker-Token', ''));
        if ($token === '' || ! hash_equals($expected, $token)) {
            return response()->json(['message' => 'Unauthorized worker token.'], 401);
        }

        return $next($request);
    }
}
