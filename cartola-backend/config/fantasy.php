<?php

return [
    'captain_multiplier' => 1.5, // Capitão multiplica a pontuação por 1.5x

    'scouts' => [
        // Ataque
        'G'  => 8.0,  // Gol
        'A'  => 5.0,  // Assistência
        'FT' => 3.0,  // Finalização na trave
        'FD' => 1.2,  // Finalização defendida
        'FF' => 0.8,  // Finalização para fora
        'FS' => 0.5,  // Falta sofrida
        'PS' => 1.0,  // Pênalti sofrido

        // Defesa
        'SG' => 5.0,  // Jogo sem sofrer gol (apenas GOL, LAT, ZAG)
        'DE' => 1.0,  // Defesa difícil (goleiro)
        'DP' => 7.0,  // Defesa de pênalti
        'DS' => 1.2,  // Desarme

        // Negativos
        'GC' => -3.0, // Gol contra
        'CV' => -3.0, // Cartão vermelho
        'CA' => -1.0, // Cartão amarelo
        'GS' => -1.0, // Gol sofrido (goleiro)
        'FC' => -0.3, // Falta cometida
        'PP' => -4.0, // Pênalti perdido
        'PC' => -1.0, // Pênalti cometido
        'I'  => -0.1, // Impedimento
    ],

    // Posições elegíveis para bônus de Saldo de Gols (SG)
    'clean_sheet_positions' => ['GOL', 'LAT', 'ZAG'],
];