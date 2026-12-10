<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FantasyTeam;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Garante que o usuário possua um FantasyTeam e carrega a relação no JSON.
     */
    private function loadUserWithTeam(User $user): User
    {
        if (! $user->fantasyTeam) {
            FantasyTeam::create([
                'user_id' => $user->id,
                'name' => "{$user->name} FC",
                'patrimony' => 100.00,
            ]);
        }

        return $user->load('fantasyTeam');
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'team_name' => ['required', 'string', 'min:3', 'max:60', 'unique:fantasy_teams,name'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'is_admin' => false,
            ]);

            FantasyTeam::create([
                'user_id' => $user->id,
                'name' => $validated['team_name'],
                'patrimony' => 100.00,
            ]);

            return $user;
        });

        $token = $user->createToken('cocofc-web')->plainTextToken;

        return response()->json([
            'message' => 'Conta e time criados com sucesso!',
            'user' => $this->loadUserWithTeam($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciais inválidas.'],
            ]);
        }

        $token = $user->createToken('cocofc-web')->plainTextToken;

        return response()->json([
            'message' => 'Login realizado com sucesso!',
            'user' => $this->loadUserWithTeam($user),
            'token' => $token,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->loadUserWithTeam($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Sessão encerrada.',
        ]);
    }
}