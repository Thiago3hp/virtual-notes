<?php

namespace App\Http\Controllers;

use App\Services\ApresentacaoService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApresentacaoController extends Controller
{
    public function index(Request $request, ApresentacaoService $service)
    {
        // ?mes[]=x chega como array: só texto é aceito, o resto vira "sem filtro".
        $mes = $request->query('mes');
        $status = $request->query('status');

        $filtros = $service->filtros(
            is_string($mes) ? $mes : null,
            is_string($status) ? $status : null,
        );

        $resumo = $service->resumo($filtros);
        $excedeLimite = $resumo['total'] > ApresentacaoService::LIMITE_CHAMADOS;

        return Inertia::render('Apresentacao', [
            'filtros' => $filtros,
            'resumo' => $resumo + ['excede_limite' => $excedeLimite, 'limite' => ApresentacaoService::LIMITE_CHAMADOS],
            'meses' => $service->mesesDisponiveis(),
            // Acima do limite não monta nada: o usuário é orientado a filtrar.
            'slides' => $excedeLimite ? [] : $service->slides($filtros, $resumo),
        ]);
    }
}
