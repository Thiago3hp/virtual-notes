<?php

namespace App\Http\Controllers;

use App\Services\ChamadoService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProblemasFrequentesController extends Controller
{
    private const PERIODOS = [30, 90, 365];

    public function index(Request $request, ChamadoService $service)
    {
        $dias = $request->integer('dias');
        $dias = in_array($dias, self::PERIODOS, true) ? $dias : 0;

        $dados = $service->problemasFrequentes($dias ?: null, 10);

        return Inertia::render('ProblemasFrequentes', [
            'problemas' => $dados['itens'],
            'totalChamados' => $dados['total_chamados'],
            'distintos' => $dados['distintos'],
            'filtros' => ['dias' => $dias],
        ]);
    }
}
