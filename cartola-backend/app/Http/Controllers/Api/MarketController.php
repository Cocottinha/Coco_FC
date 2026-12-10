<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\Player;
use App\Models\Round;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketController extends Controller
{
    public function status(): JsonResponse
{
    $round = \App\Models\Round::where('status', \App\Enums\RoundStatus::ABERTA)->orderBy('number')->first()
    ?? \App\Models\Round::where('status', \App\Enums\RoundStatus::EM_ANDAMENTO)->orderBy('number')->first()
    ?? \App\Models\Round::where('status', \App\Enums\RoundStatus::ENCERRADA)->orderByDesc('number')->first()
    ?? \App\Models\Round::orderBy('number')->first();

    $matches = $round
        ? \App\Models\GameMatch::with(['homeClub', 'awayClub'])
            ->where('round_id', $round->id)
            ->orderBy('kickoff_at')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'kickoff_at' => $m->kickoff_at?->toIso8601String(),
                'status' => $m->status,
                'home_score' => $m->home_score,
                'away_score' => $m->away_score,
                'home_club' => [
                    'id' => $m->homeClub->id,
                    'name' => $m->homeClub->name,
                    'short_name' => $m->homeClub->short_name,
                    'badge_url' => $m->homeClub->badge_url,
                ],
                'away_club' => [
                    'id' => $m->awayClub->id,
                    'name' => $m->awayClub->name,
                    'short_name' => $m->awayClub->short_name,
                    'badge_url' => $m->awayClub->badge_url,
                ],
            ])
        : [];

    return response()->json([
        'round' => $round,
        'is_open' => $round ? $round->isMarketOpen() : false,
        'matches' => $matches,
    ]);
}
    public function playerScouts(\App\Models\Player $player, \Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
{
    $player->load('club');

    $roundId = $request->integer('round_id')
        ?: \App\Models\PlayerRoundStat::where('player_id', $player->id)
            ->orderByDesc('round_id')
            ->value('round_id');

    $stat = $roundId
        ? \App\Models\PlayerRoundStat::with('round')
            ->where('player_id', $player->id)
            ->where('round_id', $roundId)
            ->first()
        : null;

    $weights = config('fantasy.scouts', []);
    $cleanSheetPositions = config('fantasy.clean_sheet_positions', []);

    $labels = [
        'G'  => 'Gol',
        'A'  => 'Assistência',
        'FT' => 'Finalização na Trave',
        'FD' => 'Finalização Defendida',
        'FF' => 'Finalização para Fora',
        'FS' => 'Falta Sofrida',
        'DS' => 'Desarme',
        'SG' => 'Jogo sem Gol (SG)',
        'DE' => 'Defesa Difícil',
        'DP' => 'Defesa de Pênalti',
        'GS' => 'Gol Sofrido',
        'FC' => 'Falta Cometida',
        'CA' => 'Cartão Amarelo',
        'CV' => 'Cartão Vermelho',
        'GC' => 'Gol Contra',
        'PP' => 'Pênalti Perdido',
        'I'  => 'Impedimento',
        'PI' => 'Passe Incompleto',
    ];

    $breakdown = [];
    if ($stat && is_array($stat->scouts)) {
        foreach ($stat->scouts as $code => $qty) {
            $code = strtoupper($code);
            $qty = (int) $qty;

            if ($qty === 0 || ! isset($weights[$code])) {
                continue;
            }

            if ($code === 'SG' && ! in_array($player->position->value, $cleanSheetPositions, true)) {
                continue;
            }

            $unitWeight = (float) $weights[$code];
            $subtotal = round($qty * $unitWeight, 2);

            $breakdown[] = [
                'code' => $code,
                'label' => $labels[$code] ?? $code,
                'quantity' => $qty,
                'unit_weight' => $unitWeight,
                'points' => $subtotal,
            ];
        }
    }

    // Histórico resumido das últimas 5 rodadas do atleta
    $recentStats = \App\Models\PlayerRoundStat::with('round')
        ->where('player_id', $player->id)
        ->orderByDesc('round_id')
        ->take(5)
        ->get()
        ->map(fn ($s) => [
            'round_id' => $s->round_id,
            'round_name' => $s->round?->name ?? "Rodada {$s->round_id}",
            'points' => (float) $s->points,
            'played' => (bool) $s->played,
        ]);

    return response()->json([
        'player' => [
            'id' => $player->id,
            'name' => $player->name,
            'position' => $player->position->value,
            'price' => (float) $player->price,
            'average_points' => (float) $player->average_points,
            'is_available_market' => (bool) $player->is_available_market,
            'club' => [
                'id' => $player->club->id,
                'name' => $player->club->name,
                'short_name' => $player->club->short_name,
                'badge_url' => $player->club->badge_url,
            ],
        ],
        'round' => $stat?->round ? [
            'id' => $stat->round->id,
            'name' => $stat->round->name,
        ] : null,
        'played' => (bool) ($stat?->played ?? false),
        'total_points' => (float) ($stat?->points ?? 0.0),
        'breakdown' => $breakdown,
        'recent_stats' => $recentStats,
    ]);
}
    public function players(Request $request): JsonResponse
    {
        $query = Player::with('club:id,name,short_name,badge_url');

        // Por padrão mostra apenas relacionados/disponíveis definidos pelo Admin
        if (! $request->boolean('include_unavailable', false)) {
            $query->where('is_available_market', true);
        }

        if ($request->filled('position')) {
            $query->where('position', $request->string('position'));
        }

        if ($request->filled('club_id')) {
            $query->where('club_id', $request->integer('club_id'));
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', $request->float('max_price'));
        }

        if ($request->filled('search')) {
            $query->where('name', 'ilike', '%' . $request->string('search') . '%');
        }

        $players = $query->orderByDesc('price')->get();

        return response()->json([
            'players' => $players,
            'clubs' => Club::orderBy('name')->get(['id', 'name', 'short_name', 'badge_url']),
        ]);
    }
}