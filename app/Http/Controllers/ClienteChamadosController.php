<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChamadoResource;
use App\Models\Cliente;
use App\Services\ChamadoService;

class ClienteChamadosController extends Controller
{
    /**
     * Chamados de um cliente (setor), 20 por vez, sob demanda -- é o que
     * o diálogo "Ver clientes" usa em vez de receber todos os chamados.
     */
    public function index(int $id, ChamadoService $service)
    {
        $cliente = Cliente::findOrFail($id);

        return ChamadoResource::collection(
            $service->comNumeracao($service->paginate(['setor' => $cliente->nome]))
        );
    }
}
