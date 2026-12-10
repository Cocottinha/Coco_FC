<?php

namespace App\Http\Requests;

use App\Enums\PlayerPosition;
use App\Models\Player;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreLineupRequest extends FormRequest
{
    public const FORMATIONS = [
        '4-3-3' => ['GOL' => 1, 'LAT' => 2, 'ZAG' => 2, 'MEI' => 3, 'ATA' => 3, 'TEC' => 1],
        '4-4-2' => ['GOL' => 1, 'LAT' => 2, 'ZAG' => 2, 'MEI' => 4, 'ATA' => 2, 'TEC' => 1],
        '4-5-1' => ['GOL' => 1, 'LAT' => 2, 'ZAG' => 2, 'MEI' => 5, 'ATA' => 1, 'TEC' => 1],
        '3-5-2' => ['GOL' => 1, 'LAT' => 0, 'ZAG' => 3, 'MEI' => 5, 'ATA' => 2, 'TEC' => 1],
        '3-4-3' => ['GOL' => 1, 'LAT' => 0, 'ZAG' => 3, 'MEI' => 4, 'ATA' => 3, 'TEC' => 1],
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'formation' => ['required', 'string', 'in:' . implode(',', array_keys(self::FORMATIONS))],
            'starter_ids' => ['required', 'array', 'size:12'],
            'starter_ids.*' => ['required', 'integer', 'distinct', 'exists:players,id'],
            'bench_ids' => ['sometimes', 'array', 'max:5'],
            'bench_ids.*' => ['integer', 'distinct', 'exists:players,id'],
            'captain_player_id' => ['required', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $formation = $this->input('formation');
            $starterIds = $this->input('starter_ids', []);
            $benchIds = $this->input('bench_ids', []);
            $captainId = (int) $this->input('captain_player_id');

            if (array_intersect($starterIds, $benchIds)) {
                $validator->errors()->add('bench_ids', 'Um jogador não pode ser titular e reserva ao mesmo tempo.');
                return;
            }

            if (! in_array($captainId, $starterIds, true)) {
                $validator->errors()->add('captain_player_id', 'O capitão precisa ser um dos 12 titulares.');
            }

            $starters = Player::whereIn('id', $starterIds)->get();
            $expectedCounts = self::FORMATIONS[$formation];

            $actualCounts = array_fill_keys(array_keys($expectedCounts), 0);
            foreach ($starters as $player) {
                $actualCounts[$player->position->value]++;
            }

            foreach ($expectedCounts as $pos => $required) {
                if ($actualCounts[$pos] !== $required) {
                    $validator->errors()->add(
                        'starter_ids',
                        "O esquema {$formation} exige {$required} jogador(es) na posição {$pos}."
                    );
                }
            }

            $captain = $starters->firstWhere('id', $captainId);
            if ($captain && $captain->position === PlayerPosition::TEC) {
                $validator->errors()->add('captain_player_id', 'O técnico não pode ser escolhido como capitão.');
            }

            // Validação do Banco de Reservas
            if (! empty($benchIds)) {
                $benchPlayers = Player::whereIn('id', $benchIds)->get();
                $usedBenchPositions = [];

                foreach ($benchPlayers as $sub) {
                    $pos = $sub->position->value;

                    if ($pos === 'TEC') {
                        $validator->errors()->add('bench_ids', 'Não é permitido escalar técnico no banco de reservas.');
                        continue;
                    }

                    if (($expectedCounts[$pos] ?? 0) === 0) {
                        $validator->errors()->add('bench_ids', "O esquema {$formation} não utiliza reserva na posição {$pos}.");
                        continue;
                    }

                    if (in_array($pos, $usedBenchPositions, true)) {
                        $validator->errors()->add('bench_ids', "Você só pode escalar 1 reserva para a posição {$pos}.");
                        continue;
                    }

                    $usedBenchPositions[] = $pos;

                    $cheapestStarterPrice = $starters
                        ->filter(fn (Player $p) => $p->position->value === $pos)
                        ->min('price');

                    if ($cheapestStarterPrice !== null && (float) $sub->price > (float) $cheapestStarterPrice) {
                        $validator->errors()->add(
                            'bench_ids',
                            "O reserva {$sub->name} ({$pos}) precisa custar no máximo C$ " . number_format((float) $cheapestStarterPrice, 2, '.', '') . '.'
                        );
                    }
                }
            }
        });
    }
}