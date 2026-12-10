<?php

namespace Database\Seeders;

use App\Enums\PlayerPosition;
use App\Enums\PlayerStatus;
use App\Enums\RoundStatus;
use App\Models\Club;
use App\Models\FantasyTeam;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Round;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InitialGameSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Usuário Admin
        User::updateOrCreate(
            ['email' => 'admin@cocofc.com'],
            [
                'name' => 'Admin CocoFC',
                'password' => Hash::make('password123'),
                'is_admin' => true,
            ]
        );

        // 2. Usuário Jogador de Teste + Time Fantasy
        $playerUser = User::updateOrCreate(
            ['email' => 'lucas@cocofc.com'],
            [
                'name' => 'Lucas Cotta',
                'password' => Hash::make('password123'),
                'is_admin' => false,
            ]
        );

        FantasyTeam::updateOrCreate(
            ['user_id' => $playerUser->id],
            [
                'name' => 'Coco FC',
                'slug' => Str::slug('Coco FC'),
                'patrimony' => 100.00,
                'badge_config' => [
                    'shape' => 'shield',
                    'primary_color' => '#10b981',
                    'secondary_color' => '#0f172a',
                ],
            ]
        );

        // 3. Clubes Reais
        $flamengo = Club::updateOrCreate(
            ['short_name' => 'FLA'],
            [
                'external_id' => 127,
                'name' => 'Flamengo',
                'badge_url' => null,
            ]
        );

        $palmeiras = Club::updateOrCreate(
            ['short_name' => 'PAL'],
            [
                'external_id' => 121,
                'name' => 'Palmeiras',
                'badge_url' => null,
            ]
        );

        // 4. Elencos (14 atletas por clube: 2 GOL, 2 LAT, 3 ZAG, 3 MEI, 3 ATA, 1 TEC)
        $squads = [
            $flamengo->id => [
                ['name' => 'Rossi', 'position' => PlayerPosition::GOL, 'price' => 9.50, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Matheus Cunha', 'position' => PlayerPosition::GOL, 'price' => 4.00, 'status' => PlayerStatus::NULO, 'available' => false],
                ['name' => 'Wesley', 'position' => PlayerPosition::LAT, 'price' => 8.20, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Ayrton Lucas', 'position' => PlayerPosition::LAT, 'price' => 8.80, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Léo Ortiz', 'position' => PlayerPosition::ZAG, 'price' => 10.50, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Léo Pereira', 'position' => PlayerPosition::ZAG, 'price' => 9.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Fabrício Bruno', 'position' => PlayerPosition::ZAG, 'price' => 7.50, 'status' => PlayerStatus::DUVIDA, 'available' => true],
                ['name' => 'De La Cruz', 'position' => PlayerPosition::MEI, 'price' => 12.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Arrascaeta', 'position' => PlayerPosition::MEI, 'price' => 15.50, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Gerson', 'position' => PlayerPosition::MEI, 'price' => 13.20, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Pedro', 'position' => PlayerPosition::ATA, 'price' => 16.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Bruno Henrique', 'position' => PlayerPosition::ATA, 'price' => 10.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Everton Cebolinha', 'position' => PlayerPosition::ATA, 'price' => 8.50, 'status' => PlayerStatus::CONTUNDIDO, 'available' => false],
                ['name' => 'Filipe Luís', 'position' => PlayerPosition::TEC, 'price' => 11.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
            ],
            $palmeiras->id => [
                ['name' => 'Weverton', 'position' => PlayerPosition::GOL, 'price' => 10.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Marcelo Lomba', 'position' => PlayerPosition::GOL, 'price' => 3.50, 'status' => PlayerStatus::NULO, 'available' => false],
                ['name' => 'Marcos Rocha', 'position' => PlayerPosition::LAT, 'price' => 7.80, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Piquerez', 'position' => PlayerPosition::LAT, 'price' => 11.20, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Gustavo Gómez', 'position' => PlayerPosition::ZAG, 'price' => 12.50, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Murilo', 'position' => PlayerPosition::ZAG, 'price' => 9.80, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Vitor Reis', 'position' => PlayerPosition::ZAG, 'price' => 6.00, 'status' => PlayerStatus::DUVIDA, 'available' => true],
                ['name' => 'Raphael Veiga', 'position' => PlayerPosition::MEI, 'price' => 14.80, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Aníbal Moreno', 'position' => PlayerPosition::MEI, 'price' => 9.40, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Richard Ríos', 'position' => PlayerPosition::MEI, 'price' => 8.90, 'status' => PlayerStatus::SUSPENSO, 'available' => false],
                ['name' => 'Estêvão', 'position' => PlayerPosition::ATA, 'price' => 15.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Flaco López', 'position' => PlayerPosition::ATA, 'price' => 10.80, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Rony', 'position' => PlayerPosition::ATA, 'price' => 7.20, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
                ['name' => 'Abel Ferreira', 'position' => PlayerPosition::TEC, 'price' => 12.00, 'status' => PlayerStatus::PROVAVEL, 'available' => true],
            ],
        ];

        foreach ($squads as $clubId => $players) {
            foreach ($players as $playerData) {
                Player::updateOrCreate(
                    [
                        'club_id' => $clubId,
                        'name' => $playerData['name'],
                    ],
                    [
                        'position' => $playerData['position'],
                        'price' => $playerData['price'],
                        'average_points' => 0.00,
                        'status' => $playerData['status'],
                        'is_available_market' => $playerData['available'],
                    ]
                );
            }
        }

        // 5. Rodada 1 Aberta (fechamento em 3 dias às 15:59)
        $round = Round::updateOrCreate(
            ['number' => 1],
            [
                'name' => 'Rodada 1',
                'market_opens_at' => now(),
                'market_closes_at' => now()->addDays(3)->setTime(15, 59, 0),
                'status' => RoundStatus::ABERTA,
            ]
        );

        // 6. Partida da Rodada 1
        GameMatch::updateOrCreate(
            [
                'round_id' => $round->id,
                'home_club_id' => $flamengo->id,
                'away_club_id' => $palmeiras->id,
            ],
            [
                'kickoff_at' => now()->addDays(3)->setTime(16, 0, 0),
                'status' => 'scheduled',
            ]
        );
    }
}