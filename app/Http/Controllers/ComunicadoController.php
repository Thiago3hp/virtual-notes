<?php

namespace App\Http\Controllers;

use App\Models\Comunicado;
use App\Services\ComunicadoService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ComunicadoController extends Controller
{
    public function index(ComunicadoService $service)
    {
        $service->atualizarConcluidos();

        return Inertia::render('Comunicados', [
            'previa' => $service->previa(),
            'historico' => $service->historico(),
            'em_envio' => $service->emEnvio(),
            'limites' => [
                'minimo' => (int) config('comunicados.minimo_caracteres'),
                'maximo' => (int) config('comunicados.limite_caracteres'),
            ],
            'rodape' => ComunicadoService::RODAPE,
        ]);
    }

    public function store(Request $request, ComunicadoService $service)
    {
        $dados = $this->validar($request);

        $comunicado = $service->criar($request->user(), $dados['mensagem'], $dados['personalizar']);

        return back()->with('success', "Comunicado em envio para {$comunicado->total} pessoas. Acompanhe o andamento abaixo.");
    }

    public function teste(Request $request, ComunicadoService $service)
    {
        $dados = $this->validar($request);

        $service->criarTeste($request->user(), $dados['mensagem'], $dados['personalizar']);

        return back()->with('success', 'Teste enviado para o seu número. Ele chega em instantes.');
    }

    public function cancelar(Comunicado $comunicado, ComunicadoService $service)
    {
        $cancelados = $service->cancelar($comunicado);

        return back()->with('success', $cancelados > 0
            ? "Envio cancelado: {$cancelados} mensagens que ainda não tinham saído foram canceladas."
            : 'Esse comunicado já não estava em envio.');
    }

    /** @return array{mensagem: string, personalizar: bool} */
    private function validar(Request $request): array
    {
        $dados = $request->validate([
            'mensagem' => ['required', 'string', 'min:'.config('comunicados.minimo_caracteres'), 'max:'.config('comunicados.limite_caracteres')],
            'personalizar' => ['sometimes', 'boolean'],
        ], [
            'mensagem.required' => 'Escreva a mensagem do comunicado.',
            'mensagem.min' => 'A mensagem está curta demais (mínimo de :min caracteres).',
            'mensagem.max' => 'A mensagem passou do limite de :max caracteres.',
        ]);

        return ['mensagem' => $dados['mensagem'], 'personalizar' => (bool) ($dados['personalizar'] ?? false)];
    }
}
