<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\PlayerStatus;
use App\Http\Controllers\Controller;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Enums\PlayerPosition;

class AdminPlayerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Player::with('club:id,name,short_name');

        if ($request->filled('club_id')) {
            $query->where('club_id', $request->integer('club_id'));
        }

        $players = $query->orderBy('club_id')->orderBy('position')->orderBy('name')->get();

        return response()->json(['players' => $players]);
    }
    
    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'player_ids' => ['required', 'array', 'min:1'],
            'player_ids.*' => ['integer', 'exists:players,id'],
            'status' => ['required', Rule::enum(PlayerStatus::class)],
            'is_available_market' => ['required', 'boolean'],
        ]);

        Player::whereIn('id', $validated['player_ids'])->update([
            'status' => $validated['status'],
            'is_available_market' => $validated['is_available_market'],
        ]);

        return response()->json([
            'message' => count($validated['player_ids']) . ' jogador(es) atualizado(s) com sucesso.',
        ]);
    }
    public function update(Request $request, Player $player): JsonResponse
{
    $validated = $request->validate([
        'name' => ['sometimes', 'string', 'max:120'],
        'position' => ['sometimes', Rule::enum(PlayerPosition::class)],
        'price' => ['sometimes', 'numeric', 'min:1', 'max:100'],
        'status' => ['sometimes', Rule::enum(PlayerStatus::class)],
        'is_available_market' => ['sometimes', 'boolean'],
    ]);

    $player->update($validated);

    return response()->json([
        'message' => "Jogador {$player->name} atualizado.",
        'player' => $player->load('club:id,name,short_name'),
    ]);
}
}