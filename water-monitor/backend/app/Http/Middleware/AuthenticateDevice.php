<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?: $request->header('X-Device-Token');
        $device = $token ? Device::findByToken($token) : null;

        if (! $device) {
            return response()->json(['message' => 'Invalid or missing device token.'], 401);
        }

        $request->attributes->set('device', $device);

        return $next($request);
    }
}
