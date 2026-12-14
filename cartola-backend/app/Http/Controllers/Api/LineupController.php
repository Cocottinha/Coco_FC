<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLineupRequest;
use App\Models\FantasyTeam;
use App\Models\Lineup;
use App\Models\Player;
use App\Models\Round;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LineupController extends Controller
{
    private function resolveActiveRound(): ?Round
    {
        return Round::where('status', RoundStatus::ABERTA)->orderBy('number')->first()
            ?? Round::where('status', RoundStatus::EM_ANDAMENTO)->orderBy('number')->first()
            ?? Round::orderByDesc('number')->first();
    }

    private function resolveTeam(Request $request): FantasyTeam
    {
        $user = $request->user();

        if (! $user->fantasyTeam) {
            $user->setRelation('fantasyTeam', FantasyTeam::create([
                'user_id' => $user->id,
                'name' => "{$user->name} FC",
                'patrimony' => 100.00,
            ]));
        }

        return $user->fantasyTeam;
    }
    public function history(Request $request): JsonResponse
{
    $team = $this->resolveTeam($request);
    $captainMultiplier = (float) config('fantasy.captain_multiplier', 1.5);

    $lineups = Lineup::with(['round', 'players.club', 'captain'])
        ->where('fantasy_team_id', $team->id)
        ->join('rounds', 'lineups.round_id', '=', 'rounds.id')
        ->orderByDesc('rounds.number')
        ->select('lineups.*')
        ->get();

    $formatted = $lineups->map(function (Lineup $lineup) use ($captainMultiplier) {
        // Busca os pontos e scouts daquela rodada específica para os atletas escalados
        $statsMap = \App\Models\PlayerRoundStat::where('round_id', $lineup->round_id)
            ->whereIn('player_id', $lineup->players->pluck('id'))
            ->get()
            ->keyBy('player_id');

        $playersWithPoints = $lineup->players->map(function ($player) use ($lineup, $statsMap, $captainMultiplier) {
            $stat = $statsMap->get($player->id);
            $rawPoints = $stat ? (float) $stat->points : 0.0;
            $isCaptain = $lineup->captain_player_id === $player->id;
            $finalPoints = $isCaptain ? round($rawPoints * $captainMultiplier, 2) : $rawPoints;

            return [
                'id' => $player->id,
                'name' => $player->name,
                'position' => $player->position->value,
                'price' => (float) $player->price,
                'club' => [
                    'id' => $player->club->id,
                    'short_name' => $player->club->short_name,
                    'badge_url' => $player->club->badge_url,
                ],
                'is_captain' => $isCaptain,
                'played' => $stat ? (bool) $stat->played : false,
                'raw_points' => $rawPoints,
                'points' => $finalPoints,
                'scouts' => $stat?->scouts ?? [],
            ];
        })->values();

        return [
            'id' => $lineup->id,
            'round' => [
                'id' => $lineup->round->id,
                'number' => $lineup->round->number,
                'name' => $lineup->round->name,
                'status' => $lineup->round->status,
            ],
            'formation' => $lineup->formation,
            'total_cost' => (float) $lineup->total_cost,
            'total_points' => (float) $lineup->total_points,
            'players' => $playersWithPoints,
        ];
    });

    return response()->json([
        'team' => $team,
        'history' => $formatted,
    ]);
}
    public function current(Request $request): JsonResponse
    {
        $team = $this->resolveTeam($request);
        $round = $this->resolveActiveRound();

        $lineup = $round
            ? Lineup::with(['players.club', 'captain'])
                ->where('fantasy_team_id', $team->id)
                ->where('round_id', $round->id)
                ->first()
            : null;

        return response()->json([
            'team' => $team,
            'round' => $round,
            'lineup' => $lineup,
        ]);
    }
   public function roundSummary(Request $request, \App\Models\Round $round): \Illuminate\Http\JsonResponse
{
    $user = $request->user();
    $teamId = $request->integer('fantasy_team_id')
        ?: ($user->fantasyTeam?->id ?? $user->team?->id ?? \App\Models\FantasyTeam::where('user_id', $user->id)->value('id'));

    $lineup = \App\Models\Lineup::with([
        'fantasyTeam',
        'players.club',
    ])
        ->where('round_id', $round->id)
        ->where('fantasy_team_id', $teamId)
        ->first();

    if (! $lineup) {
        return response()->json([
            'message' => "Nenhuma escalação encontrada para a {$round->name}.",
        ], 404);
    }

    $playerIds = $lineup->players->pluck('id');

    $statsByPlayer = \App\Models\PlayerRoundStat::where('round_id', $round->id)
        ->whereIn('player_id', $playerIds)
        ->get()
        ->keyBy('player_id');

    $formatPlayer = function ($player) use ($statsByPlayer, $lineup) {
        $stat = $statsByPlayer->get($player->id);
        $isCaptain = ((int) $lineup->captain_player_id === (int) $player->id)
            || (bool) ($player->pivot->is_captain ?? false);
        $isStarter = (bool) ($player->pivot->is_starter ?? true);
        $basePoints = (float) ($stat->points ?? 0);
        $finalPoints = $isCaptain ? round($basePoints * 1.5, 2) : $basePoints;

        return [
            'id' => $player->id,
            'name' => $player->name,
            'position' => $player->position instanceof \BackedEnum ? $player->position->value : $player->position,
            'club' => $player->club?->short_name ?? '---',
            'club_badge' => $player->club?->badge_url,
            'is_starter' => $isStarter,
            'is_captain' => $isCaptain,
            'substituted_in' => (bool) ($player->pivot->substituted_in ?? false),
            'substituted_out' => (bool) ($player->pivot->substituted_out ?? false),
            'played' => (bool) ($stat->played ?? false),
            'base_points' => $basePoints,
            'final_points' => $finalPoints,
            'scouts' => $stat->scouts ?? [],
        ];
    };

    $allFormatted = $lineup->players->map($formatPlayer);

    $starters = $allFormatted->where('is_starter', true)->values();
    $reserves = $allFormatted->where('is_starter', false)->values();

    return response()->json([
        'round' => [
            'id' => $round->id,
            'number' => $round->number,
            'name' => $round->name,
            'status' => $round->status instanceof \BackedEnum ? $round->status->value : $round->status,
        ],
        'team' => $lineup->fantasyTeam,
        'formation' => $lineup->formation,
        'total_points' => (float) ($lineup->total_points ?? $starters->sum('final_points')),
        'starters' => $starters,
        'reserves' => $reserves,
    ]);
}
public function latestPlayedSummary(Request $request): \Illuminate\Http\JsonResponse
{
    $user = $request->user();
    $teamId = $request->integer('fantasy_team_id')
        ?: ($user->fantasyTeam?->id ?? $user->team?->id ?? \App\Models\FantasyTeam::where('user_id', $user->id)->value('id'));

    $roundIdsWithLineup = \App\Models\Lineup::where('fantasy_team_id', $teamId)->pluck('round_id');

    // 1. Prioriza a última rodada encerrada ou em andamento em que o time escalou
    $round = \App\Models\Round::whereIn('status', ['encerrada', 'em_andamento'])
        ->whereIn('id', $roundIdsWithLineup)
        ->orderByDesc('number')
        ->first();

    // 2. Fallback: se a rodada ainda estiver aberta (ex: teste), pega a última rodada em que o time escalou
    if (! $round && $roundIdsWithLineup->isNotEmpty()) {
        $round = \App\Models\Round::whereIn('id', $roundIdsWithLineup)
            ->orderByDesc('number')
            ->first();
    }

    if (! $round) {
        return response()->json([
            'message' => 'Nenhuma escalação encontrada para exibir resumo.',
        ], 404);
    }

    return $this->roundSummary($request, $round);
}
    public function store(StoreLineupRequest $request): JsonResponse
    {
        $team = $this->resolveTeam($request);
        $round = $this->resolveActiveRound();

        // 1. Trava de horário da rodada
        if (! $round || ! $round->isMarketOpen()) {
            return response()->json([
                'message' => 'O mercado está fechado para esta rodada.',
            ], 422);
        }

        $players = Player::whereIn('id', $request->starter_ids)->get();
        $benchIds = $request->input('bench_ids', []);
        $benchPlayers = ! empty($benchIds)
            ? Player::whereIn('id', $benchIds)->get()
            : collect();

        // 2. Verifica se titulares e reservas estão disponíveis no mercado
        $unavailable = $players->merge($benchPlayers)->where('is_available_market', false);
        if ($unavailable->isNotEmpty()) {
            throw ValidationException::withMessages([
                'starter_ids' => ['Um ou mais jogadores selecionados não estão disponíveis no mercado.'],
            ]);
        }

        // 3. Valida quantidade por posição conforme esquema tático
        $expectedPositions = StoreLineupRequest::FORMATIONS[$request->formation];
        $actualPositions = $players->groupBy(fn ($p) => $p->position->value)->map->count();

        foreach ($expectedPositions as $pos => $requiredCount) {
            if (($actualPositions[$pos] ?? 0) !== $requiredCount) {
                throw ValidationException::withMessages([
                    'formation' => ["Esquema {$request->formation} exige {$requiredCount} jogador(es) na posição {$pos}."],
                ]);
            }
        }

        // 3.1. Valida regras do Banco de Reservas (1 por posição de linha, <= titular mais barato)
        $usedBenchPositions = [];
        foreach ($benchPlayers as $sub) {
            $pos = $sub->position->value;

            if ($players->contains('id', $sub->id)) {
                throw ValidationException::withMessages([
                    'bench_ids' => ["O jogador {$sub->name} não pode ser titular e reserva ao mesmo tempo."],
                ]);
            }

            if ($pos === 'TEC' || ($expectedPositions[$pos] ?? 0) === 0) {
                throw ValidationException::withMessages([
                    'bench_ids' => ["A posição {$pos} não permite jogador no banco de reservas neste esquema."],
                ]);
            }

            if (in_array($pos, $usedBenchPositions, true)) {
                throw ValidationException::withMessages([
                    'bench_ids' => ["Você só pode escalar 1 reserva para a posição {$pos}."],
                ]);
            }

            $usedBenchPositions[] = $pos;

            $cheapestStarterPrice = $players
                ->filter(fn ($p) => $p->position->value === $pos)
                ->min('price');

            if ($cheapestStarterPrice !== null && (float) $sub->price > (float) $cheapestStarterPrice) {
                $maxFormatted = number_format((float) $cheapestStarterPrice, 2, '.', '');
                throw ValidationException::withMessages([
                    'bench_ids' => ["O reserva {$sub->name} ({$pos}) deve custar no máximo C$ {$maxFormatted}."],
                ]);
            }
        }

        // 4. Capitão não pode ser o técnico
        $captain = $players->firstWhere('id', $request->captain_player_id);
        if ($captain && $captain->position->value === 'TEC') {
            throw ValidationException::withMessages([
                'captain_player_id' => ['O técnico não pode ser escolhido como capitão.'],
            ]);
        }

        // 5. Valida patrimônio (apenas os 12 titulares contam no custo)
        $totalCost = $players->sum('price');
        if ($totalCost > $team->patrimony) {
            throw ValidationException::withMessages([
                'patrimony' => ["Saldo insuficiente. O time custa C$ {$totalCost} e você possui C$ {$team->patrimony}."],
            ]);
        }

        $lineup = DB::transaction(function () use ($team, $round, $request, $players, $benchPlayers, $totalCost) {
            $lineup = Lineup::updateOrCreate(
                [
                    'fantasy_team_id' => $team->id,
                    'round_id' => $round->id,
                ],
                [
                    'formation' => $request->formation,
                    'captain_player_id' => $request->captain_player_id,
                    'total_cost' => $totalCost,
                ]
            );

            $syncData = [];
            foreach ($players as $player) {
                $syncData[$player->id] = ['is_starter' => true];
            }
            foreach ($benchPlayers as $sub) {
                $syncData[$sub->id] = ['is_starter' => false];
            }
            $lineup->players()->sync($syncData);

            return $lineup->load(['players.club', 'captain']);
        });

        return response()->json([
            'message' => 'Escalação salva com sucesso!',
            'lineup' => $lineup,
        ]);
    }
}