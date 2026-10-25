<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { statusLabel } from '@/lib/format';
import type { Chamado, Paginated, ProblemaFrequente } from '@/types';

const props = defineProps<{
    problemas: ProblemaFrequente[];
    /** Período aplicado (0 = todo o histórico); repassado ao carregar os chamados. */
    dias: number;
}>();

type Lote = {
    itens: Chamado[];
    pagina: number;
    ultimaPagina: number;
    total: number;
    carregando: boolean;
    erro: boolean;
};

const max = computed(() => Math.max(1, ...props.problemas.map((p) => p.total)));
const aberto = ref<string | null>(null);
const lotes = reactive<Record<string, Lote>>({});

// Carrega os chamados de um problema 20 por vez, só quando a linha é aberta.
async function carregarMais(problema: ProblemaFrequente) {
    const lote = (lotes[problema.chave] ??= {
        itens: [],
        pagina: 0,
        ultimaPagina: 1,
        total: 0,
        carregando: false,
        erro: false,
    });

    if (lote.carregando || lote.pagina >= lote.ultimaPagina) return;

    lote.carregando = true;
    lote.erro = false;

    try {
        const params = new URLSearchParams({
            problema: problema.chave,
            page: String(lote.pagina + 1),
        });
        if (props.dias) params.set('dias', String(props.dias));

        const resposta = await fetch(`/chamados/search/lista?${params}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!resposta.ok) throw new Error(String(resposta.status));

        const dados = (await resposta.json()) as Paginated<Chamado>;
        lote.itens.push(...dados.data);
        lote.pagina = dados.meta.current_page;
        lote.ultimaPagina = dados.meta.last_page;
        lote.total = dados.meta.total;
    } catch {
        lote.erro = true;
    } finally {
        lote.carregando = false;
    }
}

function alternar(problema: ProblemaFrequente) {
    if (aberto.value === problema.chave) {
        aberto.value = null;
        return;
    }

    aberto.value = problema.chave;
    if (!lotes[problema.chave]) carregarMais(problema);
}

const formatoPercentual = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 });
</script>

<template>
    <ol class="pf-list">
        <li v-for="problema in props.problemas" :key="problema.chave" class="pf-item">
            <button
                type="button"
                class="pf-row"
                :aria-expanded="aberto === problema.chave"
                @click="alternar(problema)"
            >
                <span class="pf-rank" :class="{ 'pf-rank--top': problema.posicao <= 3 }">{{ problema.posicao }}º</span>

                <span class="pf-main">
                    <span class="pf-title">{{ problema.titulo }}</span>
                    <span class="pf-track">
                        <span class="pf-fill" :style="{ width: `${(problema.total / max) * 100}%` }" />
                    </span>
                </span>

                <span class="pf-numbers">
                    <span class="pf-total">{{ problema.total }}</span>
                    <span class="pf-percent">{{ formatoPercentual.format(problema.percentual) }}%</span>
                </span>

                <span class="pf-caret" aria-hidden="true">{{ aberto === problema.chave ? '▴' : '▾' }}</span>
            </button>

            <div v-if="aberto === problema.chave" class="pf-detail">
                <p class="pf-detail-title">Chamados relacionados</p>

                <p v-if="lotes[problema.chave]?.carregando && !lotes[problema.chave].itens.length" class="pf-note">
                    Carregando...
                </p>

                <ul v-if="lotes[problema.chave]?.itens.length" class="pf-chips">
                    <li
                        v-for="chamado in lotes[problema.chave].itens"
                        :key="chamado.id"
                        class="pf-chip"
                        :class="`pf-chip--${chamado.status}`"
                        :title="`${chamado.setor} · ${statusLabel[chamado.status]}`"
                    >
                        #{{ chamado.numero ?? chamado.id }}
                    </li>
                </ul>

                <p v-if="lotes[problema.chave]?.erro" class="pf-note pf-note--error">
                    Não foi possível carregar os chamados.
                </p>

                <div
                    v-if="lotes[problema.chave] && (lotes[problema.chave].pagina < lotes[problema.chave].ultimaPagina || lotes[problema.chave].erro)"
                    class="pf-more"
                >
                    <button
                        type="button"
                        class="pf-more-btn"
                        :disabled="lotes[problema.chave].carregando"
                        @click="carregarMais(problema)"
                    >
                        {{ lotes[problema.chave].carregando ? 'Carregando...' : lotes[problema.chave].erro ? 'Tentar de novo' : 'Carregar mais 20' }}
                    </button>
                    <span class="pf-note">{{ lotes[problema.chave].itens.length }} de {{ lotes[problema.chave].total }}</span>
                </div>
            </div>
        </li>
    </ol>
</template>

<style scoped>
.pf-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.pf-item {
    background: hsl(222 44% 8%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.7rem;
    overflow: hidden;
}

.pf-row {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.9rem;
    background: transparent;
    border: none;
    padding: 0.8rem 1rem;
    color: hsl(210 40% 92%);
    text-align: left;
    cursor: pointer;
}

.pf-row:hover {
    background: hsl(222 45% 10%);
}

.pf-rank {
    flex: none;
    min-width: 2.4rem;
    text-align: center;
    font-size: 0.78rem;
    font-weight: 700;
    color: hsl(215 20% 60%);
    background: hsl(222 40% 12%);
    border-radius: 0.45rem;
    padding: 0.3rem 0.4rem;
}

.pf-rank--top {
    color: hsl(213 94% 72%);
    background: hsl(217 91% 60% / 0.16);
}

.pf-main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.pf-title {
    font-size: 0.88rem;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.pf-track {
    display: block;
    height: 0.55rem;
    background: hsl(222 40% 12%);
    border-radius: 999px;
    overflow: hidden;
}

.pf-fill {
    display: block;
    height: 100%;
    min-width: 2px;
    background: linear-gradient(90deg, hsl(217 91% 45%), hsl(217 91% 62%));
    border-radius: 999px;
    transition: width 0.3s ease;
}

.pf-numbers {
    flex: none;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    min-width: 3.5rem;
}

.pf-total {
    font-size: 1.1rem;
    font-weight: 700;
    line-height: 1.1;
}

.pf-percent {
    font-size: 0.68rem;
    color: hsl(215 20% 55%);
}

.pf-caret {
    flex: none;
    color: hsl(215 20% 55%);
    font-size: 0.75rem;
}

.pf-detail {
    border-top: 1px solid hsl(222 33% 14%);
    padding: 0.85rem 1rem 1rem;
    background: hsl(222 46% 7%);
}

.pf-detail-title {
    font-size: 0.68rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: hsl(215 20% 55%);
    margin-bottom: 0.5rem;
}

.pf-chips {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.pf-chip {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 0.2rem 0.55rem;
    border-radius: 999px;
    cursor: default;
}

.pf-chip--aberto {
    background: hsl(217 91% 60% / 0.14);
    color: hsl(213 94% 68%);
}

.pf-chip--em_andamento {
    background: hsl(38 92% 50% / 0.16);
    color: hsl(38 92% 62%);
}

.pf-chip--fechado {
    background: hsl(142 71% 45% / 0.16);
    color: hsl(142 71% 58%);
}

.pf-note {
    font-size: 0.72rem;
    color: hsl(215 20% 55%);
}

.pf-note--error {
    color: hsl(0 84% 68%);
}

.pf-more {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-top: 0.7rem;
}

.pf-more-btn {
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 18%);
    color: hsl(210 40% 92%);
    border-radius: 0.5rem;
    padding: 0.3rem 0.75rem;
    font-size: 0.75rem;
    cursor: pointer;
}

.pf-more-btn:hover:not(:disabled) {
    border-color: hsl(217 91% 60% / 0.6);
}

.pf-more-btn:disabled {
    opacity: 0.5;
    cursor: wait;
}
</style>
