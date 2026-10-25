<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Pagination from '@/components/Pagination.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Chamado, Paginated, SemanaResumo } from '@/types';

const props = defineProps<{
    mes: { valor: string; label: string };
    total: number;
    semanas: SemanaResumo[];
    filtros: { busca: string; semana: number | null; agrupar: boolean };
    chamados: Paginated<Chamado>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Statistics', href: '/statistics' },
    { title: props.mes.label, href: `/statistics/mes/${props.mes.valor}` },
];

const url = `/statistics/mes/${props.mes.valor}`;

const busca = ref(props.filtros.busca);
const semanaAtiva = ref<number | null>(props.filtros.semana);
const agrupar = ref(props.filtros.agrupar);
const carregando = ref(false);
const expandidos = ref<number[]>([]);
let timer: ReturnType<typeof setTimeout> | undefined;

function visitar(page?: number) {
    router.get(
        url,
        {
            busca: busca.value.trim() || undefined,
            semana: semanaAtiva.value || undefined,
            agrupar: agrupar.value ? 1 : undefined,
            page: page && page > 1 ? page : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (carregando.value = true),
            onFinish: () => (carregando.value = false),
        },
    );
}

watch(busca, () => {
    clearTimeout(timer);
    timer = setTimeout(() => visitar(), 350);
});
onBeforeUnmount(() => clearTimeout(timer));

function escolherSemana(numero: number | null) {
    semanaAtiva.value = semanaAtiva.value === numero ? null : numero;
    visitar();
}

function alternarAgrupamento() {
    agrupar.value = !agrupar.value;
    visitar(props.chamados.meta.current_page);
}

function alternarDetalhe(id: number) {
    expandidos.value = expandidos.value.includes(id)
        ? expandidos.value.filter((x) => x !== id)
        : [...expandidos.value, id];
}

type Grupo = { chave: string; titulo: string | null; total: number | null; itens: Chamado[] };

// Agrupamento acontece só sobre os itens da página atual (20); o total de
// cada semana vem do resumo do mês inteiro.
const grupos = computed<Grupo[]>(() => {
    if (!props.filtros.agrupar) {
        return [{ chave: 'todos', titulo: null, total: null, itens: props.chamados.data }];
    }

    const mapa = new Map<number, Chamado[]>();
    for (const chamado of props.chamados.data) {
        const semana = chamado.semana ?? 0;
        mapa.set(semana, [...(mapa.get(semana) ?? []), chamado]);
    }

    return [...mapa.entries()]
        .sort(([a], [b]) => a - b)
        .map(([semana, itens]) => {
            const resumo = props.semanas.find((s) => s.numero === semana);
            return {
                chave: `semana-${semana}`,
                titulo: resumo ? `Semana ${semana} · ${resumo.inicio} a ${resumo.fim}` : 'Sem semana definida',
                total: resumo?.total ?? null,
                itens,
            };
        });
});

const temFiltro = computed(() => !!props.filtros.busca || !!props.filtros.semana);

function estrelas(avaliacao: number | null) {
    return avaliacao ? `${'★'.repeat(avaliacao)}${'☆'.repeat(Math.max(0, 5 - avaliacao))}` : '—';
}
</script>

