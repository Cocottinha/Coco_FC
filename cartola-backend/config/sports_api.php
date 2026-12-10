<?php

return [
    'base_url' => env('SPORTS_API_BASE_URL', 'https://v3.football.api-sports.io'),
    'api_key' => env('SPORTS_API_KEY'),
    'league_id' => (int) env('SPORTS_API_LEAGUE_ID', 71),
    'season' => (int) env('SPORTS_API_SEASON', 2026),
];