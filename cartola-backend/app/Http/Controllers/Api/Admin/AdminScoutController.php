<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\PlayerRoundStat;
use App\Models\Round;
use App\Services\Scoring\ScoutCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminScoutController extends Controller
{
    public function __construct(
        private readonly ScoutCalculatorService $calculator
    ) {}

    /**
     * Lista os jogadores disponíveis e seus scouts atuais na rodada.
     */
    public function index(Round $round): JsonResponse
    {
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

    /**
     * Salva ou corrige manualmente os scouts de um jogador na rodada.
     */
    public function store(Request $request, Round $round): JsonResponse
    {
        $validated = $request->validate([
            'player_id' => ['required', 'integer', 'exists:players,id'],
            'played' => ['required', 'boolean'],
            'match_id' => ['nullable', 'integer', 'exists:matches,id'],
            'scouts' => ['required', 'array'],
            'scouts.*' => ['integer', 'min:0', 'max:50'],
        ]);

        $player = Player::findOrFail($validated['player_id']);

        $stat = $this->calculator->recordPlayerStats(
            player: $player,
            roundId: $round->id,
            scouts: $validated['scouts'],
            played: $validated['played'],
            matchId: $validated['match_id'] ?? null
        );

        return response()->json([
            'message' => "Scouts de {$player->name} salvos ({$stat->points} pts). Rankings recalculados.",
            'stat' => $stat,
        ]);
    }
}