<?php

namespace App\Services;

use App\Models\Chamado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Monta a apresentação dos chamados: uma sequência FIXA de slides.
 *
 * Roteiro (sempre nesta ordem, sem nada aleatório):
 *   1. Capa (período, total, resumo por status)
 *   2. Sumário dos locais (ordem alfabética)
 *   3. Um ou mais slides por local (ordem alfabética), com a lista dos
 *      chamados em ordem cronológica: nº, problema, frase-resumo da
 *      descrição, técnico, sala e status
 *   4. Chamados por técnico (mais chamados primeiro; empate em ordem
 *      alfabética; "Sem técnico" por último)
 *   5. Encerramento
 */
class ApresentacaoService
{
    /** Acima disso a apresentação pede um filtro (mês/status) em vez de cortar em silêncio. */
    public const LIMITE_CHAMADOS = 300;

    public const LINHAS_POR_SLIDE = 6;

    public const ITENS_POR_LISTA = 8;

    /** A frase é cortada (com "…") a partir deste tamanho, sempre no fim de uma palavra. */
    public const MAX_FRASE = 110;

    /** Se a 1ª sentença for mais curta que isso, a 2ª é anexada (no máximo 2 sentenças). */
    public const MIN_FRASE = 30;

    private const SEM_LOCAL = 'Sem local';

    private const SEM_TECNICO = 'Sem técnico';

    public const STATUS = ['aberto', 'em_andamento', 'fechado'];

    public const STATUS_ROTULO = [
        'aberto' => 'Aberto',
        'em_andamento' => 'Em andamento',
        'fechado' => 'Concluído',
    ];

