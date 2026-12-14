<?php

namespace App\Console\Commands;

use App\Models\Player;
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

        // Garante que todos os jogadores e técnicos importados da API fiquem disponíveis no mercado
        Player::whereNotNull('external_id')->update(['is_available_market' => true]);

        $this->info("Concluído: {$result['clubs']} clubes e {$result['players']} jogadores/técnicos sincronizados.");

        $this->info('Sincronizando rodadas e partidas...');
        $fixturesCount = $api->syncFixtures();
        $this->info("Concluído: {$fixturesCount} partidas sincronizadas.");

        return self::SUCCESS;
    }
}