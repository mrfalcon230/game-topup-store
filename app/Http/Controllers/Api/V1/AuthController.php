<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create($request->validated());

        return response()->json([
            'data' => new UserResource($user),
            'token' => $user->createToken($request->input('device_name', 'api'))->plainTextToken,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email'))->first();

        if ($user === null || ! Hash::check($request->string('password'), $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        return response()->json([
            'data' => new UserResource($user),
            'token' => $user->createToken($request->input('device_name', 'api'))->plainTextToken,
        ]);
    }

    /**
     * Rotates the caller's token: the one used for this request is revoked and
     * a fresh one is returned, so a stolen token has a bounded lifetime.
     */
    public function refresh(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $request->user()->tokens()->whereKey($token->getKey())->delete();

        return response()->json([
            'token' => $request->user()->createToken($token->name)->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
