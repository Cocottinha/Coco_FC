<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class League extends Model
{
    protected $fillable = ['owner_id', 'name', 'description', 'invite_code', 'is_public'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members()
    {
        return $this->belongsToMany(FantasyTeam::class, 'league_members')
            ->withPivot(['joined_round_number', 'joined_at'])
            ->withTimestamps();
    }
}