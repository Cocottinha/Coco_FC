<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\Round;
use App\Services\Scoring\ScoutCalculatorService;
use App\Services\Scoring\ValuationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminScoutController extends Controller
{
    public function __construct(
        private readonly ScoutCalculatorService $calculator,
        private readonly ValuationService $valuation
    ) {}

    public function index(Request $request, ?int $roundId = null): JsonResponse
    {
        $round = $this->resolveRound($roundId ?? $request->integer('round_id'));

        $players = Player::with([
            'club:id,name,short_name',
            'roundStats' => fn ($q) => $q->where('round_id', $round->id),
        ])
            ->where('is_available_market', true)
            ->orderBy('club_id')
            ->orderBy('position')
            ->orderBy('name')
            ->get()
            ->map(function (Player $player) {
                $stat = $player->roundStats->first();

                return [
                    'id' => $player->id,
                    'name' => $player->name,
                    'position' => $player->position,
                    'club' => $player->club,
                    'played' => $stat?->played ?? false,
                    'scouts' => $stat?->scouts ?? (object) [],
                    'points' => $stat ? (float) $stat->points : 0.0,
                ];
            });

        return response()->json([
            'round' => $round,
            'scout_weights' => config('fantasy.scouts'),
            'players' => $players,
        ]);
    }

    public function store(Request $request, ?int $roundId = null): JsonResponse
    {
        $validated = $request->validate([
            'player_id' => ['required', 'integer', 'exists:players,id'],
            'round_id' => ['nullable', 'integer', 'exists:rounds,id'],
            'played' => ['required', 'boolean'],
            'match_id' => ['nullable', 'integer', 'exists:matches,id'],
            'scouts' => ['required', 'array'],
            'scouts.*' => ['integer', 'min:0', 'max:50'],
        ]);

        $round = $this->resolveRound($roundId ?? ($validated['round_id'] ?? null));
        $player = Player::findOrFail($validated['player_id']);

        $stat = $this->calculator->recordPlayerStats(
            player: $player,
            roundId: (int) $round->id,
            scouts: $validated['scouts'],
            played: $validated['played'],
            matchId: $validated['match_id'] ?? null
        );

        // Se a rodada já estiver encerrada, recalcula automaticamente o preço (C$) do atleta e o patrimônio dos times
        $this->valuation->recalculateSinglePlayerValuation($round, $player->fresh());

        return response()->json([
            'message' => "Scouts de {$player->name} salvos ({$stat->points} pts). Pontuação e valorização atualizadas.",
            'stat' => $stat,
        ]);
    }

    private function resolveRound(?int $roundId): Round
    {
        if ($roundId) {
            return Round::findOrFail($roundId);
        }

        return Round::whereIn('status', ['em_andamento', 'aberta'])
            ->orderBy('number')
            ->first()
            ?? Round::orderBy('number')->firstOrFail();
    }
}