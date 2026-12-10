<?php

namespace App\Services\Scoring;

use App\Models\Lineup;
use App\Models\Player;
use App\Models\PlayerRoundStat;
use App\Models\Round;
use Illuminate\Support\Facades\DB;

class ValuationService
{
    public function __construct(
        private readonly ScoutCalculatorService $calculator
    ) {}

    /**
     * Encerra a rodada, recalcula pontuações finais, aplica valorização (C$)
     * nos atletas que jogaram e atualiza o patrimônio dos times escalados.
     */
    public function processRoundValuation(Round $round): void
    {
        $this->applyBenchSubstitutions($round);
        DB::transaction(function () use ($round) {
            // 1. Garante que todas as escalações estejam com a pontuação final atualizada
            $this->calculator->recalculateAffectedLineups($round->id);

            // 2. Busca estatísticas de todos os atletas que atuaram na rodada
            $stats = PlayerRoundStat::with('player')
                ->where('round_id', $round->id)
                ->where('played', true)
                ->get();

            $priceDeltas = [];

            foreach ($stats as $stat) {
                $player = $stat->player;
                if (! $player) {
                    continue;
                }

                $currentPrice = (float) $player->price;
                $points = (float) $stat->points;

                // Pontuação esperada proporcional ao preço atual (ex: C$ 10.00 espera ~4.5 pts)
                $expectedPoints = $currentPrice * 0.45;
                $diff = $points - $expectedPoints;

                // Fator de variação amortecido (máx ~35% por rodada, preço mínimo C$ 1.00)
                $delta = round($diff * 0.18, 2);
                $newPrice = max(1.00, round($currentPrice + $delta, 2));
                $actualDelta = round($newPrice - $currentPrice, 2);

                $player->update([
                    'previous_price' => $currentPrice,
                    'price' => $newPrice,
                ]);

                $priceDeltas[$player->id] = $actualDelta;
            }

            // 3. Atualiza o patrimônio de cada FantasyTeam que escalou na rodada
            $lineups = Lineup::with(['fantasyTeam', 'players'])
                ->where('round_id', $round->id)
                ->get();

            foreach ($lineups as $lineup) {
                $team = $lineup->fantasyTeam;
                if (! $team) {
                    continue;
                }

                $teamDelta = 0.0;
                foreach ($lineup->players as $player) {
                    $teamDelta += $priceDeltas[$player->id] ?? 0.0;
                }

                $newPatrimony = max(10.00, round((float) $team->patrimony + $teamDelta, 2));

                $team->update([
                    'patrimony' => $newPatrimony,
                ]);
            }
        });
    }
    public function applyBenchSubstitutions(Round $round): void
{
    $lineups = \App\Models\Lineup::with('players')->where('round_id', $round->id)->get();
    $statsMap = \App\Models\PlayerRoundStat::where('round_id', $round->id)
        ->get()
        ->keyBy('player_id');

    foreach ($lineups as $lineup) {
        $starters = $lineup->players->filter(fn ($p) => (bool) $p->pivot->is_starter);
        $benchByPos = $lineup->players
            ->filter(fn ($p) => ! (bool) $p->pivot->is_starter)
            ->keyBy(fn ($p) => $p->position->value);

        foreach ($starters as $starter) {
            $pos = $starter->position->value;

            if ($pos === 'TEC' || ! $benchByPos->has($pos)) {
                continue;
            }

            $starterStat = $statsMap->get($starter->id);
            $starterPlayed = $starterStat && $starterStat->played;

            // Se o titular não jogou e existe reserva na mesma posição que entrou em campo:
            if (! $starterPlayed) {
                $sub = $benchByPos->get($pos);
                $subStat = $statsMap->get($sub->id);

                if ($subStat && $subStat->played) {
                    $lineup->players()->updateExistingPivot($starter->id, ['is_starter' => false]);
                    $lineup->players()->updateExistingPivot($sub->id, ['is_starter' => true]);

                    if ((int) $lineup->captain_player_id === (int) $starter->id) {
                        $lineup->update(['captain_player_id' => $sub->id]);
                    }

                    $benchByPos->forget($pos);
                }
            }
        }
    }
}
}