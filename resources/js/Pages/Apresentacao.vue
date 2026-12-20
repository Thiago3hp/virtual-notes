<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import ApresentacaoSlide from '@/components/ApresentacaoSlide.vue';
import { baixarPptx } from '@/lib/apresentacaoPptx';
import type { BreadcrumbItem, ChamadoStatus, ResumoApresentacao, Slide } from '@/types';

const props = defineProps<{
    filtros: { mes: string | null; status: ChamadoStatus | null };
    resumo: ResumoApresentacao;
    meses: { valor: string; label: string }[];
    slides: Slide[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Apresentação', href: '/apresentacao' }];

// ---------------------------------------------------------------
// Configuração (antes de apresentar)
// ---------------------------------------------------------------
const mes = ref(props.filtros.mes ?? '');
const status = ref<ChamadoStatus | ''>(props.filtros.status ?? '');
const carregando = ref(false);

function aplicarFiltros() {
    router.get(
        '/apresentacao',
        { mes: mes.value || undefined, status: status.value || undefined },
        {
            preserveScroll: true,
            replace: true,
            onStart: () => (carregando.value = true),
            onFinish: () => (carregando.value = false),
        },
    );
}

watch([mes, status], aplicarFiltros);

// Roteiro: os slides agrupados por seção, na ordem em que serão exibidos.
const roteiro = computed(() => {
    const grupos: { secao: string; primeiro: number; quantidade: number }[] = [];

    props.slides.forEach((slide, indice) => {
        const ultimo = grupos[grupos.length - 1];
        if (ultimo && ultimo.secao === slide.secao) {
            ultimo.quantidade += 1;
        } else {
            grupos.push({ secao: slide.secao, primeiro: indice, quantidade: 1 });
        }
    });

    return grupos;
});

// ---------------------------------------------------------------
// Download em slides (.pptx)
// ---------------------------------------------------------------
const baixando = ref(false);
const erroDownload = ref<string | null>(null);

// O arquivo é montado aqui no navegador com os mesmos slides da apresentação.
async function baixar() {
    if (!props.slides.length || baixando.value) return;

    baixando.value = true;
    erroDownload.value = null;

    try {
        await baixarPptx(props.slides, { periodo: props.resumo.periodo, filtro_status: props.resumo.filtro_status });
    } catch (erro) {
        console.error('Falha ao gerar o .pptx:', erro);
        erroDownload.value = 'Não foi possível gerar o arquivo de slides. Tente de novo.';
    } finally {
        baixando.value = false;
    }
}

// ---------------------------------------------------------------
// Apresentação
// ---------------------------------------------------------------
const apresentando = ref(false);
const indice = ref(0);
const palco = ref<HTMLElement | null>(null);
const emTelaCheia = ref(false);

const atual = computed(() => props.slides[indice.value]);
const total = computed(() => props.slides.length);
const progresso = computed(() => (total.value > 1 ? (indice.value / (total.value - 1)) * 100 : 100));

async function iniciar(a = 0) {
    if (!props.slides.length) return;

    indice.value = Math.min(Math.max(a, 0), props.slides.length - 1);
    apresentando.value = true;
    await nextTick();

    // Tela cheia é um extra: se o navegador negar, a apresentação segue em janela.
    try {
        await palco.value?.requestFullscreen?.();
    } catch {
        // sem tela cheia
    }
}

function sair() {
    apresentando.value = false;
    if (document.fullscreenElement) document.exitFullscreen?.().catch(() => undefined);
}

function proximo() {
    if (indice.value < total.value - 1) indice.value += 1;
}

function anterior() {
    if (indice.value > 0) indice.value -= 1;
}

function alternarTelaCheia() {
    if (document.fullscreenElement) {
        document.exitFullscreen?.().catch(() => undefined);
    } else {
        palco.value?.requestFullscreen?.().catch(() => undefined);
    }
}

function aoPressionarTecla(evento: KeyboardEvent) {
    switch (evento.key) {
        case 'ArrowRight':
        case 'ArrowDown':
        case 'PageDown':
        case ' ':
        case 'Enter':
            evento.preventDefault();
            proximo();
            break;
        case 'ArrowLeft':
        case 'ArrowUp':
        case 'PageUp':
        case 'Backspace':
            evento.preventDefault();
            anterior();
            break;
        case 'Home':
            evento.preventDefault();
            indice.value = 0;
            break;
        case 'End':
            evento.preventDefault();
            indice.value = total.value - 1;
            break;
        case 'f':
        case 'F':
            alternarTelaCheia();
            break;
        case 'Escape':
            sair();
            break;
    }
}

function aoMudarTelaCheia() {
    const ativa = !!document.fullscreenElement;
    // Sair da tela cheia (Esc) encerra a apresentação.
    if (emTelaCheia.value && !ativa && apresentando.value) sair();
    emTelaCheia.value = ativa;
}

// Gestos: arrastar para a esquerda avança, para a direita volta.
let toqueInicial: number | null = null;
function aoTocar(evento: TouchEvent) {
    toqueInicial = evento.changedTouches[0]?.clientX ?? null;
}
function aoSoltar(evento: TouchEvent) {
    if (toqueInicial === null) return;
    const delta = (evento.changedTouches[0]?.clientX ?? toqueInicial) - toqueInicial;
    toqueInicial = null;
    if (Math.abs(delta) < 50) return;
    if (delta < 0) proximo();
    else anterior();
}

watch(apresentando, (ativo) => {
    if (ativo) {
        window.addEventListener('keydown', aoPressionarTecla);
        document.addEventListener('fullscreenchange', aoMudarTelaCheia);
        document.body.style.overflow = 'hidden';
    } else {
        window.removeEventListener('keydown', aoPressionarTecla);
        document.removeEventListener('fullscreenchange', aoMudarTelaCheia);
        document.body.style.overflow = '';
        emTelaCheia.value = false;
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', aoPressionarTecla);
    document.removeEventListener('fullscreenchange', aoMudarTelaCheia);
    document.body.style.overflow = '';
});
</script>

<template>
    <Head title="Apresentação" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="ap-wrap">
            <div>
                <h1 class="ap-title">Apresentação dos chamados</h1>
                <p class="ap-subtitle">
                    Slides com problema, frase-resumo da descrição, técnico e local, sempre na mesma ordem.
                </p>
            </div>

            <div class="ap-card" :class="{ 'is-loading': carregando }">
                <div class="ap-filters">
                    <label class="ap-field">
                        <span class="ap-label">Período</span>
                        <select v-model="mes" class="ap-select">
                            <option value="">Todo o período</option>
                            <option v-for="m in props.meses" :key="m.valor" :value="m.valor">{{ m.label }}</option>
                        </select>
                    </label>

                    <label class="ap-field">
                        <span class="ap-label">Status</span>
                        <select v-model="status" class="ap-select">
                            <option value="">Todos</option>
                            <option value="aberto">Aberto</option>
                            <option value="em_andamento">Em andamento</option>
                            <option value="fechado">Concluído</option>
                        </select>
                    </label>

                    <div class="ap-buttons">
                        <button
                            type="button"
                            class="ap-download"
                            :disabled="!props.slides.length || carregando || baixando"
                            title="Baixa os mesmos slides em um arquivo do PowerPoint (também abre no Google Slides)"
                            @click="baixar"
                        >
                            {{ baixando ? 'Gerando…' : '⬇ Baixar slides (.pptx)' }}
                        </button>
                        <button type="button" class="ap-start" :disabled="!props.slides.length || carregando" @click="iniciar(0)">
                            ▶ Iniciar apresentação
                        </button>
                    </div>
                </div>

                <p v-if="erroDownload" class="ap-notice ap-notice--erro" role="alert">{{ erroDownload }}</p>

                <ul class="ap-stats">
                    <li class="ap-stat">
                        <span class="ap-stat-value">{{ props.resumo.total }}</span>
                        <span class="ap-stat-label">Chamados</span>
                    </li>
                    <li class="ap-stat">
                        <span class="ap-stat-value">{{ props.resumo.por_status.aberto }}</span>
                        <span class="ap-stat-label">Abertos</span>
                    </li>
                    <li class="ap-stat">
                        <span class="ap-stat-value">{{ props.resumo.por_status.em_andamento }}</span>
                        <span class="ap-stat-label">Em andamento</span>
                    </li>
                    <li class="ap-stat">
                        <span class="ap-stat-value">{{ props.resumo.por_status.fechado }}</span>
                        <span class="ap-stat-label">Concluídos</span>
                    </li>
                </ul>

                <p v-if="props.resumo.excede_limite" class="ap-notice">
                    Há {{ props.resumo.total }} chamados nesse filtro, acima do limite de {{ props.resumo.limite }} por
                    apresentação. Escolha um período ou um status para reduzir a lista.
                </p>
                <p v-else-if="!props.resumo.total" class="ap-notice">Nenhum chamado nesse filtro.</p>

                <div v-if="roteiro.length" class="ap-outline">
                    <h2 class="ap-outline-title">Roteiro ({{ total }} {{ total === 1 ? 'slide' : 'slides' }})</h2>
                    <ol class="ap-outline-list">
                        <li v-for="item in roteiro" :key="item.primeiro">
                            <button type="button" class="ap-outline-item" @click="iniciar(item.primeiro)">
                                <span class="ap-outline-name">{{ item.secao }}</span>
                                <span class="ap-outline-meta">
                                    {{ item.quantidade === 1 ? `slide ${item.primeiro + 1}` : `slides ${item.primeiro + 1}–${item.primeiro + item.quantidade}` }}
                                </span>
                            </button>
                        </li>
                    </ol>
                </div>

                <p class="ap-hint">
                    Atalhos: setas, espaço ou Enter avançam e voltam · F alterna tela cheia · Esc sai. No celular, arraste
                    para os lados.
                </p>
            </div>
        </div>

        <!-- Modo apresentação -->
        <div
            v-if="apresentando && atual"
            ref="palco"
            class="stage"
            role="dialog"
            aria-label="Apresentação dos chamados"
            @touchstart.passive="aoTocar"
            @touchend.passive="aoSoltar"
        >
            <div class="stage-bar" aria-hidden="true">
                <div class="stage-bar-fill" :style="{ width: `${progresso}%` }" />
            </div>

            <header class="stage-top">
                <span class="stage-section">{{ atual.secao }}</span>
                <div class="stage-top-actions">
                    <button type="button" class="stage-btn" :disabled="baixando" @click="baixar">
                        {{ baixando ? 'Gerando…' : '⬇ Baixar .pptx' }}
                    </button>
                    <button type="button" class="stage-btn" @click="sair">✕ Sair</button>
                </div>
            </header>

            <main class="stage-body">
                <Transition name="fade" mode="out-in">
                    <ApresentacaoSlide :key="indice" :slide="atual" />
                </Transition>
            </main>

            <footer class="stage-bottom">
                <button type="button" class="stage-btn" :disabled="indice === 0" @click="anterior">‹ Anterior</button>
                <span class="stage-counter" aria-live="polite">{{ indice + 1 }} / {{ total }}</span>
                <button type="button" class="stage-btn" @click="alternarTelaCheia">{{ emTelaCheia ? 'Sair da tela cheia' : 'Tela cheia' }}</button>
                <button type="button" class="stage-btn stage-btn--primary" :disabled="indice === total - 1" @click="proximo">Próximo ›</button>
            </footer>
        </div>
    </AppLayout>
</template>

<style scoped>
.ap-wrap {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1rem;
}

.ap-title {
    font-size: 1.35rem;
    font-weight: 700;
    color: hsl(210 40% 96%);
}

.ap-subtitle {
    margin-top: 0.15rem;
    font-size: 0.8rem;
    color: hsl(215 20% 55%);
}

.ap-card {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    background: hsl(222 50% 6%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.9rem;
    padding: 1.25rem;
    color: hsl(210 40% 92%);
}

.ap-card.is-loading {
    opacity: 0.6;
    transition: opacity 0.15s ease;
}

.ap-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.9rem;
}

.ap-field {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.ap-label {
    font-size: 0.68rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: hsl(215 20% 55%);
}

.ap-select {
    min-width: 12rem;
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 16%);
    border-radius: 0.6rem;
    padding: 0.55rem 0.75rem;
    font-size: 0.85rem;
    color: hsl(210 40% 94%);
    text-transform: capitalize;
}

.ap-select option[value=''],
.ap-select option[value='aberto'],
.ap-select option[value='em_andamento'],
.ap-select option[value='fechado'] {
    text-transform: none;
}

.ap-buttons {
    margin-left: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
}

.ap-download {
    background: hsl(222 44% 12%);
    border: 1px solid hsl(222 33% 22%);
    border-radius: 0.6rem;
    padding: 0.65rem 1.1rem;
    font-size: 0.9rem;
    font-weight: 600;
    color: hsl(210 40% 94%);
    cursor: pointer;
}

.ap-download:hover:not(:disabled) {
    border-color: hsl(217 91% 60% / 0.6);
}

.ap-download:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.ap-start {
    background: hsl(217 91% 60%);
    border: none;
    border-radius: 0.6rem;
    padding: 0.65rem 1.2rem;
    font-size: 0.9rem;
    font-weight: 700;
    color: white;
    cursor: pointer;
}

.ap-start:hover:not(:disabled) {
    background: hsl(217 91% 55%);
}

.ap-start:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.ap-stats {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
    gap: 0.7rem;
}

.ap-stat {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    background: hsl(222 44% 8%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.7rem;
    padding: 0.75rem 0.9rem;
}

.ap-stat-value {
    font-size: 1.5rem;
    font-weight: 700;
}

.ap-stat-label {
    font-size: 0.72rem;
    color: hsl(215 20% 60%);
}

.ap-notice {
    background: hsl(38 92% 50% / 0.12);
    border: 1px solid hsl(38 92% 50% / 0.35);
    border-radius: 0.6rem;
    padding: 0.7rem 0.9rem;
    font-size: 0.82rem;
    color: hsl(38 92% 72%);
}

.ap-notice--erro {
    background: hsl(0 84% 60% / 0.12);
    border-color: hsl(0 84% 60% / 0.4);
    color: hsl(0 84% 75%);
}

.stage-top-actions {
    display: flex;
    gap: 0.6rem;
}

.ap-outline-title {
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: hsl(215 20% 55%);
    margin-bottom: 0.5rem;
}

.ap-outline-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    max-height: 22rem;
    overflow-y: auto;
}

.ap-outline-item {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    background: hsl(222 44% 8%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.55rem;
    padding: 0.5rem 0.8rem;
    font-size: 0.82rem;
    color: hsl(210 40% 92%);
    text-align: left;
    cursor: pointer;
}

.ap-outline-item:hover {
    border-color: hsl(217 91% 60% / 0.5);
}

.ap-outline-meta {
    font-size: 0.7rem;
    color: hsl(215 20% 55%);
    white-space: nowrap;
}

.ap-hint {
    font-size: 0.72rem;
    color: hsl(215 20% 55%);
}

/* ---------- palco ---------- */
.stage {
    position: fixed;
    inset: 0;
    z-index: 100;
    display: flex;
    flex-direction: column;
    background: radial-gradient(ellipse at top, hsl(222 47% 11%), hsl(222 50% 5%));
    color: hsl(210 40% 96%);
}

.stage-bar {
    height: 4px;
    background: hsl(222 33% 14%);
}

.stage-bar-fill {
    height: 100%;
    background: hsl(217 91% 60%);
    transition: width 0.25s ease;
}

.stage-top,
.stage-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.75rem 1.25rem;
}

.stage-section {
    font-size: 0.8rem;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: hsl(215 20% 62%);
}

.stage-body {
    flex: 1;
    min-height: 0;
    display: flex;
    align-items: center;
    overflow-y: auto;
}

.stage-counter {
    font-size: 0.9rem;
    font-weight: 700;
    color: hsl(215 20% 70%);
}

.stage-btn {
    background: hsl(222 44% 12%);
    border: 1px solid hsl(222 33% 20%);
    border-radius: 0.6rem;
    padding: 0.5rem 0.95rem;
    font-size: 0.85rem;
    color: hsl(210 40% 94%);
    cursor: pointer;
}

.stage-btn:hover:not(:disabled) {
    border-color: hsl(217 91% 60% / 0.6);
}

.stage-btn:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}

.stage-btn--primary {
    background: hsl(217 91% 60%);
    border-color: hsl(217 91% 60%);
    color: white;
    font-weight: 700;
}

.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.18s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
