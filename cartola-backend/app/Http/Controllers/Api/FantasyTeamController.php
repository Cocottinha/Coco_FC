<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FantasyTeamController extends Controller
{
    public function updateBadge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:40'],
            'badge_config' => ['required', 'array'],
            'badge_config.shape' => ['required', 'string', 'in:shield,circle,hexagon,diamond,banner'],
            'badge_config.primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'badge_config.secondary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'badge_config.pattern' => ['sometimes', 'string', 'in:solid,halves,stripes,sash,cross'],
        ]);

        $team = $request->user()->fantasyTeam;

        $team->update([
            'name' => $validated['name'] ?? $team->name,
            'badge_config' => array_merge(
                ['pattern' => 'halves'],
                $validated['badge_config']
            ),
        ]);

        return response()->json([
            'message' => 'Escudo e identidade do time atualizados!',
            'team' => $team->fresh(),
        ]);
    }
}