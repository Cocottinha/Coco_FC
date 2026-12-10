<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FantasyTeam extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'badge_config',
        'patrimony',
    ];

    protected $casts = [
        'badge_config' => 'array',
        'patrimony' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (FantasyTeam $team) {
            if (empty($team->slug)) {
                $baseSlug = Str::slug($team->name);
                $slug = $baseSlug;
                $counter = 1;

                while (static::where('slug', $slug)->exists()) {
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $team->slug = $slug;
            }

            if (empty($team->badge_config)) {
                $team->badge_config = [
                    'shape' => 'shield',
                    'primary_color' => '#10b981',
                    'secondary_color' => '#0f172a',
                ];
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lineups(): HasMany
    {
        return $this->hasMany(Lineup::class);
    }

    public function leagues(): BelongsToMany
    {
        return $this->belongsToMany(League::class, 'league_members')
            ->withPivot(['joined_round_number', 'joined_at']);
    }
}