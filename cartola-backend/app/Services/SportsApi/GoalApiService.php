<?php

namespace App\Services\SportsApi;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;

class GoalApiService
{
    protected function client(): PendingRequest
    {
        return Http::baseUrl(config('services.goal_api.base_url'))
            ->withToken(config('services.goal_api.key'))
            ->acceptJson()
            ->timeout(15);
    }

    public function get(string $endpoint, array $query = []): array
    {
        $response = $this->client()->get($endpoint, $query);

        $response->throw();

        return $response->json();
    }
}