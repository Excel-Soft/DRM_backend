<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // Find user by username, excluding role_id 54
        $user = User::where('username', $request->username)
            ->where('role_id', '!=', '54')
            ->first();

        // Legacy plain text password check
        if (!$user || $user->password !== $request->password) {
            return response()->json([
                'status' => 'no',
                'message' => 'Incorrect username or password',
            ], 401);
        }

        // Optional: remove old tokens for this user
        // Use this if you want one active login/token per user
        // $user->tokens()->delete();

        // Create Sanctum token
        $token = $user->createToken('api-token')->plainTextToken;

        // Update last login timestamp
        $user->last_login = now();
        $user->save();

        return response()->json([
            'status' => 'yes',
            'message' => 'Logged in successfully',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'user_id' => $user->user_id,
                'username' => $user->username,
                'role_id' => $user->role_id,
                'roles' => $user->roles,
                'name' => $user->profile ? $user->profile->name : null,
                'email' => $user->profile ? $user->profile->email : null,
                'branch' => $user->profile ? $user->profile->branch : null,
                'country' => $user->profile ? $user->profile->country : null,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        // Delete only current token
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out successfully',
        ]);
    }

    public function logoutAll(Request $request)
    {
        // Delete all tokens for this user from all devices
        $request->user()->tokens()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out from all devices successfully',
        ]);
    }

    public function user(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'no',
                'message' => 'Unauthenticated',
            ], 401);
        }

        return response()->json([
            'status' => 'success',
            'user' => [
                'id' => $user->id,
                'user_id' => $user->user_id,
                'username' => $user->username,
                'role_id' => $user->role_id,
                'roles' => $user->roles,
                'name' => $user->profile ? $user->profile->name : null,
                'email' => $user->profile ? $user->profile->email : null,
                'branch' => $user->profile ? $user->profile->branch : null,
                'country' => $user->profile ? $user->profile->country : null,
            ],
        ]);
    }
}