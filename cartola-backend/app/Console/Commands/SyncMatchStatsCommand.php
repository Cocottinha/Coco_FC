<?php

namespace App\Console\Commands;

use App\Enums\RoundStatus;
use App\Models\GameMatch;
use App\Models\Round;
use App\Services\Scoring\ValuationService;
use App\Services\SportsApi\FootballApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncMatchStatsCommand extends Command
{
    protected $signature = 'sports:sync-stats {--round= : Número específico da rodada (opcional)}';

    protected $description = 'Sincroniza scouts das partidas da rodada ativa e encerra/valoriza automaticamente quando todos os jogos finalizarem';

    public function handle(
        FootballApiService $apiService,
        ValuationService $valuationService
    ): int {
        $round = $this->resolveTargetRound();

        if (! $round) {
            $this->info('Nenhuma rodada aberta ou em andamento encontrada.');
            return self::SUCCESS;
        }

        $this->info("Processando {$round->name} (Status atual: {$round->status->value})...");

        $matches = GameMatch::where('round_id', $round->id)
            ->whereNotNull('external_id')
            ->get();

        if ($matches->isEmpty()) {
            $this->warn("Nenhuma partida vinculada à API encontrada para {$round->name}.");
            return self::SUCCESS;
        }

        // 1. Sincroniza scouts apenas das partidas que já começaram (kickoff_at <= now()) e ainda não estão encerradas
        $pendingMatches = $matches->filter(
            fn (GameMatch $m) => $m->status !== 'finished' && $m->kickoff_at && $m->kickoff_at->lte(now())
        );

        foreach ($pendingMatches as $match) {
            $updated = $apiService->syncMatchPlayerStats($match);
            $this->line(" -> Jogo {$match->external_id} ({$match->status}): {$updated} atletas atualizados.");
        }

        // Recarrega os status atualizados das partidas da rodada
        $freshMatches = GameMatch::where('round_id', $round->id)->get();
        $totalMatches = $freshMatches->count();
        $finishedMatches = $freshMatches->where('status', 'finished')->count();
        $startedMatches = $freshMatches->whereIn('status', ['live', 'in_play', 'finished'])->count();

        // 2. Se ao menos 1 jogo já começou e a rodada ainda estava 'aberta', fecha o mercado automaticamente
        if ($startedMatches > 0 && $round->status === RoundStatus::ABERTA) {
            $round->update(['status' => RoundStatus::EM_ANDAMENTO]);
            $this->info("Mercado fechado automaticamente: {$round->name} agora está em andamento.");
        }

        $this->info("Progresso da {$round->name}: {$finishedMatches}/{$totalMatches} partidas finalizadas.");

        // 3. Se TODAS as partidas da rodada finalizaram, dispara valorização e abre a próxima rodada
        if ($totalMatches > 0 && $finishedMatches === $totalMatches) {
            $this->closeAndAdvanceRound($round, $valuationService);
        }

        return self::SUCCESS;
    }

    private function resolveTargetRound(): ?Round
    {
        if ($this->option('round')) {
            return Round::where('number', (int) $this->option('round'))->first();
        }

        return Round::whereIn('status', [RoundStatus::EM_ANDAMENTO, RoundStatus::ABERTA])
            ->orderBy('number')
            ->first();
    }

    private function closeAndAdvanceRound(Round $round, ValuationService $valuationService): void
    {
        DB::transaction(function () use ($round, $valuationService) {
            // Trava pessimista para evitar execução dupla caso o cron rode concorrentemente
            $lockedRound = Round::where('id', $round->id)->lockForUpdate()->first();

            if (! $lockedRound || $lockedRound->status === RoundStatus::ENCERRADA) {
                return;
            }

            $valuationService->processRoundValuation($lockedRound);

            $lockedRound->update([
                'status' => RoundStatus::ENCERRADA,
            ]);

            $this->info("✅ {$lockedRound->name} encerrada e valorização (C$) calculada!");

            // Abre automaticamente a rodada seguinte, caso exista
            $nextRound = Round::where('number', $lockedRound->number + 1)->first();

            if ($nextRound && $nextRound->status !== RoundStatus::ABERTA) {
                $firstNextKickoff = GameMatch::where('round_id', $nextRound->id)
                    ->whereNotNull('kickoff_at')
                    ->orderBy('kickoff_at')
                    ->value('kickoff_at');

                $closesAt = ($firstNextKickoff && \Carbon\Carbon::parse($firstNextKickoff)->isFuture())
                    ? \Carbon\Carbon::parse($firstNextKickoff)->subMinutes(30)
                    : now()->addDays(7);

                $nextRound->update([
                    'status' => RoundStatus::ABERTA,
                    'market_opens_at' => now(),
                    'market_closes_at' => $closesAt,
                ]);

                $this->info("🚀 {$nextRound->name} aberta automaticamente! Fechamento em: {$closesAt->format('d/m/Y H:i')}");
            }
        });
    }
}