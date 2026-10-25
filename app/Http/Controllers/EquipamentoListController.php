<?php

namespace App\Http\Controllers;

use App\Http\Resources\EquipamentoResource;
use App\Services\EquipamentoService;
use Inertia\Inertia;

class EquipamentoListController extends Controller
{
    public function showList(EquipamentoService $service)
    {
        return Inertia::render('Equipamentos', [
            'equipamento' => EquipamentoResource::collection($service->list()),
        ]);
    }
}