<template>
    <Head :title="`Concluídos em ${props.mes.label}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="sm-wrap">
            <div class="sm-header">
                <div>
                    <Link href="/statistics" class="sm-back">← Voltar para estatísticas</Link>
                    <h1 class="sm-title">Chamados concluídos em {{ props.mes.label }}</h1>
                    <p class="sm-subtitle">
                        {{ props.total }} {{ props.total === 1 ? 'chamado concluído' : 'chamados concluídos' }} no mês
                    </p>
                </div>
            </div>

            <!-- Resumo por semana: clicar filtra, clicar de novo limpa -->
            <div class="sm-weeks" role="group" aria-label="Filtrar por semana">
                <button
                    type="button"
                    class="sm-week"
                    :class="{ 'sm-week--active': !props.filtros.semana }"
                    @click="escolherSemana(null)"
                >
                    <span class="sm-week-name">Mês inteiro</span>
                    <span class="sm-week-total">{{ props.total }}</span>
                </button>
                <button
                    v-for="semana in props.semanas"
                    :key="semana.numero"
                    type="button"
                    class="sm-week"
                    :class="{ 'sm-week--active': props.filtros.semana === semana.numero }"
                    @click="escolherSemana(semana.numero)"
                >
                    <span class="sm-week-name">Semana {{ semana.numero }}</span>
                    <span class="sm-week-range">{{ semana.inicio }} a {{ semana.fim }}</span>
                    <span class="sm-week-total">{{ semana.total }}</span>
                </button>
            </div>

            <div class="sm-card" :class="{ 'is-loading': carregando }">
                <div class="sm-toolbar">
                    <input
                        v-model="busca"
                        class="sm-search"
                        placeholder="Buscar por título, cliente, técnico ou solicitante..."
                    />
                    <label class="sm-toggle">
                        <input type="checkbox" :checked="agrupar" @change="alternarAgrupamento" />
                        <span>Agrupar por semana</span>
                    </label>
                </div>

                <div class="sm-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th class="col-id">#</th>
                                <th>Título</th>
                                <th>Cliente</th>
                                <th>Técnico</th>
                                <th class="col-date">Concluído em</th>
                                <th class="col-action"></th>
                            </tr>
                        </thead>

                        <tbody v-for="grupo in grupos" :key="grupo.chave">
                            <tr v-if="grupo.titulo" class="sm-group-row">
                                <td colspan="6">
                                    <span class="sm-group-title">{{ grupo.titulo }}</span>
                                    <span v-if="grupo.total !== null" class="sm-group-total">
                                        {{ grupo.total }} no total da semana
                                    </span>
                                </td>
                            </tr>

                            <template v-for="chamado in grupo.itens" :key="chamado.id">
                                <tr :class="{ 'sm-row--open': expandidos.includes(chamado.id) }">
                                    <td class="col-id">{{ chamado.numero ?? chamado.id }}</td>
                                    <td class="cell-title">{{ chamado.problema }}</td>
                                    <td class="cell-muted">{{ chamado.setor }}</td>
                                    <td class="cell-muted">{{ chamado.tecnico_nome || '—' }}</td>
                                    <td class="col-date">{{ formatDateTime(chamado.fechado_em) || '—' }}</td>
                                    <td class="col-action">
                                        <button
                                            type="button"
                                            class="sm-detail-btn"
                                            :aria-expanded="expandidos.includes(chamado.id)"
                                            @click="alternarDetalhe(chamado.id)"
                                        >
                                            {{ expandidos.includes(chamado.id) ? 'Ocultar' : 'Detalhes' }}
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="expandidos.includes(chamado.id)" class="sm-detail-row">
                                    <td colspan="6">
                                        <dl class="sm-detail">
                                            <div>
                                                <dt>Solicitante</dt>
                                                <dd>{{ chamado.solicitante_nome || '—' }}</dd>
                                            </div>
                                            <div>
                                                <dt>Contato</dt>
                                                <dd>
                                                    {{ chamado.solicitante_numero || '—' }}
                                                    <span v-if="chamado.numero_adicional"> · {{ chamado.numero_adicional }}</span>
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Sala</dt>
                                                <dd>{{ chamado.sala || '—' }}</dd>
                                            </div>
                                            <div>
                                                <dt>Prioridade</dt>
                                                <dd>{{ chamado.prioridade }}</dd>
                                            </div>
                                            <div>
                                                <dt>Aberto em</dt>
                                                <dd>{{ formatDateTime(chamado.criado_em) || '—' }}</dd>
                                            </div>
                                            <div>
                                                <dt>Prazo</dt>
                                                <dd>{{ formatDate(chamado.prazo) }}</dd>
                                            </div>
                                            <div>
                                                <dt>Data de coleta</dt>
                                                <dd>{{ formatDate(chamado.data_coleta) }}</dd>
                                            </div>
                                            <div>
                                                <dt>Avaliação</dt>
                                                <dd class="sm-stars">{{ estrelas(chamado.avaliacao) }}</dd>
                                            </div>
                                            <div class="sm-detail-wide">
                                                <dt>Descrição</dt>
                                                <dd>{{ chamado.descricao || 'Sem descrição.' }}</dd>
                                            </div>
                                            <div class="sm-detail-wide">
                                                <dt>Laudo técnico</dt>
                                                <dd>{{ chamado.laudo_tecnico || 'Sem laudo registrado.' }}</dd>
                                            </div>
                                        </dl>
                                    </td>
                                </tr>
                            </template>
                        </tbody>

                        <tbody v-if="!props.chamados.data.length">
                            <tr>
                                <td colspan="6" class="empty">
                                    {{
                                        temFiltro
                                            ? 'Nenhum chamado concluído corresponde a esse filtro.'
                                            : 'Nenhum chamado foi concluído neste mês.'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Pagination :meta="props.chamados.meta" :disabled="carregando" @change="visitar" />
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.sm-wrap {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1rem;
}

.sm-back {
    font-size: 0.78rem;
    color: hsl(217 91% 65%);
    text-decoration: none;
}

.sm-back:hover {
    text-decoration: underline;
}

.sm-title {
    font-size: 1.35rem;
    font-weight: 700;
    color: hsl(210 40% 96%);
    margin-top: 0.4rem;
    text-transform: capitalize;
}

.sm-subtitle {
    font-size: 0.8rem;
    color: hsl(215 20% 55%);
    margin-top: 0.15rem;
}

.sm-weeks {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(8.5rem, 1fr));
    gap: 0.6rem;
}

.sm-week {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    text-align: left;
    background: hsl(222 50% 6%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.75rem;
    padding: 0.7rem 0.85rem;
    cursor: pointer;
    color: hsl(210 40% 92%);
    transition: border-color 0.15s ease, background 0.15s ease;
}

.sm-week:hover {
    border-color: hsl(217 91% 60% / 0.5);
}

.sm-week--active {
    border-color: hsl(217 91% 60%);
    background: hsl(217 91% 60% / 0.1);
}

.sm-week-name {
    font-size: 0.78rem;
    font-weight: 600;
}

.sm-week-range {
    font-size: 0.68rem;
    color: hsl(215 20% 55%);
}

.sm-week-total {
    font-size: 1.35rem;
    font-weight: 700;
    color: hsl(142 71% 58%);
    line-height: 1.2;
}

.sm-card {
    background: hsl(222 50% 5%);
    border: 1px solid hsl(222 33% 13%);
    border-radius: 0.75rem;
    overflow: hidden;
    color: hsl(210 40% 92%);
}

.sm-card.is-loading .sm-scroll {
    opacity: 0.55;
    transition: opacity 0.15s ease;
}

.sm-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid hsl(222 33% 13%);
}

.sm-search {
    flex: 1;
    min-width: 14rem;
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 13%);
    border-radius: 0.6rem;
    padding: 0.55rem 0.85rem;
    font-size: 0.85rem;
    color: hsl(210 40% 92%);
}

