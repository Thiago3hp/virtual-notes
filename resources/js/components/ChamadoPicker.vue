<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Chamado, Paginated } from '@/types';

type Opcao = { id: number; problema: string };

const props = defineProps<{
    modelValue: number | '';
    /** Chamado já vinculado (pra mostrar o rótulo sem precisar buscar). */
    selecionado?: Opcao | null;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: number | ''];
}>();

const raiz = ref<HTMLElement | null>(null);
const aberto = ref(false);
const busca = ref('');
const itens = ref<Chamado[]>([]);
const pagina = ref(0);
const ultimaPagina = ref(1);
const total = ref(0);
const carregando = ref(false);
const erro = ref(false);

const escolhido = ref<Opcao | null>(props.selecionado ?? null);

watch(
    () => props.modelValue,
    (valor) => {
        if (valor === '') escolhido.value = null;
        else if (props.selecionado?.id === valor) escolhido.value = props.selecionado;
    },
);

const rotulo = computed(() =>
    escolhido.value ? `#${escolhido.value.id} — ${escolhido.value.problema}` : 'Sem ordem de chamado',
);

// Controla respostas fora de ordem: só vale a última busca disparada.
let requisicao = 0;

async function carregar(reiniciar: boolean) {
    if (reiniciar) {
        itens.value = [];
        pagina.value = 0;
        ultimaPagina.value = 1;
        total.value = 0;
    }

    if (carregando.value && !reiniciar) return;
    if (pagina.value >= ultimaPagina.value) return;

    const minha = ++requisicao;
    carregando.value = true;
    erro.value = false;

    try {
        const params = new URLSearchParams({ page: String(pagina.value + 1) });
        if (busca.value.trim()) params.set('busca', busca.value.trim());

        const resposta = await fetch(`/chamados/search/lista?${params}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!resposta.ok) throw new Error(String(resposta.status));

        const dados = (await resposta.json()) as Paginated<Chamado>;
        if (minha !== requisicao) return;

        itens.value.push(...dados.data);
        pagina.value = dados.meta.current_page;
        ultimaPagina.value = dados.meta.last_page;
        total.value = dados.meta.total;
    } catch {
        if (minha === requisicao) erro.value = true;
    } finally {
        if (minha === requisicao) carregando.value = false;
    }
}

function alternar() {
    aberto.value = !aberto.value;
    if (aberto.value && !itens.value.length) carregar(true);
}

let timer: ReturnType<typeof setTimeout> | undefined;
watch(busca, () => {
    clearTimeout(timer);
    timer = setTimeout(() => carregar(true), 300);
});

function escolher(chamado: Chamado | null) {
    escolhido.value = chamado ? { id: chamado.id, problema: chamado.problema } : null;
    emit('update:modelValue', chamado ? chamado.id : '');
    aberto.value = false;
}

function foraDoComponente(evento: MouseEvent) {
    if (aberto.value && raiz.value && !raiz.value.contains(evento.target as Node)) aberto.value = false;
}

onMounted(() => document.addEventListener('mousedown', foraDoComponente));
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', foraDoComponente);
    clearTimeout(timer);
});
</script>

<template>
    <div ref="raiz" class="cp">
        <button type="button" class="cp-trigger" :aria-expanded="aberto" @click="alternar">
            <span class="cp-label">{{ rotulo }}</span>
            <span class="cp-caret" aria-hidden="true">▾</span>
        </button>

        <div v-if="aberto" class="cp-panel">
            <input v-model="busca" class="cp-search" placeholder="Buscar por título ou cliente..." autocomplete="off" />

            <ul class="cp-list">
                <li>
                    <button type="button" class="cp-option" :class="{ 'cp-option--active': modelValue === '' }" @click="escolher(null)">
                        Sem ordem de chamado
                    </button>
                </li>
                <li v-for="chamado in itens" :key="chamado.id">
                    <button
                        type="button"
                        class="cp-option"
                        :class="{ 'cp-option--active': modelValue === chamado.id }"
                        @click="escolher(chamado)"
                    >
                        #{{ chamado.id }} — {{ chamado.problema }}
                        <span class="cp-sector">{{ chamado.setor }}</span>
                    </button>
                </li>
            </ul>

            <p v-if="carregando && !itens.length" class="cp-note">Carregando...</p>
            <p v-else-if="!carregando && !erro && !itens.length" class="cp-note">Nenhum chamado encontrado.</p>
            <p v-if="erro" class="cp-note cp-note--error">Não foi possível carregar os chamados.</p>

            <div v-if="pagina < ultimaPagina || erro" class="cp-footer">
                <button type="button" class="cp-more" :disabled="carregando" @click="carregar(false)">
                    {{ carregando ? 'Carregando...' : erro ? 'Tentar de novo' : 'Carregar mais 20' }}
                </button>
                <span class="cp-count">{{ itens.length }} de {{ total }}</span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.cp {
    position: relative;
    flex: 1.4;
    min-width: 0;
}

.cp-trigger {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 16%);
    border-radius: 0.65rem;
    padding: 0.6rem 0.75rem;
    font-size: 0.875rem;
    color: hsl(210 40% 94%);
    cursor: pointer;
    text-align: left;
}

.cp-trigger:focus-visible {
    outline: none;
    border-color: hsl(217 91% 60%);
}

.cp-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.cp-caret {
    color: hsl(215 20% 55%);
    font-size: 0.75rem;
}

.cp-panel {
    position: absolute;
    z-index: 30;
    top: calc(100% + 0.35rem);
    left: 0;
    right: 0;
    min-width: 18rem;
    background: hsl(222 50% 7%);
    border: 1px solid hsl(222 33% 18%);
    border-radius: 0.75rem;
    padding: 0.6rem;
    box-shadow: 0 12px 32px hsl(222 60% 2% / 0.6);
}

.cp-search {
    width: 100%;
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 16%);
    border-radius: 0.5rem;
    padding: 0.45rem 0.65rem;
    font-size: 0.8rem;
    color: hsl(210 40% 94%);
}

.cp-search:focus {
    outline: none;
    border-color: hsl(217 91% 60%);
}

.cp-list {
    list-style: none;
    margin: 0.5rem 0 0;
    padding: 0;
    max-height: 14rem;
    overflow-y: auto;
}

.cp-option {
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.1rem;
    background: transparent;
    border: none;
    border-radius: 0.45rem;
    padding: 0.45rem 0.55rem;
    font-size: 0.8rem;
    color: hsl(210 40% 92%);
    text-align: left;
    cursor: pointer;
}

.cp-option:hover {
    background: hsl(222 45% 11%);
}

.cp-option--active {
    background: hsl(217 91% 60% / 0.14);
    color: hsl(213 94% 72%);
}

.cp-sector {
    font-size: 0.68rem;
    color: hsl(215 20% 55%);
}

.cp-note {
    font-size: 0.75rem;
    color: hsl(215 20% 55%);
    padding: 0.5rem 0.25rem 0;
}

.cp-note--error {
    color: hsl(0 84% 68%);
}

.cp-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 0.5rem;
}

.cp-more {
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 18%);
    color: hsl(210 40% 92%);
    border-radius: 0.5rem;
    padding: 0.3rem 0.75rem;
    font-size: 0.75rem;
    cursor: pointer;
}

.cp-more:disabled {
    opacity: 0.5;
    cursor: wait;
}

.cp-count {
    font-size: 0.7rem;
    color: hsl(215 20% 55%);
}
</style>
