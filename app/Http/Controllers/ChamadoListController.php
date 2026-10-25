<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChamadoRequest;
use App\Http\Resources\ChamadoResource;
use App\Http\Resources\ClienteResource;
use App\Services\ChamadoService;
use App\Services\ClienteService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ChamadoListController extends Controller
{
    private const STATUS = ['aberto', 'em_andamento', 'fechado'];

    /**
     * Filtros que podem vir na URL (?busca=&status=&page=). Qualquer valor
     * fora da lista é descartado em vez de virar erro.
     */
    private function filtros(Request $request): array
    {
        $status = (string) $request->query('status', '');

        return [
            'busca' => trim((string) $request->string('busca')),
            'status' => in_array($status, self::STATUS, true) ? $status : '',
        ];
    }

    public function showList(Request $request, ChamadoService $service, ClienteService $clienteService)
    {
        $filtros = $this->filtros($request);

        return Inertia::render('ChamadosHome', [
            // Só 20 chamados por vez -- o resto vem pelas páginas.
            'chamado' => ChamadoResource::collection($service->comNumeracao($service->paginate($filtros))),
            'cliente' => ClienteResource::collection($clienteService->list()),
            'filtros' => $filtros,
        ]);
    }

    public function showListId($id, ChamadoService $service)
    {
        try {
            return new ChamadoResource($service->find($id));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Chamado não encontrado.');
        }
    }

    /**
     * Listagem JSON paginada (20 por vez) usada pelos componentes que
     * carregam chamados sob demanda (seletor de OS, expansão de problemas
     * frequentes). Aceita busca, status, problema e dias.
     */
    public function lista(Request $request, ChamadoService $service)
    {
        $filtros = $this->filtros($request) + [
            'problema' => trim((string) $request->string('problema')),
            'dias' => $request->integer('dias'),
        ];

        return ChamadoResource::collection($service->comNumeracao($service->paginate($filtros)));
    }

    public function searchByStatus(ChamadoRequest $request, ChamadoService $service)
    {
        return ChamadoResource::collection($service->comNumeracao($service->searchByStatus($request->input('status'))));
    }

    public function searchBySetor(ChamadoRequest $request, ChamadoService $service)
    {
        return ChamadoResource::collection($service->comNumeracao($service->searchBySetor($request->input('setor'))));
    }
}