.sm-search:focus {
    outline: none;
    border-color: hsl(217 91% 60%);
}

.sm-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.82rem;
    cursor: pointer;
    user-select: none;
}

.sm-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.85rem;
}

th {
    text-align: left;
    padding: 0.75rem 1rem;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: hsl(215 20% 55%);
    border-bottom: 1px solid hsl(222 33% 13%);
    white-space: nowrap;
}

td {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid hsl(222 33% 11%);
    vertical-align: top;
}

tbody tr:hover:not(.sm-group-row):not(.sm-detail-row) {
    background: hsl(222 45% 9%);
}

.col-id {
    width: 3.5rem;
    color: hsl(215 16% 47%);
}

.col-date {
    white-space: nowrap;
    color: hsl(215 20% 65%);
}

.col-action {
    width: 6rem;
    text-align: right;
}

.cell-title {
    font-weight: 600;
}

.cell-muted {
    color: hsl(215 20% 65%);
}

.empty {
    text-align: center;
    padding: 2.5rem 1rem;
    color: hsl(215 16% 47%);
}

.sm-group-row td {
    background: hsl(222 44% 8%);
    border-bottom: 1px solid hsl(222 33% 14%);
    padding: 0.55rem 1rem;
}

.sm-group-title {
    font-size: 0.78rem;
    font-weight: 700;
    color: hsl(213 94% 72%);
}

.sm-group-total {
    margin-left: 0.75rem;
    font-size: 0.7rem;
    color: hsl(215 20% 55%);
}

.sm-detail-btn {
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 18%);
    border-radius: 0.5rem;
    padding: 0.3rem 0.7rem;
    font-size: 0.75rem;
    color: hsl(210 40% 92%);
    cursor: pointer;
}

.sm-detail-btn:hover {
    border-color: hsl(217 91% 60% / 0.6);
}

.sm-row--open td {
    border-bottom-color: transparent;
}

.sm-detail-row td {
    background: hsl(222 46% 7%);
    padding: 1rem 1.25rem 1.25rem;
}

.sm-detail {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: 0.9rem 1.25rem;
    margin: 0;
}

.sm-detail dt {
    font-size: 0.66rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: hsl(215 20% 55%);
    margin-bottom: 0.15rem;
}

.sm-detail dd {
    margin: 0;
    font-size: 0.83rem;
    color: hsl(210 40% 92%);
    overflow-wrap: anywhere;
    white-space: pre-line;
}

.sm-detail-wide {
    grid-column: 1 / -1;
}

.sm-stars {
    color: hsl(38 92% 60%);
    letter-spacing: 0.1em;
}
</style>
