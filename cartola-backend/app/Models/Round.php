<?php

namespace App\Models;

use App\Enums\RoundStatus;
use Illuminate\Database\Eloquent\Model;

class Round extends Model
{
    protected $fillable = ['number', 'name', 'market_opens_at', 'market_closes_at', 'status'];

    protected function casts(): array
    {
        return [
            'market_opens_at' => 'datetime',
            'market_closes_at' => 'datetime',
            'status' => RoundStatus::class,
        ];
    }

    public function isMarketOpen(): bool
    {
        return $this->status === RoundStatus::ABERTA && now()->lt($this->market_closes_at);
    }

    public function matches()
    {
        return $this->hasMany(GameMatch::class);
    }
}