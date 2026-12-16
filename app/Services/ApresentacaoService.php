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
 *      chamados em ordem cronológica: nº, problema, palavras-chave da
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

    public const MAX_PALAVRAS = 4;

    private const SEM_LOCAL = 'Sem local';

    private const SEM_TECNICO = 'Sem técnico';

    public const STATUS = ['aberto', 'em_andamento', 'fechado'];

    public const STATUS_ROTULO = [
        'aberto' => 'Aberto',
        'em_andamento' => 'Em andamento',
        'fechado' => 'Concluído',
    ];

    private const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /**
     * Palavras sem valor de "palavra-chave", já sem acento e em minúsculas
     * (a comparação é feita na forma normalizada).
     */
    private const STOPWORDS = [
        'a', 'o', 'as', 'os', 'um', 'uma', 'uns', 'umas', 'de', 'da', 'do', 'das', 'dos', 'em', 'na', 'no', 'nas', 'nos',
        'por', 'para', 'pra', 'pro', 'com', 'sem', 'sob', 'sobre', 'ate', 'apos', 'entre', 'ao', 'aos', 'num', 'numa',
        'e', 'ou', 'mas', 'que', 'se', 'ja', 'nao', 'sim', 'muito', 'muita', 'muitos', 'muitas', 'mais', 'menos', 'bem',
        'mal', 'so', 'tambem', 'como', 'quando', 'onde', 'porque', 'pois', 'qual', 'quais', 'quem',
        'eu', 'tu', 'ele', 'ela', 'eles', 'elas', 'me', 'te', 'lhe', 'meu', 'minha', 'meus', 'minhas', 'seu', 'sua', 'seus',
        'suas', 'nosso', 'nossa', 'este', 'esta', 'esse', 'essa', 'estes', 'estas', 'isto', 'isso', 'aquilo', 'aquele', 'aquela',
        'foi', 'ser', 'sao', 'estao', 'estava', 'estou', 'estamos', 'tem', 'tinha', 'ter', 'ha', 'havia', 'fazer', 'faz', 'fez',
        'ficou', 'fica', 'ficar', 'ficando', 'dando', 'deu', 'da', 'dar', 'apresenta', 'apresentando', 'aparece', 'aparecendo',
        'preciso', 'precisa', 'precisamos', 'precisando', 'gostaria', 'queria', 'quero', 'favor', 'solicito', 'solicitamos',
        'pedido', 'chamado', 'problema', 'problemas', 'urgente', 'ajuda', 'ajudar', 'verificar', 'verifica', 'olhar', 'ver',
        'bom', 'boa', 'dia', 'tarde', 'noite', 'obrigado', 'obrigada', 'la', 'aqui', 'ai', 'hoje', 'ontem', 'vez', 'vezes',
        'toda', 'todo', 'todos', 'todas', 'outro', 'outra', 'outros', 'outras', 'mesmo', 'mesma', 'cada', 'qualquer', 'pode',
        'podem', 'poderia', 'podia', 'uso', 'usar', 'usando', 'coisa', 'algo', 'alguma', 'algum', 'desde', 'durante', 'etc',
    ];

    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    ];

    /** @var array<string, true>|null */
    private static ?array $stopwordsSet = null;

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
            'palavras' => $this->palavrasChave($c->descricao, $problema),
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
    // Palavras-chave da descrição
    // ---------------------------------------------------------------

    /**
     * Resume a descrição em até $max palavras-chave, sempre pelo mesmo
     * critério: ignora palavras comuns, números e as que já aparecem no
     * título do problema; ordena por quantas vezes aparece (mais primeiro)
     * e, no empate, pela ordem em que aparece no texto. Mesmo texto, mesmo
     * resultado.
     *
     * @return list<string>
     */
    public function palavrasChave(?string $descricao, string $problema = '', int $max = self::MAX_PALAVRAS): array
    {
        $texto = trim((string) $descricao);
        if ($texto === '') {
            return [];
        }

        $jaNoTitulo = [];
        foreach ($this->tokens($problema) as $token) {
            $jaNoTitulo[$this->chave($token)] = true;
        }

        $contagem = [];
        $exibicao = [];
        $posicao = [];

        foreach ($this->tokens($texto) as $i => $token) {
            $chave = $this->chave($token);

            if (mb_strlen($chave) < 3 || ctype_digit($chave) || isset($this->stopwords()[$chave]) || isset($jaNoTitulo[$chave])) {
                continue;
            }

            $contagem[$chave] = ($contagem[$chave] ?? 0) + 1;
            $exibicao[$chave] ??= $token;
            $posicao[$chave] ??= $i;
        }

        $chaves = array_keys($contagem);
        usort($chaves, fn (string $a, string $b) => [-$contagem[$a], $posicao[$a]] <=> [-$contagem[$b], $posicao[$b]]);

        return array_map(
            fn (string $chave) => mb_strtoupper(mb_substr($exibicao[$chave], 0, 1)).mb_substr($exibicao[$chave], 1),
            array_slice($chaves, 0, $max)
        );
    }

    /** @return list<string> */
    private function tokens(string $texto): array
    {
        $partes = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($texto), -1, PREG_SPLIT_NO_EMPTY);

        return $partes === false ? [] : $partes;
    }

    /**
     * Forma comparável de uma palavra: sem acento e sem plural simples,
     * para "impressora" e "impressoras" contarem como a mesma.
     */
    private function chave(string $palavra): string
    {
        $sem = strtr($palavra, self::ACENTOS);

        if (preg_match('/(ores|ares|eres|ires)$/', $sem) === 1 && strlen($sem) > 6) {
            return substr($sem, 0, -2);
        }

        if (strlen($sem) > 4 && str_ends_with($sem, 's') && ! str_ends_with($sem, 'ss')) {
            return substr($sem, 0, -1);
        }

        return $sem;
    }

    /** @return array<string, true> */
    private function stopwords(): array
    {
        return self::$stopwordsSet ??= array_fill_keys(array_map(fn (string $p) => $this->chave($p), self::STOPWORDS), true);
    }
}
