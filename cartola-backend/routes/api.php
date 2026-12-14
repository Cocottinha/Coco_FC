<?php

use App\Http\Controllers\Api\Admin\AdminPlayerController;
use App\Http\Controllers\Api\Admin\AdminRoundController;
use App\Http\Controllers\Api\Admin\AdminScoutController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LeagueController;
use App\Http\Controllers\Api\LineupController;
use App\Http\Controllers\Api\MarketController;
use App\Models\Round;
use App\Services\SportsApi\FootballApiService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\FantasyTeamController;

// Rotas Públicas
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::get('/market/status', [MarketController::class, 'status']);
Route::get('/market/players', [MarketController::class, 'players']);
Route::get('/market/players/{player}/scouts', [MarketController::class, 'playerScouts']);

// Rotas Autenticadas
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::patch('/team/badge', [\App\Http\Controllers\Api\FantasyTeamController::class, 'updateBadge']);
    // Escalação do Usuário
    // Permite ver o resumo do próprio time ou de qualquer time da liga em uma rodada
    Route::get('/rounds/latest-played/summary', [LineupController::class, 'latestPlayedSummary']);
    Route::get('/rounds/{round}/summary', [LineupController::class, 'roundSummary']);
    Route::get('/lineup/current', [LineupController::class, 'current']);
    Route::post('/lineup', [LineupController::class, 'store']);
    Route::get('/lineup/history', [LineupController::class, 'history']);
    // Ligas & Rodadas
    Route::prefix('leagues')->group(function () {
        Route::get('/', [LeagueController::class, 'index']);
        Route::post('/', [LeagueController::class, 'store']);
        Route::post('/join', [LeagueController::class, 'join']);
        Route::get('/{league}', [LeagueController::class, 'show']);
        Route::delete('/{league}/leave', [LeagueController::class, 'leave']);
    });

    Route::get('/rounds', fn () => response()->json([
        'rounds' => Round::orderBy('number')->get(['id', 'number', 'name', 'status']),
    ]));

    // Painel Admin
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('/players', [AdminPlayerController::class, 'index']);
        Route::post('/players/bulk-status', [AdminPlayerController::class, 'bulkUpdateStatus']);
        Route::patch('/players/{player}', [AdminPlayerController::class, 'update']);
        Route::patch('/players/{player}/position', [AdminPlayerController::class, 'updatePosition']);
        Route::get('/rounds/{round}/scouts', [AdminScoutController::class, 'index']);
        Route::post('/rounds/{round}/scouts', [AdminScoutController::class, 'store']);
        Route::post('/scouts', [AdminScoutController::class, 'store']);

        Route::get('/rounds', [AdminRoundController::class, 'index']);
        Route::post('/rounds', [AdminRoundController::class, 'store']);
        Route::post('/rounds/{round}/finish', [AdminRoundController::class, 'finish']);
        Route::patch('/rounds/{round}', [AdminRoundController::class, 'update']);

        Route::post('/sync/brasileirao', function (FootballApiService $api) {
            $teams = $api->syncTeamsAndSquads();
            $fixtures = $api->syncFixtures();

            return response()->json([
                'message' => 'Sincronização concluída!',
                'data' => [...$teams, 'fixtures' => $fixtures],
            ]);
        });

        Route::post('/sync/stats', function () {
            Artisan::call('sports:sync-stats');

            return response()->json([
                'message' => 'Scouts das partidas atualizados!',
                'output' => Artisan::output(),
            ]);
        });
    });
});