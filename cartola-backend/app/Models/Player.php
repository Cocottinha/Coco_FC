<?php

namespace App\Models;

use App\Enums\PlayerPosition;
use App\Enums\PlayerStatus;
use Illuminate\Database\Eloquent\Model;

class Player extends Model
{
    protected $fillable = [
        'club_id', 'external_id', 'name', 'position',
        'price', 'average_points', 'status', 'is_available_market',
    ];

    protected function casts(): array
    {
        return [
            'position' => PlayerPosition::class,
            'status' => PlayerStatus::class,
            'price' => 'decimal:2',
            'average_points' => 'decimal:2',
            'is_available_market' => 'boolean',
        ];
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function roundStats()
    {
        return $this->hasMany(PlayerRoundStat::class);
    }
}