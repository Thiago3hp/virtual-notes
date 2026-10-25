<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChamadoResource;
use App\Services\ChamadoService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StatisticsMonthController extends Controller
{
    /**
     * Chamados concluídos em um mês (a barra clicada no gráfico), com
     * filtro por semana, agrupamento por semana e paginação de 20 em 20.
     * O formato {mes} (AAAA-MM) já é garantido pela rota.
     */
    public function show(Request $request, string $mes, ChamadoService $service)
    {
        $semanas = $service->resumoSemanas($mes);

        $semana = $request->integer('semana');
        if ($semana < 1 || $semana > count($semanas)) {
            $semana = null;
        }

        $busca = trim((string) $request->string('busca'));

        $pagina = $service->concluidosDoMes($mes, ['semana' => $semana, 'busca' => $busca]);

        return Inertia::render('StatisticsMonth', [
            'mes' => [
                'valor' => $mes,
                'label' => $service->rotuloDoMes($mes),
            ],
            'total' => array_sum(array_column($semanas, 'total')),
            'semanas' => $semanas,
            'filtros' => [
                'busca' => $busca,
                'semana' => $semana,
                'agrupar' => $request->boolean('agrupar'),
            ],
            'chamados' => ChamadoResource::collection($service->comSemana($service->comNumeracao($pagina))),
        ]);
    }
}
