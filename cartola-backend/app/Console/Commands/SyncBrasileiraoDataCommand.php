<?php

namespace App\Console\Commands;

use App\Services\SportsApi\FootballApiService;
use Illuminate\Console\Command;

class SyncBrasileiraoDataCommand extends Command
{
    protected $signature = 'sports:sync-brasileirao';

    protected $description = 'Importa clubes, elencos, técnicos e tabela de jogos do Brasileirão Série A';

    public function handle(FootballApiService $api): int
    {
        $this->info('Sincronizando clubes e elencos da Série A...');
        $result = $api->syncTeamsAndSquads();
        $this->info("Concluído: {$result['clubs']} clubes e {$result['players']} jogadores/técnicos sincronizados.");

        $this->info('Sincronizando rodadas e partidas...');
        $fixturesCount = $api->syncFixtures();
        $this->info("Concluído: {$fixturesCount} partidas sincronizadas.");

        return self::SUCCESS;
    }
}