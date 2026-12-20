<?php

return [
    // Tamanho da mensagem (a mensagem final ainda ganha saudação e rodapé).
    'minimo_caracteres' => 10,
    'limite_caracteres' => 1000,

    // Ritmo de envio. QUEM aplica de verdade é o bot (variáveis COMUNICADO_*
    // no serviço dele); aqui só serve para estimar a duração na tela. Mantenha
    // os dois lados iguais.
    'intervalo_segundos' => (int) env('COMUNICADO_INTERVALO_SEGUNDOS', 12),
    'lote' => (int) env('COMUNICADO_LOTE', 20),
    'pausa_lote_segundos' => (int) env('COMUNICADO_PAUSA_LOTE_SEGUNDOS', 120),
];
