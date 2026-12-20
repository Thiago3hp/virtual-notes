<?php

namespace App\Services;

use App\Models\Chamado;
use App\Models\Comunicado;
use App\Models\ComunicadoDestinatario;
use App\Models\ComunicadoOptout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Comunicado em massa para quem já abriu chamado.
 *
 * O painel só monta e grava; o bot envia (um por vez, em ritmo lento).
 * Destinatários = números distintos em `chamados.solicitante_numero`,
 * normalizados, sem duplicados, sem número inválido e sem quem respondeu PARAR.
 */
class ComunicadoService
{
    public const RODAPE = '_Para não receber mais comunicados, responda *PARAR*._';

    private const STATUS_ROTULO = [
        'enviando' => 'Enviando',
        'concluido' => 'Concluído',
        'cancelado' => 'Cancelado',
    ];

    // ---------------------------------------------------------------
    // Números e mensagem
    // ---------------------------------------------------------------

    /**
     * Número brasileiro de WhatsApp no formato 55 + DDD + número, ou null.
     * Aceita com ou sem 55 e com pontuação. Fixo (que não tem WhatsApp) e
     * números fora do padrão são rejeitados.
     */
    public function normalizarNumero(?string $bruto): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $bruto) ?? '';
        $digitos = ltrim($digitos, '0');

        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            $digitos = '55'.$digitos;
        }

        if (! str_starts_with($digitos, '55') || ! in_array(strlen($digitos), [12, 13], true)) {
            return null;
        }

        $ddd = (int) substr($digitos, 2, 2);
        if ($ddd < 11 || $ddd > 99) {
            return null;
        }

        $primeiro = $digitos[4];

        // 13 dígitos: celular com o 9 (55 DD 9 XXXX XXXX).
        // 12 dígitos: celular antigo sem o 9 (começa com 6-9); começar com 2-5 é telefone fixo.
        if (strlen($digitos) === 13 ? $primeiro !== '9' : ! in_array($primeiro, ['6', '7', '8', '9'], true)) {
            return null;
        }

        return $digitos;
    }

    public function primeiroNome(?string $nome): ?string
    {
        $primeiro = preg_split('/\s+/u', trim((string) $nome), -1, PREG_SPLIT_NO_EMPTY)[0] ?? '';
        $primeiro = preg_replace('/[^\p{L}\'\-]/u', '', $primeiro) ?? '';

        if (mb_strlen($primeiro) < 2 || mb_strlen($primeiro) > 30) {
            return null;
        }

        return mb_convert_case($primeiro, MB_CASE_TITLE);
    }

    /** Texto final enviado a uma pessoa: saudação opcional + mensagem + rodapé fixo. */
    public function compor(string $mensagem, ?string $nome, bool $personalizar): string
    {
        $mensagem = trim(preg_replace("/\r\n?/", "\n", $mensagem) ?? '');
        $abertura = $personalizar ? ($nome ? "Olá, {$nome}!\n\n" : "Olá!\n\n") : '';

        return $abertura.$mensagem."\n\n".self::RODAPE;
    }

    // ---------------------------------------------------------------
    // Destinatários
    // ---------------------------------------------------------------

    /**
     * @return array{validos: array<string, ?string>, invalidos: int, optout: int}
     *                                                                              validos: número => primeiro nome (do chamado mais recente dessa pessoa)
     */
    public function destinatarios(): array
    {
        $optouts = ComunicadoOptout::query()->pluck('numero')->flip()->all();

        $validos = [];
        $invalidos = [];
        $optout = [];

        // Do mais novo para o mais antigo: a 1ª vez que um número aparece
        // traz o nome mais recente dele.
        $consulta = Chamado::query()
            ->whereNotNull('solicitante_numero')
            ->where('solicitante_numero', '<>', '')
            ->orderByDesc('id')
            ->select('id', 'solicitante_numero', 'solicitante_nome');

        foreach ($consulta->cursor() as $chamado) {
            $numero = $this->normalizarNumero($chamado->solicitante_numero);

            if ($numero === null) {
                $invalidos[preg_replace('/\D+/', '', (string) $chamado->solicitante_numero)] = true;

                continue;
            }

            if (isset($validos[$numero]) || isset($optout[$numero])) {
                continue;
            }

            if (isset($optouts[$numero])) {
                $optout[$numero] = true;

                continue;
            }

            $validos[$numero] = $this->primeiroNome($chamado->solicitante_nome);
        }

        return ['validos' => $validos, 'invalidos' => count($invalidos), 'optout' => count($optout)];
    }

    /** @return array{destinatarios: int, invalidos: int, optout: int, intervalo_segundos: int, duracao_minutos: int} */
    public function previa(): array
    {
        $dados = $this->destinatarios();
        $total = count($dados['validos']);

        return [
            'destinatarios' => $total,
            'invalidos' => $dados['invalidos'],
            'optout' => $dados['optout'],
            'intervalo_segundos' => (int) config('comunicados.intervalo_segundos'),
            'duracao_minutos' => $this->estimativaMinutos($total),
        ];
    }

    public function estimativaMinutos(int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        $lote = max(1, (int) config('comunicados.lote'));
        $segundos = $total * (int) config('comunicados.intervalo_segundos')
            + intdiv($total, $lote) * (int) config('comunicados.pausa_lote_segundos');

        return (int) ceil($segundos / 60);
    }

    // ---------------------------------------------------------------
    // Criar, testar, cancelar
    // ---------------------------------------------------------------

    /** Cria o comunicado e uma linha por destinatário. Só um envio real por vez. */
    public function criar(User $autor, string $mensagem, bool $personalizar): Comunicado
    {
        $this->atualizarConcluidos();

        $dados = $this->destinatarios();
        if ($dados['validos'] === []) {
            throw ValidationException::withMessages(['mensagem' => 'Não há destinatários válidos para enviar.']);
        }

        return DB::transaction(function () use ($autor, $mensagem, $personalizar, $dados) {
            // O lock evita dois envios simultâneos (duplo clique, duas abas).
            $emEnvio = Comunicado::query()
                ->where('tipo', 'envio')->where('status', 'enviando')
                ->lockForUpdate()->exists();

            if ($emEnvio) {
                throw ValidationException::withMessages([
                    'mensagem' => 'Já existe um comunicado em envio. Aguarde terminar ou cancele-o antes de enviar outro.',
                ]);
            }

            $comunicado = Comunicado::create([
                'user_id' => $autor->id,
                'tipo' => 'envio',
                'mensagem' => trim($mensagem),
                'personalizar' => $personalizar,
                'total' => count($dados['validos']),
                'status' => 'enviando',
            ]);

            $agora = now();
            $linhas = [];

            foreach ($dados['validos'] as $numero => $nome) {
                $linhas[] = [
                    'comunicado_id' => $comunicado->id,
                    'numero' => (string) $numero,
                    'nome' => $nome,
                    'mensagem' => $this->compor($mensagem, $nome, $personalizar),
                    'status' => 'pendente',
                    'tentativas' => 0,
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ];
            }

            foreach (array_chunk($linhas, 200) as $parte) {
                ComunicadoDestinatario::insert($parte);
            }

            return $comunicado;
        });
    }

    /** Envia a mensagem só para o número do próprio técnico, para conferir como fica. */
    public function criarTeste(User $autor, string $mensagem, bool $personalizar): Comunicado
    {
        $numero = $this->normalizarNumero($autor->numero_tecnico);

        if ($numero === null) {
            throw ValidationException::withMessages([
                'mensagem' => 'Seu número de técnico não é um número de WhatsApp válido para receber o teste.',
            ]);
        }

        return DB::transaction(function () use ($autor, $numero, $mensagem, $personalizar) {
            $comunicado = Comunicado::create([
                'user_id' => $autor->id,
                'tipo' => 'teste',
                'mensagem' => trim($mensagem),
                'personalizar' => $personalizar,
                'total' => 1,
                'status' => 'enviando',
            ]);

            $nome = $this->primeiroNome($autor->name);

            ComunicadoDestinatario::create([
                'comunicado_id' => $comunicado->id,
                'numero' => $numero,
                'nome' => $nome,
                'mensagem' => '*[TESTE]*'."\n\n".$this->compor($mensagem, $nome, $personalizar),
                'status' => 'pendente',
            ]);

            return $comunicado;
        });
    }

    /** Cancela o que ainda não foi enviado. O que já saiu não tem como desfazer. */
    public function cancelar(Comunicado $comunicado): int
    {
        if ($comunicado->status !== 'enviando') {
            return 0;
        }

        return DB::transaction(function () use ($comunicado) {
            $cancelados = ComunicadoDestinatario::query()
                ->where('comunicado_id', $comunicado->id)
                ->where('status', 'pendente')
                ->update(['status' => 'cancelado', 'erro' => 'cancelado pelo painel', 'updated_at' => now()]);

            $comunicado->forceFill(['status' => 'cancelado', 'cancelado_em' => now()])->save();

            return $cancelados;
        });
    }

    // ---------------------------------------------------------------
    // Andamento
    // ---------------------------------------------------------------

    /** Quando não sobra ninguém pendente, o comunicado vira "concluído". */
    public function atualizarConcluidos(): void
    {
        Comunicado::query()
            ->where('status', 'enviando')
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('comunicado_destinatarios')
                    ->whereColumn('comunicado_destinatarios.comunicado_id', 'comunicados.id')
                    ->where('comunicado_destinatarios.status', 'pendente');
            })
            ->update(['status' => 'concluido', 'concluido_em' => now()]);
    }

    public function emEnvio(): bool
    {
        return Comunicado::query()->where('tipo', 'envio')->where('status', 'enviando')->exists();
    }

    /** @return list<array<string, mixed>> */
    public function historico(int $limite = 15): array
    {
        $comunicados = Comunicado::query()->with('autor:id,name')->orderByDesc('id')->limit($limite)->get();

        if ($comunicados->isEmpty()) {
            return [];
        }

        $contagem = ComunicadoDestinatario::query()
            ->whereIn('comunicado_id', $comunicados->pluck('id'))
            ->selectRaw('comunicado_id, status, COUNT(*) as n')
            ->groupBy('comunicado_id', 'status')
            ->get()
            ->groupBy('comunicado_id');

        return $comunicados->map(function (Comunicado $c) use ($contagem) {
            $por = ($contagem[$c->id] ?? collect())->pluck('n', 'status');
            $enviados = (int) ($por['enviado'] ?? 0);
            $falhas = (int) ($por['falhou'] ?? 0);
            $pendentes = (int) ($por['pendente'] ?? 0);
            $cancelados = (int) ($por['cancelado'] ?? 0);
            $feitos = $enviados + $falhas + $cancelados;

            return [
                'id' => $c->id,
                'tipo' => $c->tipo,
                'mensagem' => $c->mensagem,
                'resumo' => Str::limit(preg_replace('/\s+/u', ' ', $c->mensagem) ?? '', 110),
                'autor' => $c->autor?->name,
                'criado_em' => $c->created_at?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'status' => $c->status,
                'status_rotulo' => self::STATUS_ROTULO[$c->status] ?? $c->status,
                'total' => $c->total,
                'enviados' => $enviados,
                'falhas' => $falhas,
                'pendentes' => $pendentes,
                'cancelados' => $cancelados,
                'percentual' => $c->total > 0 ? (int) round($feitos / $c->total * 100) : 0,
                'pode_cancelar' => $c->status === 'enviando' && $pendentes > 0,
            ];
        })->all();
    }
}
