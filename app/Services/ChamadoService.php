<?php

namespace App\Services;

use App\Models\Chamado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ChamadoService
{
    /** Tamanho do lote de chamados carregados por vez em qualquer listagem. */
    public const POR_PAGINA = 20;

    /**
     * Manual creation from the dashboard (a técnico opening a chamado that
     * didn't come in through WhatsApp). Bot-created chamados never go
     * through this -- they're inserted directly into MySQL.
     */
    public function create(array $dados): Chamado
    {
        return Chamado::create($dados);
    }

    public function list()
    {
        return Chamado::orderByDesc('criado_em')->get();
    }

    public function find(int $id): Chamado
    {
        return Chamado::findOrFail($id);
    }

    public function searchByStatus(?string $status): LengthAwarePaginator
    {
        return $this->paginate(['status' => $status]);
    }

    public function searchBySetor(?string $setor): LengthAwarePaginator
    {
        return $this->paginate(['setor_parcial' => $setor]);
    }

    public function summary(): array
    {
        return [
            'total' => Chamado::count(),
            'abertos' => Chamado::where('status', 'aberto')->count(),
            'em_andamento' => Chamado::where('status', 'em_andamento')->count(),
            'fechados' => Chamado::where('status', 'fechado')->count(),
        ];
    }

    /**
     * Chamados fechados, agrupados por mês de fechamento (fechado_em).
     * Retorna os últimos $months meses, incluindo meses sem nenhum
     * chamado concluído (total 0), pra o gráfico não ficar com buracos.
     */
    public function completedByMonth(int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);

        $rows = Chamado::where('status', 'fechado')
            ->whereNotNull('fechado_em')
            ->where('fechado_em', '>=', $start)
            ->selectRaw("DATE_FORMAT(fechado_em, '%Y-%m') as month, COUNT(*) as total")
            ->groupBy('month')
            ->pluck('total', 'month');

        $meses = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

        $result = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $key = $date->format('Y-m');

            $result[] = [
                'month' => $key,
                'label' => $meses[$date->month - 1].'/'.$date->format('y'),
                'total' => (int) ($rows[$key] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Dashboard-only fields the bot never touches: técnico assigned,
     * status, laudo, prazo, prioridade. Mirrors what the bot's own
     * "tecnico" flow does over WhatsApp (see closeTicketWithReport in
     * ticketService.js), but from the web.
     *
     * Se o status for alterado pra "fechado" por aqui (ex: mudando o
     * Status direto no diálogo de editar, sem passar pelo fluxo dedicado
     * de fechamento), carimba fechado_em na hora -- senão o chamado nunca
     * aparece no gráfico de "concluídos por mês", que depende dessa data.
     * Se for reaberto depois, limpa fechado_em de volta.
     */
    public function update(int $id, array $dados): Chamado
    {
        $chamado = Chamado::findOrFail($id);

        if (array_key_exists('status', $dados)) {
            if ($dados['status'] === 'fechado' && ! $chamado->fechado_em) {
                $dados['fechado_em'] = now();
            } elseif ($dados['status'] !== 'fechado') {
                $dados['fechado_em'] = null;
            }
        }

        $chamado->update($dados);

        return $chamado;
    }

    /**
     * Equivalent to the bot's closeTicketWithReport(): closes the ticket
     * and stamps fechado_em, same as WhatsApp does.
     */
    public function closeWithReport(int $id, string $tecnicoNome, string $laudo): Chamado
    {
        $chamado = Chamado::findOrFail($id);
        $chamado->update([
            'status' => 'fechado',
            'fechado_em' => now(),
            'tecnico_nome' => $tecnicoNome,
            'laudo_tecnico' => $laudo,
        ]);

        return $chamado;
    }

    /**
     * Listagem paginada (20 por vez) de chamados, do mais recente pro mais
     * antigo. Filtros aceitos: busca (problema/setor), status, setor
     * (igualdade exata), setor_parcial (LIKE), problema (igualdade exata,
     * sem diferenciar caixa/espaços) e dias (criados nos últimos N dias).
     */
    public function paginate(array $filtros = [], int $perPage = self::POR_PAGINA): LengthAwarePaginator
    {
        $query = $this->filtrar(Chamado::query(), $filtros)
            ->orderByDesc('criado_em')
            ->orderByDesc('id');

        return $this->paginarQuery($query, $perPage);
    }

    private function filtrar(Builder $query, array $f): Builder
    {
        if (! empty($f['busca'])) {
            $termo = '%'.trim((string) $f['busca']).'%';
            $query->where(fn (Builder $q) => $q->where('problema', 'LIKE', $termo)->orWhere('setor', 'LIKE', $termo));
        }

        if (! empty($f['status'])) {
            $query->where('status', $f['status']);
        }

        if (! empty($f['setor'])) {
            $query->where('setor', $f['setor']);
        }

        if (! empty($f['setor_parcial'])) {
            $query->where('setor', 'LIKE', '%'.$f['setor_parcial'].'%');
        }

        if (! empty($f['problema'])) {
            $query->whereRaw('LOWER(TRIM(problema)) = ?', [mb_strtolower(trim((string) $f['problema']))]);
        }

        if (! empty($f['dias'])) {
            $query->where('criado_em', '>=', now()->subDays((int) $f['dias']));
        }

        return $query;
    }

    /**
     * Se a página pedida não existe mais (ex: o último chamado da última
     * página acabou de ser excluído), cai pra última página que existe em
     * vez de mostrar uma lista vazia.
     */
    private function paginarQuery(Builder $query, int $perPage): LengthAwarePaginator
    {
        $pagina = (clone $query)->paginate($perPage)->withQueryString();

        if ($pagina->isEmpty() && $pagina->currentPage() > 1) {
            $pagina = (clone $query)->paginate($perPage, ['*'], 'page', $pagina->lastPage())->withQueryString();
        }

        return $pagina;
    }

    /**
     * Número exibido de cada chamado (1..N em ordem cronológica de criação).
     * É só cosmético -- o id real continua intacto --, mas precisa ser
     * calculado sobre a tabela inteira, senão a numeração mudaria a cada
     * página/filtro. Busca só os ids (leve), nunca as linhas completas.
     *
     * @return array<int, int> id => número
     */
    public function numeracao(): array
    {
        return Chamado::orderBy('criado_em')->orderBy('id')->pluck('id')
            ->flip()
            ->map(fn (int $posicao) => $posicao + 1)
            ->all();
    }

    public function comNumeracao(LengthAwarePaginator $pagina): LengthAwarePaginator
    {
        $mapa = $this->numeracao();

        $pagina->getCollection()->each(
            fn (Chamado $c) => $c->setAttribute('numero', $mapa[$c->id] ?? null)
        );

        return $pagina;
    }

    // ---------------------------------------------------------------
    // Detalhe de um mês do gráfico "concluídos por mês"
    // ---------------------------------------------------------------

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function intervaloDoMes(string $mes): array
    {
        $inicio = CarbonImmutable::createFromFormat('!Y-m', $mes)->startOfMonth();

        return [$inicio, $inicio->endOfMonth()];
    }

    public function rotuloDoMes(string $mes): string
    {
        $nomes = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        [$ano, $numero] = explode('-', $mes);

        return $nomes[(int) $numero - 1].' de '.$ano;
    }

    /**
     * Semana k = blocos de 7 dias a partir do dia 1 (1-7, 8-14, 15-21,
     * 22-28 e o resto do mês). Não depende de calendário/locale, então o
     * resultado é o mesmo em qualquer ambiente.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function intervaloDaSemana(string $mes, int $semana): array
    {
        [$inicioMes, $fimMes] = $this->intervaloDoMes($mes);

        $inicio = $inicioMes->addDays(($semana - 1) * 7);
        $fim = $inicio->addDays(7)->subSecond();

        return [$inicio, $fim->greaterThan($fimMes) ? $fimMes : $fim];
    }

    public function semanaDoDia(int $dia): int
    {
        return intdiv($dia - 1, 7) + 1;
    }

    private function concluidosQuery(string $mes): Builder
    {
        [$inicio, $fim] = $this->intervaloDoMes($mes);

        // Mesmo critério do gráfico (completedByMonth): status fechado +
        // fechado_em dentro do mês -- assim o total daqui bate com a barra.
        return Chamado::where('status', 'fechado')
            ->whereNotNull('fechado_em')
            ->whereBetween('fechado_em', [$inicio, $fim]);
    }

    public function concluidosDoMes(string $mes, array $filtros = [], int $perPage = self::POR_PAGINA): LengthAwarePaginator
    {
        $query = $this->concluidosQuery($mes);

        if (! empty($filtros['semana'])) {
            [$inicio, $fim] = $this->intervaloDaSemana($mes, (int) $filtros['semana']);
            $query->whereBetween('fechado_em', [$inicio, $fim]);
        }

        if (! empty($filtros['busca'])) {
            $termo = '%'.trim((string) $filtros['busca']).'%';
            $query->where(fn (Builder $q) => $q
                ->where('problema', 'LIKE', $termo)
                ->orWhere('setor', 'LIKE', $termo)
                ->orWhere('tecnico_nome', 'LIKE', $termo)
                ->orWhere('solicitante_nome', 'LIKE', $termo));
        }

        // Ordem cronológica: é o que faz o agrupamento por semana ficar
        // na sequência certa (semana 1, 2, 3...) mesmo paginado.
        $query->orderBy('fechado_em')->orderBy('id');

        return $this->paginarQuery($query, $perPage);
    }

    /**
     * Quantos chamados foram concluídos em cada semana do mês (o mês
     * inteiro, não só a página atual).
     *
     * @return list<array{numero: int, inicio: string, fim: string, total: int}>
     */
    public function resumoSemanas(string $mes): array
    {
        [$inicioMes] = $this->intervaloDoMes($mes);

        $contagem = $this->concluidosQuery($mes)->pluck('fechado_em')
            ->countBy(fn ($data) => $this->semanaDoDia($data->day));

        $semanas = [];
        $quantidade = (int) ceil($inicioMes->daysInMonth / 7);

        for ($k = 1; $k <= $quantidade; $k++) {
            [$inicio, $fim] = $this->intervaloDaSemana($mes, $k);

            $semanas[] = [
                'numero' => $k,
                'inicio' => $inicio->format('d/m'),
                'fim' => $fim->format('d/m'),
                'total' => (int) ($contagem[$k] ?? 0),
            ];
        }

        return $semanas;
    }

    public function comSemana(LengthAwarePaginator $pagina): LengthAwarePaginator
    {
        $pagina->getCollection()->each(
            fn (Chamado $c) => $c->setAttribute('semana', $c->fechado_em ? $this->semanaDoDia($c->fechado_em->day) : null)
        );

        return $pagina;
    }

    // ---------------------------------------------------------------
    // Problemas frequentes
    // ---------------------------------------------------------------

    /**
     * Agrupa chamados pelo texto do problema (sem diferenciar caixa nem
     * espaços nas pontas) e devolve os $limite que mais aparecem.
     *
     * @return array{total_chamados: int, distintos: int, itens: list<array<string, mixed>>}
     */
    public function problemasFrequentes(?int $dias = null, int $limite = 10): array
    {
        $base = Chamado::query()->whereNotNull('problema')->where('problema', '<>', '');

        if ($dias) {
            $base->where('criado_em', '>=', now()->subDays($dias));
        }

        $totalChamados = (clone $base)->count();
        $distintos = (int) (clone $base)->selectRaw('COUNT(DISTINCT LOWER(TRIM(problema))) as n')->value('n');

        $linhas = (clone $base)
            ->selectRaw('LOWER(TRIM(problema)) as chave, MIN(problema) as titulo, COUNT(*) as total')
            ->groupBy('chave')
            ->orderByDesc('total')
            ->orderBy('chave')
            ->limit($limite)
            ->get();

        $itens = [];
        foreach ($linhas as $i => $linha) {
            $itens[] = [
                'posicao' => $i + 1,
                'chave' => $linha->chave,
                'titulo' => trim((string) $linha->titulo),
                'total' => (int) $linha->total,
                'percentual' => $totalChamados > 0 ? round($linha->total / $totalChamados * 100, 1) : 0,
            ];
        }

        return [
            'total_chamados' => $totalChamados,
            'distintos' => $distintos,
            'itens' => $itens,
        ];
    }

    /** Resumo curto pra home: quantos tipos de problema e qual é o mais comum. */
    public function resumoProblemas(): array
    {
        $dados = $this->problemasFrequentes(null, 1);
        $top = $dados['itens'][0] ?? null;

        return [
            'distintos' => $dados['distintos'],
            'top' => $top ? ['titulo' => $top['titulo'], 'total' => $top['total']] : null,
        ];
    }

    /**
     * The bot's schema has no soft-delete column, so this is a hard
     * delete -- there's no "excluído" state in chamados, unlike the old
     * Task model.
     */
    public function delete(int $id): void
    {
        Chamado::findOrFail($id)->delete();
    }
}
