<?php

namespace App\Console\Commands;

use App\Enums\RoundStatus;
use App\Models\Round;
use Illuminate\Console\Command;

class CloseMarketCommand extends Command
{
    protected $signature = 'market:close-expired';

    protected $description = 'Fecha automaticamente o mercado das rodadas que atingiram a data limite (market_closes_at)';

    public function handle(): int
    {
        $updated = Round::where('status', RoundStatus::ABERTA)
            ->where('market_closes_at', '<=', now())
            ->update(['status' => RoundStatus::EM_ANDAMENTO]);

        if ($updated > 0) {
            $this->info("{$updated} rodada(s) tiveram o mercado fechado e passaram para EM_ANDAMENTO.");
        }

        return self::SUCCESS;
    }
}