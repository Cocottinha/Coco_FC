<?php

namespace App\Console\Commands;

use App\Models\Club;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\PlayerRoundStat;
use App\Models\Round;
use App\Services\SportsApi\GoalApiService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SyncGoalApiCommand extends Command
{
    protected $signature = 'cocofc:sync-goal-api
                            {--league=cmr77dvww00bfrx061thkr8z4 : ID da liga na Goal API}
                            {--season=2026 : Temporada da competicao}
                            {--round= : Numero da rodada para importar partidas e calcular scouts}
                            {--rosters : Importa/atualiza clubes, tecnicos e elencos}';

    protected $description = 'Sincroniza clubes, elencos, partidas e scouts das rodadas via Goal API';

    protected array $scoutWeights = [
        'G'  => 8.0,
        'A'  => 5.0,
        'SG' => 5.0,
        'GC' => -3.0,
        'CA' => -1.0,
        'CV' => -3.0,
        'GS' => -1.0,
    ];

    public function handle(GoalApiService $goalApi): int
    {
        $leagueId = (string) $this->option('league');

        if ($this->option('rosters')) {
            $this->syncRosters($goalApi, $leagueId);
        }

        if ($roundOption = $this->option('round')) {
            $this->syncRoundScouts($goalApi, $leagueId, (int) $roundOption);
        }

        if (!$this->option('rosters') && !$this->option('round')) {
            $this->warn('Informe --rosters e/ou --round=X.');
        }

        return self::SUCCESS;
    }

    protected function syncRosters(GoalApiService $goalApi, string $leagueId): void
    {
        $this->info('Sincronizando clubes, tecnicos e elencos...');

        $teamsResponse = $goalApi->get("/leagues/{$leagueId}/teams");
        $teams = $teamsResponse['data'] ?? $teamsResponse;

        foreach ($teams as $teamSummary) {
            $detail = $goalApi->get("/teams/{$teamSummary['id']}")['data'] ?? [];
            if (empty($detail['apiId'])) {
                continue;
            }

            $club = Club::updateOrCreate(
                ['external_id' => (int) $detail['apiId']],
                [
                    'name'       => $detail['name'],
                    'short_name' => $this->resolveShortName($detail['name']),
                    'badge_url'  => $detail['badge'] ?? null,
                ]
            );

            // Tecnico do clube
            $coach = $detail['coaches'][0] ?? null;
            if ($coach && !empty($coach['name'])) {
                $coachExtId = 9000000000 + abs(crc32((string) $coach['id']));

                Player::updateOrCreate(
                    ['external_id' => $coachExtId],
                    [
                        'club_id'             => $club->id,
                        'name'                => $coach['name'],
                        'position'            => 'TEC',
                        'status'              => 'provavel',
                        'is_available_market' => true,
                    ]
                );
            }

            // Elenco de jogadores
            $players = $goalApi->get("/teams/{$teamSummary['id']}/players")['data'] ?? [];
            $count = 0;

            foreach ($players as $p) {
                if (empty($p['apiId']) || !($p['isActive'] ?? true)) {
                    continue;
                }

                $extId = (int) $p['apiId'];
                $existing = Player::where('external_id', $extId)->first();

                // Preserva LAT caso ja tenha sido definido antes
                $position = ($existing && $existing->position === 'LAT')
                    ? 'LAT'
                    : $this->mapPosition($p['type'] ?? null);

                $status = strtolower((string) ($p['injured'] ?? 'no')) === 'yes'
                    ? 'contundido'
                    : 'provavel';

                Player::updateOrCreate(
                    ['external_id' => $extId],
                    [
                        'club_id'             => $club->id,
                        'name'                => $p['name'],
                        'position'            => $position,
                        'status'              => $status,
                        'is_available_market' => true,
                    ]
                );

                $count++;
            }

            $this->line("Clube [{$club->short_name}] {$club->name} -> {$count} atletas sincronizados.");
        }
    }

    protected function syncRoundScouts(GoalApiService $goalApi, string $leagueId, int $roundNumber): void
    {
        $season = (string) $this->option('season');
        $this->info("Sincronizando partidas e scouts da Rodada {$roundNumber} ({$season})...");

        $allFixtures = [];
        $offset = 0;
        $limit = 100;

        do {
            $response = $goalApi->get('/fixtures', [
                'leagueId'   => $leagueId,
                'matchRound' => (string) $roundNumber,
                'limit'      => $limit,
                'offset'     => $offset,
            ]);

            $batch = $response['data'] ?? [];
            if (empty($batch)) {
                break;
            }

            $firstId = $batch[0]['id'] ?? null;
            if ($firstId && isset($allFixtures[$firstId])) {
                break;
            }

            foreach ($batch as $item) {
                if (!empty($item['id'])) {
                    $allFixtures[$item['id']] = $item;
                }
            }

            $offset += $limit;
        } while (count($batch) === $limit && $offset < 1000);

        $fixtures = collect(array_values($allFixtures))
            ->filter(function ($f) use ($roundNumber, $season) {
                $sameRound = (int) ($f['matchRound'] ?? 0) === $roundNumber;
                $itemSeason = (string) ($f['leagueYear'] ?? substr((string) ($f['matchDate'] ?? ''), 0, 4));

                return $sameRound && $itemSeason === $season;
            })
            ->sortBy('kickoffUtc')
            ->values();

        if ($fixtures->isEmpty()) {
            $this->warn("Nenhuma partida encontrada para a Rodada {$roundNumber}.");
            return;
        }

        $firstKickoff = Carbon::parse($fixtures->first()['kickoffUtc'] ?? $fixtures->first()['matchDate'])
            ->setTimezone('America/Sao_Paulo');

        $allFinished = $fixtures->every(fn ($f) => strtoupper((string) ($f['matchStatus'] ?? '')) === 'FINISHED');

        $round = Round::updateOrCreate(
            ['number' => $roundNumber],
            [
                'name'             => "Rodada {$roundNumber}",
                'market_opens_at'  => $firstKickoff->copy()->subDays(4),
                'market_closes_at' => $firstKickoff->copy()->subHour(),
                'status'           => $allFinished ? 'encerrada' : 'aberta',
            ]
        );

        foreach ($fixtures as $summary) {
            $fixture = $goalApi->get("/fixtures/{$summary['id']}")['data'] ?? $summary;

            $homeClub = $this->findOrCreateClubFromFixture($fixture, 'home');
            $awayClub = $this->findOrCreateClubFromFixture($fixture, 'away');

            $apiStatus = strtoupper((string) ($fixture['matchStatus'] ?? ''));
            $matchStatus = match (true) {
                $apiStatus === 'FINISHED' => 'finished',
                (bool) ($fixture['matchLive'] ?? false) => 'live',
                default => 'scheduled',
            };

            $kickoff = Carbon::parse($fixture['kickoffUtc'] ?? $fixture['matchDate'])
                ->setTimezone('America/Sao_Paulo');

            $match = GameMatch::updateOrCreate(
                ['external_id' => !empty($fixture['apiId']) ? (int) $fixture['apiId'] : null],
                [
                    'round_id'     => $round->id,
                    'home_club_id' => $homeClub->id,
                    'away_club_id' => $awayClub->id,
                    'kickoff_at'   => $kickoff,
                    'home_score'   => $fixture['homeTeamScore'] !== null ? (int) $fixture['homeTeamScore'] : null,
                    'away_score'   => $fixture['awayTeamScore'] !== null ? (int) $fixture['awayTeamScore'] : null,
                    'status'       => $matchStatus,
                ]
            );

            if ($matchStatus !== 'finished') {
                $this->line("{$homeClub->short_name} x {$awayClub->short_name} ({$matchStatus}) salva.");
                continue;
            }

            $processed = $this->processFixtureStats($fixture, $round, $match, $homeClub, $awayClub);
            $this->line("{$homeClub->short_name} {$match->home_score} x {$match->away_score} {$awayClub->short_name} -> {$processed} registros salvos.");
        }
    }

    protected function processFixtureStats(array $fixture, Round $round, GameMatch $match, Club $homeClub, Club $awayClub): int
    {
        $activeSide = [];   // playerKey => 'home' | 'away'
        $starterSide = [];  // playerKey => 'home' | 'away'
        $scoutsMap = [];    // playerKey => ['G' => 1, ...]

        $homeSystem = (string) ($fixture['homeTeamSystem'] ?? '');
        $awaySystem = (string) ($fixture['awayTeamSystem'] ?? '');

        // 1. Titulares + inferencia de Lateral (LAT) em linha de 4 defensores
        foreach ($fixture['lineups'] ?? [] as $lineup) {
            if (($lineup['type'] ?? '') !== 'starting_lineups' || empty($lineup['playerKey'])) {
                continue;
            }

            $key = (int) $lineup['playerKey'];
            $side = $lineup['team'] ?? 'home';
            $activeSide[$key] = $side;
            $starterSide[$key] = $side;
            $scoutsMap[$key] = [];

            $system = $side === 'home' ? $homeSystem : $awaySystem;
            $posNum = (int) ($lineup['lineupPosition'] ?? 0);

            if (str_starts_with($system, '4-') && in_array($posNum, [2, 5], true)) {
                Player::where('external_id', $key)
                    ->where('position', 'ZAG')
                    ->update(['position' => 'LAT']);
            }
        }

        // 2. Reservas que entraram em campo
        foreach ($fixture['substitutions'] ?? [] as $sub) {
            $ids = array_map('trim', explode('|', (string) ($sub['substitutionPlayerId'] ?? '')));
            if (!empty($ids[1]) && is_numeric($ids[1])) {
                $key = (int) $ids[1];
                $activeSide[$key] = $sub['team'] ?? 'home';
                $scoutsMap[$key] ??= [];
            }
        }

        // 3. Gols, Gols Contra e Assistencias
        foreach ($fixture['events'] ?? [] as $event) {
            if (($event['type'] ?? '') !== 'GOAL') {
                continue;
            }

            $isOwnGoal = str_contains(strtolower((string) ($event['info'] ?? '')), 'own goal');

            foreach (['homeScorerId' => 'home', 'awayScorerId' => 'away'] as $field => $side) {
                if (!empty($event[$field]) && is_numeric($event[$field])) {
                    $key = (int) $event[$field];
                    $activeSide[$key] ??= $side;
                    $code = $isOwnGoal ? 'GC' : 'G';
                    $scoutsMap[$key][$code] = ($scoutsMap[$key][$code] ?? 0) + 1;
                }
            }

            foreach (['homeAssistId' => 'home', 'awayAssistId' => 'away'] as $field => $side) {
                if (!empty($event[$field]) && is_numeric($event[$field])) {
                    $key = (int) $event[$field];
                    $activeSide[$key] ??= $side;
                    $scoutsMap[$key]['A'] = ($scoutsMap[$key]['A'] ?? 0) + 1;
                }
            }
        }

        // 4. Cartoes Amarelos e Vermelhos
        foreach ($fixture['cards'] ?? [] as $card) {
            $code = str_contains(strtolower((string) ($card['card'] ?? '')), 'red') ? 'CV' : 'CA';

            foreach (['homePlayerId' => 'home', 'awayPlayerId' => 'away'] as $field => $side) {
                if (!empty($card[$field]) && is_numeric($card[$field])) {
                    $key = (int) $card[$field];
                    $activeSide[$key] ??= $side;
                    $scoutsMap[$key][$code] = ($scoutsMap[$key][$code] ?? 0) + 1;
                }
            }
        }

        // Garante que atletas presentes na sumula existam na tabela players
        $lineupNames = collect($fixture['lineups'] ?? [])
            ->filter(fn ($l) => !empty($l['playerKey']))
            ->mapWithKeys(fn ($l) => [(int) $l['playerKey'] => $l['lineupPlayer'] ?? 'Atleta']);

        $playersByExt = Player::whereIn('external_id', array_keys($activeSide))
            ->get()
            ->keyBy('external_id');

        foreach ($activeSide as $extId => $side) {
            if (!$playersByExt->has($extId)) {
                $club = $side === 'home' ? $homeClub : $awayClub;
                $created = Player::create([
                    'club_id'             => $club->id,
                    'external_id'         => $extId,
                    'name'                => $lineupNames->get($extId, "Atleta {$extId}"),
                    'position'            => 'MEI',
                    'status'              => 'provavel',
                    'is_available_market' => true,
                ]);
                $playersByExt->put($extId, $created);
            }
        }

        // 5. SG, GS e persistencia por atleta
        $homeGoalsConceded = (int) ($fixture['awayTeamScore'] ?? 0);
        $awayGoalsConceded = (int) ($fixture['homeTeamScore'] ?? 0);

        $starterPointsBySide = ['home' => [], 'away' => []];
        $savedCount = 0;

        foreach ($activeSide as $extId => $side) {
            /** @var Player $player */
            $player = $playersByExt->get($extId);
            $scouts = $scoutsMap[$extId] ?? [];
            $conceded = $side === 'home' ? $homeGoalsConceded : $awayGoalsConceded;

            if ($conceded === 0 && in_array($player->position, ['GOL', 'LAT', 'ZAG'], true)) {
                $scouts['SG'] = 1;
            }

            if ($player->position === 'GOL' && $conceded > 0) {
                $scouts['GS'] = $conceded;
            }

            $points = $this->sumPoints($scouts);
            $this->persistStatAndPrice($player, $round, $match, $scouts, $points);

            if (isset($starterSide[$extId])) {
                $starterPointsBySide[$side][] = $points;
            }

            $savedCount++;
        }

        // 6. Pontuacao dos Tecnicos (media dos titulares do time na partida)
        foreach (['home' => $homeClub, 'away' => $awayClub] as $side => $club) {
            $coach = Player::where('club_id', $club->id)->where('position', 'TEC')->first();
            if ($coach && count($starterPointsBySide[$side]) > 0) {
                $avgCoach = round(array_sum($starterPointsBySide[$side]) / count($starterPointsBySide[$side]), 2);
                $this->persistStatAndPrice($coach, $round, $match, [], $avgCoach);
                $savedCount++;
            }
        }

        return $savedCount;
    }

    protected function sumPoints(array $scouts): float
    {
        $total = 0.0;
        foreach ($scouts as $code => $qty) {
            $total += ($this->scoutWeights[$code] ?? 0.0) * $qty;
        }
        return round($total, 2);
    }

    protected function persistStatAndPrice(Player $player, Round $round, GameMatch $match, array $scouts, float $points): void
    {
        $existingStat = PlayerRoundStat::where('player_id', $player->id)
            ->where('round_id', $round->id)
            ->first();

        // Valorizacao simples proporcional ao desempenho vs preco atual (evita re-aplicar se re-rodar a mesma rodada)
        $variation = 0.0;
        if (!$existingStat) {
            $expected = max(1.5, (float) $player->price * 0.45);
            $variation = round(max(-3.0, min(3.0, ($points - $expected) * 0.25)), 2);
            $newPrice = max(1.00, round((float) $player->price + $variation, 2));
            $player->price = $newPrice;
        } else {
            $variation = (float) $existingStat->price_variation;
        }

        PlayerRoundStat::updateOrCreate(
            [
                'player_id' => $player->id,
                'round_id'  => $round->id,
            ],
            [
                'match_id'        => $match->id,
                'scouts'          => empty($scouts) ? null : $scouts,
                'points'          => $points,
                'price_variation' => $variation,
                'played'          => true,
            ]
        );

        $player->average_points = round((float) PlayerRoundStat::where('player_id', $player->id)->avg('points'), 2);
        $player->save();
    }

    protected function findOrCreateClubFromFixture(array $fixture, string $side): Club
    {
        $teamData = $fixture["{$side}Team"] ?? [];
        $extId = !empty($teamData['apiId']) ? (int) $teamData['apiId'] : null;
        $name = $fixture["{$side}TeamName"] ?? ($teamData['name'] ?? 'Clube');
        $badge = $fixture[$side === 'home' ? 'teamHomeBadge' : 'teamAwayBadge'] ?? ($teamData['badge'] ?? null);

        if ($extId) {
            return Club::firstOrCreate(
                ['external_id' => $extId],
                [
                    'name'       => $name,
                    'short_name' => $this->resolveShortName($name),
                    'badge_url'  => $badge,
                ]
            );
        }

        return Club::firstOrCreate(
            ['name' => $name],
            [
                'short_name' => $this->resolveShortName($name),
                'badge_url'  => $badge,
            ]
        );
    }

    protected function mapPosition(?string $apiType): string
    {
        return match (strtolower((string) $apiType)) {
            'goalkeepers' => 'GOL',
            'defenders'   => 'ZAG',
            'midfielders' => 'MEI',
            'forwards'    => 'ATA',
            default       => 'MEI',
        };
    }

    protected function resolveShortName(string $name): string
    {
        $map = [
            'athletico'    => 'CAP',
            'atletico-mg'  => 'CAM',
            'atletico mg'  => 'CAM',
            'bahia'        => 'BAH',
            'botafogo'     => 'BOT',
            'bragantino'   => 'RBB',
            'chapecoense'  => 'CHA',
            'corinthians'  => 'COR',
            'coritiba'     => 'CFC',
            'cruzeiro'     => 'CRU',
            'flamengo'     => 'FLA',
            'fluminense'   => 'FLU',
            'gremio'       => 'GRE',
            'internacional'=> 'INT',
            'mirassol'     => 'MIR',
            'palmeiras'    => 'PAL',
            'remo'         => 'REM',
            'santos'       => 'SAN',
            'sao paulo'    => 'SAO',
            'vasco'        => 'VAS',
            'vitoria'      => 'VIT',
        ];

        $normalized = Str::ascii(strtolower($name));
        foreach ($map as $needle => $abbr) {
            if (str_contains($normalized, $needle)) {
                return $abbr;
            }
        }

        return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $normalized), 0, 3));
    }
}