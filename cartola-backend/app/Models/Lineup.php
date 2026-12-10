<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lineup extends Model
{
    protected $fillable = [
        'fantasy_team_id', 'round_id', 'formation',
        'captain_player_id', 'total_cost', 'total_points',
    ];

    protected function casts(): array
    {
        return [
            'total_cost' => 'decimal:2',
            'total_points' => 'decimal:2',
        ];
    }

    public function fantasyTeam()
    {
        return $this->belongsTo(FantasyTeam::class);
    }

    public function round()
    {
        return $this->belongsTo(Round::class);
    }

    public function captain()
    {
        return $this->belongsTo(Player::class, 'captain_player_id');
    }

    public function players()
    {
        return $this->belongsToMany(Player::class, 'lineup_players')
            ->withPivot(['is_starter', 'bench_order'])
            ->withTimestamps();
    }
}