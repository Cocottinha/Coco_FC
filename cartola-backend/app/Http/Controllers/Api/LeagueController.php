<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FantasyTeam;
use App\Models\League;
use App\Models\Round;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LeagueController extends Controller
{
    /**
     * Garante que o usuário autenticado tenha um FantasyTeam (evita null no Admin).
     */
    private function resolveTeam(Request $request): FantasyTeam
    {
        $user =$request->user();

        if (! $user->fantasyTeam) {$user->setRelation('fantasyTeam', FantasyTeam::create([
                'user_id' => $user->id,
                'name' => "{$user->name} FC",
                'patrimony' => 100.00,
            ]));
        }

        return $user->fantasyTeam;
    }

    /**
     * Lista as ligas em que o usuário participa e as ligas públicas disponíveis.
     */
    public function index(Request $request): JsonResponse
    {
        $team = $this->resolveTeam($request);

        $myLeagues =$team->leagues()
            ->withCount('members')
            ->with('owner:id,name')
            ->orderBy('name')
            ->get();

        $publicLeagues = League::where('is_public', true)
            ->whereDoesntHave('members', fn ($q) => $q->where('fantasy_team_id',$team->id))
            ->withCount('members')
            ->with('owner:id,name')
            ->orderByDesc('members_count')
            ->limit(20)
            ->get();

        return response()->json([
            'my_leagues' => $myLeagues,
            'public_leagues' => $publicLeagues,
        ]);
    }

    /**
     * Cria uma nova liga e inscreve automaticamente o time do criador.
     */
    public function store(Request $request): JsonResponse
    {
        $validated =$request->validate([
            'name' => ['required', 'string', 'min:3', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_public' => ['required', 'boolean'],
        ]);

        $team =$this->resolveTeam($request);$currentRoundNumber = Round::max('number') ?? 1;

        $league = DB::transaction(function () use ($request, $validated,$team, $currentRoundNumber) {$league = League::create([
                'owner_id' => $request->user()->id,
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'invite_code' => $this->generateUniqueInviteCode(),
                'is_public' => $validated['is_public'],
            ]);

            $league->members()->attach($team->id, [
                'joined_round_number' => $currentRoundNumber,
                'joined_at' => now(),
            ]);

            return $league;
        });

        return response()->json([
            'message' => 'Liga criada com sucesso!',
            'league' => $league->loadCount('members'),
        ], 201);
    }

    /**
     * Entrar em uma liga pública pelo ID ou em uma privada pelo invite_code.
     */
    public function join(Request $request): JsonResponse
    {
        $validated =$request->validate([
            'league_id' => ['nullable', 'integer', 'exists:leagues,id'],
            'invite_code' => ['nullable', 'string', 'size:8'],
        ]);

        if (empty($validated['league_id']) && empty($validated['invite_code'])) {
            throw ValidationException::withMessages([
                'invite_code' => ['Informe o código de convite ou selecione uma liga pública.'],
            ]);
        }

        $league = ! empty($validated['invite_code'])
            ? League::where('invite_code', strtoupper($validated['invite_code']))->first()
            : League::where('id', $validated['league_id'])->where('is_public', true)->first();

        if (! $league) {
            throw ValidationException::withMessages([
                'invite_code' => ['Liga não encontrada ou código de convite inválido.'],
            ]);
        }

        $team = $this->resolveTeam($request);

        if ($league->members()->where('fantasy_team_id',$team->id)->exists()) {
            return response()->json([
                'message' => 'Seu time já participa desta liga.',
                'league' => $league,
            ]);
        }

        $currentRoundNumber = Round::max('number') ?? 1;

        $league->members()->attach($team->id, [
            'joined_round_number' => $currentRoundNumber,
            'joined_at' => now(),
        ]);

        return response()->json([
            'message' => "Você entrou na liga {$league->name}!",
            'league' => $league->loadCount('members'),
        ]);
    }

    /**
     * Exibe os detalhes da liga e o ranking (geral ou filtrado por rodada).
     */
    public function show(Request $request, League $league): JsonResponse
{
    $team = $this->resolveTeam($request);
    $isMember = $league->members()->where('fantasy_team_id', $team->id)->exists();

    if (! $league->is_public && ! $isMember) {
        return response()->json([
            'message' => 'Esta liga é privada. Entre utilizando o código de convite.',
        ], 403);
    }

    $roundId = $request->integer('round_id');
    $sort = $request->query('sort');

    if ($roundId && $sort !== 'patrimony') {
        $rankingQuery = DB::table('league_members')
            ->join('fantasy_teams', 'fantasy_teams.id', '=', 'league_members.fantasy_team_id')
            ->join('users', 'users.id', '=', 'fantasy_teams.user_id')
            ->leftJoin('lineups', function ($join) use ($roundId) {
                $join->on('lineups.fantasy_team_id', '=', 'fantasy_teams.id')
                    ->where('lineups.round_id', '=', $roundId);
            })
            ->where('league_members.league_id', $league->id)
            ->select([
                'fantasy_teams.id as team_id',
                'fantasy_teams.name as team_name',
                'fantasy_teams.badge_config',
                'fantasy_teams.patrimony',
                'users.name as owner_name',
                DB::raw('COALESCE(lineups.total_points, 0) as points'),
            ]);
    } else {
        $rankingQuery = DB::table('league_members')
            ->join('fantasy_teams', 'fantasy_teams.id', '=', 'league_members.fantasy_team_id')
            ->join('users', 'users.id', '=', 'fantasy_teams.user_id')
            ->leftJoin('lineups', 'lineups.fantasy_team_id', '=', 'fantasy_teams.id')
            ->leftJoin('rounds', 'rounds.id', '=', 'lineups.round_id')
            ->where('league_members.league_id', $league->id)
            ->groupBy([
                'fantasy_teams.id',
                'fantasy_teams.name',
                'fantasy_teams.patrimony',
                'users.name',
            ])
            ->select([
                    'fantasy_teams.id as team_id',
                    'fantasy_teams.name as team_name',
                    DB::raw('MAX(fantasy_teams.badge_config) as badge_config'),
                    'fantasy_teams.patrimony',
                    'users.name as owner_name',
                    DB::raw('COALESCE(SUM(lineups.total_points), 0) as points'),
                ]);
    }

    if ($sort === 'patrimony') {
        $rankingQuery
            ->orderByDesc('fantasy_teams.patrimony')
            ->orderByDesc('points');
    } else {
        $rankingQuery
            ->orderByDesc('points')
            ->orderByDesc('fantasy_teams.patrimony');
    }

    $ranking = $rankingQuery->get()->values()->map(function ($row, $index) {
        $row->rank = $index + 1;
        $row->points = (float) $row->points;
        $row->patrimony = (float) $row->patrimony;
        $row->badge_config = is_string($row->badge_config)
            ? json_decode($row->badge_config, true)
            : $row->badge_config;

        return $row;
    });

    return response()->json([
        'league' => $league->load('owner:id,name'),
        'is_member' => $isMember,
        'rounds' => Round::orderByDesc('number')->get(['id', 'number', 'name', 'status']),
        'ranking' => $ranking,
    ]);
}

    /**
     * Sair de uma liga (impede o dono de sair sem excluir).
     */
    public function leave(Request $request, League$league): JsonResponse
    {
        if ($league->owner_id ===$request->user()->id) {
            return response()->json([
                'message' => 'O criador da liga não pode sair dela. Exclua a liga se desejar encerrá-la.',
            ], 422);
        }

        $team = $this->resolveTeam($request);
        $league->members()->detach($team->id);

        return response()->json([
            'message' => 'Você saiu da liga.',
        ]);
    }

    private function generateUniqueInviteCode(): string
    {
        do {
            $code = strtoupper(Str::random(8)); } while (League::where('invite_code',$code)->exists());

        return $code;
    }
}