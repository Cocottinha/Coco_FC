<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlayerRoundStat extends Model
{
    protected $fillable = ['player_id', 'round_id', 'match_id', 'scouts', 'points', 'played'];

    protected function casts(): array
    {
        return [
            'scouts' => 'array',
            'points' => 'decimal:2',
            'played' => 'boolean',
        ];
    }

    public function player()
    {
        return $this->belongsTo(Player::class);
    }

    public function round()
    {
        return $this->belongsTo(Round::class);
    }
}