    private const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    ];


    // ---------------------------------------------------------------
    // Filtros
    // ---------------------------------------------------------------

    /**
     * Aceita só valores válidos; qualquer outra coisa vira "sem filtro".
     *
     * @return array{mes: ?string, status: ?string}
     */
    public function filtros(?string $mes, ?string $status): array
    {
        $mes = trim((string) $mes);
        $status = trim((string) $status);

        return [
            'mes' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) === 1 ? $mes : null,
            'status' => in_array($status, self::STATUS, true) ? $status : null,
        ];
    }

    private function query(array $filtros): Builder
    {
        $query = Chamado::query();

        if ($filtros['mes']) {
            $inicio = CarbonImmutable::createFromFormat('!Y-m', $filtros['mes'])->startOfMonth();
            $query->whereBetween('criado_em', [$inicio, $inicio->endOfMonth()]);
        }

        if ($filtros['status']) {
            $query->where('status', $filtros['status']);
        }

        return $query;
    }

    public function rotuloDoMes(string $mes): string
    {
        [$ano, $numero] = explode('-', $mes);

        return self::MESES[(int) $numero - 1].' de '.$ano;
    }

    /**
     * Últimos 24 meses entre o primeiro e o último chamado (mais novo primeiro).
     *
     * @return list<array{valor: string, label: string}>
     */
    public function mesesDisponiveis(): array
    {
        $primeiro = Chamado::query()->min('criado_em');
        $ultimo = Chamado::query()->max('criado_em');

        if (! $primeiro || ! $ultimo) {
            return [];
        }

        $inicio = CarbonImmutable::parse($primeiro)->startOfMonth();
        $cursor = CarbonImmutable::parse($ultimo)->startOfMonth();
        $meses = [];

        while ($cursor >= $inicio && count($meses) < 24) {
            $valor = $cursor->format('Y-m');
            $meses[] = ['valor' => $valor, 'label' => $this->rotuloDoMes($valor)];
            $cursor = $cursor->subMonth();
        }

        return $meses;
    }

    /**
     * @return array{total: int, por_status: array<string, int>, periodo: string, filtro_status: ?string}
     */
    public function resumo(array $filtros): array
    {
        $contagem = $this->query($filtros)
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $porStatus = [];
        foreach (self::STATUS as $status) {
            $porStatus[$status] = (int) ($contagem[$status] ?? 0);
        }

        return [
            'total' => array_sum($porStatus),
            'por_status' => $porStatus,
            'periodo' => $filtros['mes'] ? $this->rotuloDoMes($filtros['mes']) : 'Todo o período',
            'filtro_status' => $filtros['status'] ? self::STATUS_ROTULO[$filtros['status']] : null,
        ];
    }

    // ---------------------------------------------------------------
    // Slides
    // ---------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    public function slides(array $filtros, ?array $resumo = null): array
    {
        $resumo ??= $this->resumo($filtros);

        if ($resumo['total'] === 0 || $resumo['total'] > self::LIMITE_CHAMADOS) {
            return [];
        }

        $chamados = $this->query($filtros)
            ->orderBy('criado_em')->orderBy('id')
            ->get(['id', 'setor', 'sala', 'problema', 'descricao', 'status', 'tecnico_nome', 'criado_em']);

        $numeros = $this->numeracao();

        // Agrupa sem diferenciar caixa e ordena em PHP (alfabética, sem acento),
        // com "Sem local" por último -- o resultado não depende da collation do banco.
        $porLocal = $chamados
            ->groupBy(fn (Chamado $c) => $this->ordenacao($this->local($c)))
            ->sortBy(fn ($grupo, $chave) => [$grupo->first() && $this->local($grupo->first()) === self::SEM_LOCAL ? 1 : 0, $chave])
            ->mapWithKeys(fn ($grupo) => [$this->local($grupo->first()) => $grupo]);

        $slides = [[
            'tipo' => 'capa',
            'secao' => 'Capa',
            'titulo' => 'Apresentação dos chamados',
            'periodo' => $resumo['periodo'],
            'filtro_status' => $resumo['filtro_status'],
            'total' => $resumo['total'],
            'por_status' => $resumo['por_status'],
        ]];

        // Sumário dos locais
        $itensSumario = $porLocal->map(fn ($grupo, $local) => ['local' => (string) $local, 'total' => $grupo->count()])->values()->all();
        foreach ($this->paginar($itensSumario, self::ITENS_POR_LISTA) as $i => $parte) {
            $slides[] = ['tipo' => 'sumario', 'secao' => 'Locais', 'pagina' => $i + 1, 'paginas' => $this->totalPaginas($itensSumario, self::ITENS_POR_LISTA), 'itens' => $parte];
        }

        // Um bloco de slides por local
        foreach ($porLocal as $local => $grupo) {
            $linhas = $grupo->map(fn (Chamado $c) => $this->linha($c, $numeros))->values()->all();
            $partes = $this->paginar($linhas, self::LINHAS_POR_SLIDE);

            foreach ($partes as $i => $parte) {
                $slides[] = [
                    'tipo' => 'local',
                    'secao' => 'Local: '.$local,
                    'local' => (string) $local,
                    'pagina' => $i + 1,
                    'paginas' => count($partes),
                    'total_local' => count($linhas),
                    'linhas' => $parte,
                ];
            }
        }

        // Chamados por técnico
        $porTecnico = $chamados
            ->groupBy(fn (Chamado $c) => $this->ordenacao($this->tecnico($c)))
            ->mapWithKeys(fn ($grupo) => [$this->tecnico($grupo->first()) => $grupo]);

        $itensTecnicos = $porTecnico
            ->map(fn ($grupo, $tecnico) => ['tecnico' => (string) $tecnico, 'total' => $grupo->count()])
            ->values()
            ->sort(function (array $a, array $b) {
                $semA = $a['tecnico'] === self::SEM_TECNICO ? 1 : 0;
                $semB = $b['tecnico'] === self::SEM_TECNICO ? 1 : 0;

                return [$semA, -$a['total'], $this->ordenacao($a['tecnico'])] <=> [$semB, -$b['total'], $this->ordenacao($b['tecnico'])];
            })
            ->values()
            ->all();

        foreach ($this->paginar($itensTecnicos, self::ITENS_POR_LISTA) as $i => $parte) {
            $slides[] = ['tipo' => 'tecnicos', 'secao' => 'Técnicos', 'pagina' => $i + 1, 'paginas' => $this->totalPaginas($itensTecnicos, self::ITENS_POR_LISTA), 'itens' => $parte];
        }

        $slides[] = [
            'tipo' => 'encerramento',
            'secao' => 'Encerramento',
            'total' => $resumo['total'],
            'locais' => $porLocal->count(),
            'tecnicos' => $porTecnico->filter(fn ($g, $nome) => $nome !== self::SEM_TECNICO)->count(),
        ];

        return $slides;
    }

    private function local(Chamado $c): string
    {
        $setor = trim((string) $c->setor);

        return $setor !== '' ? $setor : self::SEM_LOCAL;
    }

    private function tecnico(Chamado $c): string
    {
        $nome = trim((string) $c->tecnico_nome);

        return $nome !== '' ? $nome : self::SEM_TECNICO;
    }

    /** @param array<int, int> $numeros */
    private function linha(Chamado $c, array $numeros): array
    {
        $tecnico = trim((string) $c->tecnico_nome);
        $sala = trim((string) $c->sala);
        $problema = trim((string) $c->problema);

        return [
            'numero' => $numeros[$c->id] ?? $c->id,
            'problema' => $problema,
            'frase' => $this->frase($c->descricao, $problema),
            'tecnico' => $tecnico !== '' ? $tecnico : null,
            'sala' => $sala !== '' ? $sala : null,
            'status' => $c->status,
            'status_rotulo' => self::STATUS_ROTULO[$c->status] ?? (string) $c->status,
            'data' => $c->criado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y'),
        ];
    }

    /**
     * Mesma numeração cronológica exibida no resto do painel (1..N).
     *
     * @return array<int, int> id => número
     */
    private function numeracao(): array
    {
        return Chamado::orderBy('criado_em')->orderBy('id')->pluck('id')
            ->flip()
            ->map(fn (int $posicao) => $posicao + 1)
            ->all();
    }

    /** Chave de ordenação/agrupamento: minúsculas e sem acento ("Atenção" e "atencao" ficam juntas). */
    private function ordenacao(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto)), self::ACENTOS);
    }

    /** @return list<list<mixed>> */
    private function paginar(array $itens, int $tamanho): array
    {
        return array_chunk($itens, $tamanho);
    }

    private function totalPaginas(array $itens, int $tamanho): int
    {
        return max(1, (int) ceil(count($itens) / $tamanho));
    }

    // ---------------------------------------------------------------
    // Frase-resumo da descrição
    // ---------------------------------------------------------------

    /**
     * Resume a descrição em UMA frase curta, sempre pela mesma regra
     * (mesmo texto, mesma frase; nada é inventado, só trechos do que a
     * pessoa escreveu):
     *   1. tira cumprimentos e "por favor" do começo;
     *   2. usa a 1ª sentença; se for muito curta, junta a 2ª;
     *   3. limpa espaços e pontuação, põe a inicial em maiúscula;
     *   4. se passar de MAX_FRASE, corta no fim de uma palavra e põe "…";
     *   5. se ficar igual ao título do problema, não repete (devolve null).
     */
    public function frase(?string $descricao, string $problema = ''): ?string
    {
        $texto = trim((string) $descricao);
        if ($texto === '') {
            return null;
        }

        for ($i = 0; $i < 3; $i++) {
            $limpo = preg_replace('/^(?:ol[aá]|oi|bom\s+dia|boa\s+tarde|boa\s+noite|por\s+favor|favor|prezados?|prezadas?)[\s,;:.!?\-–]*/iu', '', $texto);
            if ($limpo === null || $limpo === $texto) {
                break;
            }
            $texto = $limpo;
        }

        $segmentos = preg_split('/(?<=[.!?])\s+|[\r\n]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $frase = '';
        $usadas = 0;
        foreach ($segmentos as $segmento) {
            $segmento = $this->aparar(preg_replace('/\s+/u', ' ', $segmento) ?? '');
            if (mb_strlen($segmento) < 2) {
                continue;
            }

            $segmento = $this->capitalizar($segmento);

            $frase = $frase === '' ? $segmento : $frase.'. '.$segmento;
            if (++$usadas >= 2 || mb_strlen($frase) >= self::MIN_FRASE) {
                break;
            }
        }

        if ($frase === '' || preg_match('/\p{L}{2,}/u', $frase) !== 1) {
            return null;
        }

        if ($this->ordenacao($frase) === $this->ordenacao($problema)) {
            return null;
        }

        $cortada = false;
        if (mb_strlen($frase) > self::MAX_FRASE) {
            $corte = mb_substr($frase, 0, self::MAX_FRASE);
            $espaco = mb_strrpos($corte, ' ');
            $frase = $this->aparar($espaco !== false && $espaco > 20 ? mb_substr($corte, 0, $espaco) : $corte);
            $cortada = true;
        }

        return $this->capitalizar($frase).($cortada ? '…' : '.');
    }

    private function capitalizar(string $texto): string
    {
        return mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }

    /** Tira espaços e pontuação das pontas (por regex, para não quebrar caracteres acentuados). */
    private function aparar(string $texto): string
    {
        return preg_replace('/^[\s.,;:!?\-–]+|[\s.,;:!?\-–]+$/u', '', $texto) ?? '';
    }
}
