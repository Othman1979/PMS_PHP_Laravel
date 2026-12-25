<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LoginThrottle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request, LoginThrottle $throttle): JsonResponse
    {
        $throttle->attempt($request, fn (array $credentials) => Auth::once($credentials));
        $user = Auth::user();
        $token = Str::random(60);
        $user->forceFill(['api_token' => hash('sha256', $token)])->save();

        return response()->json([
            'id' => $user->id,
            'name' => $user->full_name ?: $user->username,
            'username' => $user->username,
            'role' => $user->role->value,
            'token' => $token,
        ]);
    }
}
