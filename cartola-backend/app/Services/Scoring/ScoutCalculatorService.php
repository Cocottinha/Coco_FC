<?php

namespace App\Services\Scoring;

use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlayerRoundStat;
use Illuminate\Support\Facades\DB;

class ScoutCalculatorService
{
    /**
     * Calcula a pontuação a partir de um array associativo de scouts.
     * Ex: ['G' => 1, 'A' => 1, 'DS' => 3, 'CA' => 1]
     */
    public function calculatePoints(Player $player, array $scouts): float
    {
        $weights = config('fantasy.scouts', []);
        $cleanSheetPositions = config('fantasy.clean_sheet_positions', []);
        $total = 0.0;

        foreach ($scouts as $code => $quantity) {
            $code = strtoupper($code);
            $qty = (int) $quantity;

            if ($qty === 0 || ! isset($weights[$code])) {
                continue;
            }

            // Bloqueia SG caso o jogador não seja defensor/goleiro
            if ($code === 'SG' && ! in_array($player->position->value, $cleanSheetPositions, true)) {
                continue;
            }

            $total += $qty * (float) $weights[$code];
        }

        return round($total, 2);
    }

    /**
     * Salva os scouts de um jogador na rodada, atualiza sua média e recalcula os times escalados.
     */
    public function recordPlayerStats(
        Player $player,
        int $roundId,
        array $scouts,
        bool $played = true,
        ?int $matchId = null
    ): PlayerRoundStat {
        return DB::transaction(function () use ($player, $roundId, $scouts, $played, $matchId) {
            $points = $played ? $this->calculatePoints($player, $scouts) : 0.00;

            $stat = PlayerRoundStat::updateOrCreate(
                [
                    'player_id' => $player->id,
                    'round_id' => $roundId,
                ],
                [
                    'match_id' => $matchId,
                    'scouts' => $scouts,
                    'points' => $points,
                    'played' => $played,
                ]
            );

            // Atualiza a média geral do jogador nas rodadas em que entrou em campo
            $avg = PlayerRoundStat::where('player_id', $player->id)
                ->where('played', true)
                ->avg('points');

            $player->update([
                'average_points' => round((float) $avg, 2),
            ]);

            // Recalcula todas as escalações da rodada que escalaram este jogador
            $this->recalculateAffectedLineups($roundId, $player->id);

            return $stat;
        });
    }

    /**
     * Recalcula o total_points das escalações afetadas na rodada.
     */
    public function recalculateAffectedLineups(int $roundId, ?int $onlyPlayerId = null): void
    {
        $query = Lineup::where('round_id', $roundId);

        if ($onlyPlayerId) {
            $query->whereHas('players', fn ($q) => $q->where('players.id', $onlyPlayerId));
        }

        $lineups = $query->with('players')->get();
        $captainMultiplier = (float) config('fantasy.captain_multiplier', 1.5);

        // Mapa [player_id => points] da rodada para evitar N+1 queries
        $roundPointsMap = PlayerRoundStat::where('round_id', $roundId)
            ->pluck('points', 'player_id');

        foreach ($lineups as $lineup) {
            $teamPoints = 0.0;

            foreach ($lineup->players as $player) {
                if (! $player->pivot->is_starter) {
                    continue;
                }

                $playerPoints = (float) ($roundPointsMap[$player->id] ?? 0.0);

                if ($lineup->captain_player_id === $player->id) {
                    $playerPoints *= $captainMultiplier;
                }

                $teamPoints += $playerPoints;
            }

            $lineup->update([
                'total_points' => round($teamPoints, 2),
            ]);
        }
    }
}