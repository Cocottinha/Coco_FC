<?php

namespace App\Services\SportsApi;

use App\Enums\PlayerPosition;
use App\Enums\PlayerStatus;
use App\Models\Club;
use App\Enums\RoundStatus;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Round;
use App\Services\Scoring\ScoutCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FootballApiService
{
    public function __construct(
        private readonly ScoutCalculatorService $calculator
    ) {}

    private function client(): PendingRequest
    {
        $apiKey = config('sports_api.api_key');

        if (empty($apiKey)) {
            throw new RuntimeException('SPORTS_API_KEY não configurada no arquivo .env.');
        }

        return Http::baseUrl(config('sports_api.base_url'))
            ->withHeaders(['x-apisports-key' => $apiKey])
            ->timeout(20)
            ->retry(2, 500);
    }

    /**
     * 1. Sincroniza os 20 clubes da Série A e seus elencos completos.
     */
    public function syncTeamsAndSquads(bool $onlyMissing = true): array
    {
        $leagueId = config('sports_api.league_id');
        $season = config('sports_api.season');

        $response = $this->client()->get('/teams', [
            'league' => $leagueId,
            'season' => $season,
        ])->throw()->json('response', []);

        $clubsCount = 0;
        $playersCount = 0;

        foreach ($response as $item) {
            $teamData = $item['team'];

            $club = Club::updateOrCreate(
                ['external_id' => $teamData['id']],
                [
                    'name' => $teamData['name'],
                    'short_name' => $teamData['code'] ?: strtoupper(substr($teamData['name'], 0, 3)),
                    'badge_url' => $teamData['logo'] ?? null,
                ]
            );
            $clubsCount++;

            // Pula clubes que já tiveram elenco importado para não gastar cota à toa
            if ($onlyMissing && $club->players()->exists()) {
                continue;
            }

            // Respeita o limite de 10 req/min do plano Free
            sleep(7);

            $squadResponse = $this->client()->get('/players/squads', [
                'team' => $teamData['id'],
            ])->throw()->json('response.0.players', []);

            foreach ($squadResponse as $p) {
                $existing = Player::where('external_id', $p['id'])->first();

                if ($existing) {
                    $existing->update([
                        'club_id' => $club->id,
                        'name' => $p['name'],
                        'is_available_market' => true,
                    ]);
                } else {
                    Player::updateOrCreate(
                        ['external_id' => $p['id']],
                        [
                            'club_id' => $club->id,
                            'name' => $p['name'],
                            'position' => $this->mapPosition($p['position'] ?? 'Midfielder'),
                            'price' => 6.00,
                            'status' => PlayerStatus::PROVAVEL,
                            'is_available_market' => true,
                        ]
                    );
                }

                $playersCount++;
            }

            // Pausa antes de buscar o técnico do mesmo clube
            sleep(7);

            $coachResponse = $this->client()->get('/coachs', [
                'team' => $teamData['id'],
            ])->throw()->json('response.0');

            if (! empty($coachResponse['id'])) {
                $existingCoach = Player::where('external_id', $coachResponse['id'])->first();

                if ($existingCoach) {
                    $existingCoach->update([
                        'club_id' => $club->id,
                        'name' => $coachResponse['name'],
                        'is_available_market' => true,
                    ]);
                } else {
                    Player::updateOrCreate(
                        ['external_id' => $coachResponse['id']],
                        [
                            'club_id' => $club->id,
                            'name' => $coachResponse['name'],
                            'position' => PlayerPosition::TEC,
                            'price' => 8.00,
                            'status' => PlayerStatus::PROVAVEL,
                            'is_available_market' => true,
                        ]
                    );
                }

                $playersCount++;
            }
        }

        return ['clubs' => $clubsCount, 'players' => $playersCount];
    }

    /**
     * 2. Sincroniza as rodadas e confrontos da temporada.
     */
    public function syncFixtures(): int
    {
        $leagueId = config('sports_api.league_id');
        $season = config('sports_api.season');

        $fixtures = $this->client()->get('/fixtures', [
            'league' => $leagueId,
            'season' => $season,
        ])->throw()->json('response', []);

        $clubsByExternal = Club::pluck('id', 'external_id');
        $synced = 0;

        foreach ($fixtures as $item) {
            $fixture = $item['fixture'];
            $league = $item['league'];
            $teams = $item['teams'];
            $goals = $item['goals'];

            $homeId = $clubsByExternal[$teams['home']['id']] ?? null;
            $awayId = $clubsByExternal[$teams['away']['id']] ?? null;

            if (! $homeId || ! $awayId) {
                continue;
            }

            // Extrai o número da rodada de strings como "Regular Season - 12"
            preg_match('/(\d+)/', $league['round'] ?? '', $matches);
            $roundNumber = isset($matches[1]) ? (int) $matches[1] : null;

            if (! $roundNumber) {
                continue;
            }

            $kickoff = Carbon::parse($fixture['date'])->setTimezone(config('app.timezone'));

            $round = Round::firstOrCreate(
    ['number' => $roundNumber],
    [
        'name' => "Rodada {$roundNumber}",
        'market_opens_at' => $kickoff->copy()->subDays(4),
        'market_closes_at' => $kickoff->copy()->subMinutes(1),
        'status' => RoundStatus::ABERTA,
    ]
);

            // Se aparecer um jogo mais cedo na mesma rodada, ajusta o fechamento do mercado
            if ($round->status->value === 'aberta' && $kickoff->copy()->subMinutes(1)->lt($round->market_closes_at)) {
                $round->update(['market_closes_at' => $kickoff->copy()->subMinutes(1)]);
            }

            GameMatch::updateOrCreate(
                ['external_id' => $fixture['id']],
                [
                    'round_id' => $round->id,
                    'home_club_id' => $homeId,
                    'away_club_id' => $awayId,
                    'kickoff_at' => $kickoff,
                    'home_score' => $goals['home'],
                    'away_score' => $goals['away'],
                    'status' => $this->mapMatchStatus($fixture['status']['short'] ?? 'NS'),
                ]
            );

            $synced++;
        }

        return $synced;
    }

    /**
     * 3. Busca as estatísticas individuais de uma partida e alimenta os Scouts.
     */
    public function syncMatchPlayerStats(GameMatch $match): int
{
    if (! $match->external_id) {
        return 0;
    }

    $match->loadMissing(['homeClub', 'round']);

    $fixtureData = $this->client()->get('/fixtures', [
        'id' => $match->external_id,
    ])->throw()->json('response.0');

    if (! $fixtureData) {
        return 0;
    }

    $homeGoals = $fixtureData['goals']['home'];
    $awayGoals = $fixtureData['goals']['away'];
    $mappedStatus = $this->mapMatchStatus($fixtureData['fixture']['status']['short'] ?? 'NS');

    $match->update([
        'home_score' => $homeGoals,
        'away_score' => $awayGoals,
        'status' => $mappedStatus,
    ]);

    // Fecha o mercado imediatamente caso a partida já esteja ao vivo ou finalizada
    if (in_array($mappedStatus, ['live', 'finished'], true) && $match->round?->status === \App\Enums\RoundStatus::ABERTA) {
        $match->round->update(['status' => \App\Enums\RoundStatus::EM_ANDAMENTO]);
    }

    // Carrega todos os atletas indexados por external_id em 1 única query
    $playersByExternal = Player::whereNotNull('external_id')
        ->get()
        ->keyBy('external_id');


    $processed = 0;

    foreach ($fixtureData['players'] ?? [] as $teamBlock) {
        $teamExternalId = $teamBlock['team']['id'];
        $isHome = ($match->homeClub->external_id === $teamExternalId);
        $goalsConceded = $isHome ? (int) $awayGoals : (int) $homeGoals;

        foreach ($teamBlock['players'] ?? [] as $playerBlock) {
            $extPlayerId = $playerBlock['player']['id'];
            $player = $playersByExternal->get($extPlayerId);

            if (! $player) {
                continue;
            }

            $stats = $playerBlock['statistics'][0] ?? null;
            $minutesPlayed = (int) ($stats['games']['minutes'] ?? 0);

            if (! $stats || $minutesPlayed === 0) {
                continue;
            }

            $scouts = $this->translateApiStatsToScouts(
                stats: $stats,
                player: $player,
                goalsConceded: $goalsConceded,
                matchFinished: $mappedStatus === 'finished'
            );

            $this->calculator->recordPlayerStats(
                player: $player,
                roundId: $match->round_id,
                scouts: $scouts,
                played: true,
                matchId: $match->id
            );

            $processed++;
        }
    }

    return $processed;
}
    /**
     * Converte o payload de estatísticas da API-Football para os códigos do config/fantasy.php.
     */
    private function translateApiStatsToScouts(
        array $stats,
        Player $player,
        int $goalsConceded,
        bool $matchFinished
    ): array {
        $scouts = [
            'G'  => (int) ($stats['goals']['total'] ?? 0),
            'A'  => (int) ($stats['goals']['assists'] ?? 0),
            'FD' => (int) ($stats['shots']['on'] ?? 0),
            'FF' => max(0, (int) ($stats['shots']['total'] ?? 0) - (int) ($stats['shots']['on'] ?? 0)),
            'FS' => (int) ($stats['fouls']['drawn'] ?? 0),
            'FC' => (int) ($stats['fouls']['committed'] ?? 0),
            'DS' => (int) ($stats['tackles']['total'] ?? 0),
            'CA' => (int) ($stats['cards']['yellow'] ?? 0),
            'CV' => (int) ($stats['cards']['red'] ?? 0),
            'DE' => (int) ($stats['goals']['saves'] ?? 0),
            'DP' => (int) ($stats['penalty']['saved'] ?? 0),
            'PP' => (int) ($stats['penalty']['missed'] ?? 0),
            'PC' => (int) ($stats['penalty']['committed'] ?? 0),
            'PS' => (int) ($stats['penalty']['won'] ?? 0),
            'I'  => (int) ($stats['offsides'] ?? 0),
        ];

        // Gols sofridos pelo goleiro
        if ($player->position === PlayerPosition::GOL && $goalsConceded > 0) {
            $scouts['GS'] = $goalsConceded;
        }

        // Bônus de Saldo de Gols (SG) ao término da partida sem sofrer gols
        if (
            $matchFinished &&
            $goalsConceded === 0 &&
            in_array($player->position->value, config('fantasy.clean_sheet_positions', []), true)
        ) {
            $scouts['SG'] = 1;
        }

        // Remove scouts zerados para manter o JSONB enxuto
        return array_filter($scouts, fn ($val) => $val > 0);
    }

    private function mapPosition(string $apiPosition): PlayerPosition
    {
        return match ($apiPosition) {
            'Goalkeeper' => PlayerPosition::GOL,
            'Defender'   => PlayerPosition::ZAG, // O Admin pode refinar para LAT no painel
            'Midfielder' => PlayerPosition::MEI,
            'Attacker'   => PlayerPosition::ATA,
            default      => PlayerPosition::MEI,
        };
    }

    private function mapMatchStatus(string $short): string
{
    return match (strtoupper($short)) {
        'FT', 'AET', 'PEN', 'AWD', 'WO' => 'finished',
        '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE' => 'live',
        'PST', 'CANC', 'ABD' => 'postponed',
        default => 'scheduled',
    };
}
}