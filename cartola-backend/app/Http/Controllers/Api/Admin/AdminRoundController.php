<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\RoundStatus;
use App\Http\Controllers\Controller;
use App\Models\Round;
use App\Services\Scoring\MarketValuationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminRoundController extends Controller
{
    public function __construct(
        private readonly MarketValuationService $valuationService
    ) {}

    public function index(): JsonResponse
    {
        // Fecha automaticamente no banco qualquer rodada aberta cujo horário já venceu
        Round::where('status', RoundStatus::ABERTA)
            ->where('market_closes_at', '<=', now())
            ->update(['status' => RoundStatus::EM_ANDAMENTO]);

        return response()->json([
            'rounds' => Round::orderByDesc('number')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'number' => ['required', 'integer', 'unique:rounds,number'],
            'name' => ['required', 'string', 'max:60'],
            'market_opens_at' => ['nullable', 'date'],
            'market_closes_at' => ['required', 'date', 'after:now'],
        ]);

        $round = Round::create([
            ...$validated,
            'market_opens_at' => $validated['market_opens_at'] ?? now(),
            'status' => RoundStatus::ABERTA,
        ]);

        return response()->json(['round' => $round], 201);
    }

    public function update(Request $request, Round $round): JsonResponse
    {
        $validated = $request->validate([
            'market_closes_at' => ['sometimes', 'date'],
            'status' => ['sometimes', Rule::enum(RoundStatus::class)],
        ]);

        $previousStatus = $round->status;
        $round->update($validated);

        // Dispara valorização apenas na transição para ENCERRADA (evita duplicar se salvar 2x)
        if (
            $previousStatus !== RoundStatus::ENCERRADA &&
            $round->status === RoundStatus::ENCERRADA
        ) {
            $this->valuationService->closeRoundAndValuate($round);
        }

        return response()->json([
            'message' => 'Rodada atualizada com sucesso.',
            'round' => $round,
        ]);
    }
    public function finish(
    \App\Models\Round $round,
    \App\Services\Scoring\ValuationService $valuationService
): \Illuminate\Http\JsonResponse {
    if ($round->status === \App\Enums\RoundStatus::ENCERRADA) {
        return response()->json([
            'message' => 'Esta rodada já foi encerrada.',
        ], 422);
    }

    $valuationService->processRoundValuation($round);

    $round->update([
        'status' => \App\Enums\RoundStatus::ENCERRADA,
    ]);

    return response()->json([
        'message' => "{$round->name} encerrada e valorização calculada com sucesso!",
        'round' => $round->fresh(),
    ]);
}
}