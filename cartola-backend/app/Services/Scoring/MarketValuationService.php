<?php

namespace App\Services\Scoring;

use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlayerRoundStat;
use App\Models\Round;
use Illuminate\Support\Facades\DB;

class MarketValuationService
{
    private const MIN_PLAYER_PRICE = 1.00;

    /**
     * Processa a valorização/desvalorização de todos os jogadores que atuaram na rodada
     * e atualiza o patrimônio (cartoletas) dos times escalados.
     */
    public function closeRoundAndValuate(Round $round): void
    {
        DB::transaction(function () use ($round) {
            $stats = PlayerRoundStat::with('player')
                ->where('round_id', $round->id)
                ->where('played', true)
                ->get();

            $variationsByPlayer = [];

            foreach ($stats as $stat) {
                $player = $stat->player;
                if (! $player) {
                    continue;
                }

                $oldPrice = (float) $player->price;
                $points = (float) $stat->points;
                $average = (float) $player->average_points;

                $variation = $this->calculateVariation(
                    roundNumber: $round->number,
                    currentPrice: $oldPrice,
                    roundPoints: $points,
                    averagePoints: $average
                );

                $newPrice = max(self::MIN_PLAYER_PRICE, round($oldPrice + $variation, 2));
                $actualVariation = round($newPrice - $oldPrice, 2);

                $player->update(['price' => $newPrice]);
                $stat->update(['price_variation' => $actualVariation]);

                $variationsByPlayer[$player->id] = $actualVariation;
            }

            // Atualiza o patrimônio (C$) de cada FantasyTeam que escalou na rodada
            $this->updateTeamsPatrimony($round->id, $variationsByPlayer);
        });
    }

    /**
     * Calcula a variação de preço em Cartoletas (C$).
     */
    private function calculateVariation(
        int $roundNumber,
        float $currentPrice,
        float $roundPoints,
        float $averagePoints
    ): float {
        if ($roundNumber === 1) {
            // Na 1ª rodada, o ponto de equilíbrio é ~45% do preço inicial do atleta
            $breakEven = $currentPrice * 0.45;
            $diff = $roundPoints - $breakEven;

            return round($diff * 0.35, 2);
        }

        // A partir da 2ª rodada, considera a expectativa baseada no preço e na média
        $expectedPoints = ($currentPrice * 0.30) + ($averagePoints * 0.40);
        $diff = $roundPoints - $expectedPoints;

        return round($diff * 0.25, 2);
    }

    /**
     * Soma a variação dos 12 titulares escalados ao patrimônio do FantasyTeam.
     */
    private function updateTeamsPatrimony(int $roundId, array $variationsByPlayer): void
    {
        if (empty($variationsByPlayer)) {
            return;
        }

        $lineups = Lineup::with(['fantasyTeam', 'players'])
            ->where('round_id', $roundId)
            ->get();

        foreach ($lineups as $lineup) {
            $teamVariation = 0.0;

            foreach ($lineup->players as $player) {
                if (! $player->pivot->is_starter) {
                    continue;
                }

                $teamVariation += $variationsByPlayer[$player->id] ?? 0.0;
            }

            $team = $lineup->fantasyTeam;
            if ($team && $teamVariation !== 0.0) {
                $newPatrimony = max(20.00, round((float) $team->patrimony + $teamVariation, 2));
                $team->update(['patrimony' => $newPatrimony]);
            }
        }
    }
}