<script setup lang="ts">
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import ProblemasFrequentesChart from '@/components/ProblemasFrequentesChart.vue';
import type { BreadcrumbItem, ProblemaFrequente } from '@/types';

const props = defineProps<{
    problemas: ProblemaFrequente[];
    totalChamados: number;
    distintos: number;
    filtros: { dias: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Problemas frequentes', href: '/problemas-frequentes' },
];

const periodos = [
    { valor: 0, label: 'Todo o histórico' },
    { valor: 30, label: 'Últimos 30 dias' },
    { valor: 90, label: 'Últimos 90 dias' },
    { valor: 365, label: 'Último ano' },
];

const carregando = ref(false);

function mudarPeriodo(dias: number) {
    router.get(
        '/problemas-frequentes',
        { dias: dias || undefined },
        {
            preserveScroll: true,
            replace: true,
            onStart: () => (carregando.value = true),
            onFinish: () => (carregando.value = false),
        },
    );
}
</script>

<template>
    <Head title="Problemas frequentes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="pfp-wrap">
            <div class="pfp-header">
                <div>
                    <h1 class="pfp-title">Problemas frequentes</h1>
                    <p class="pfp-subtitle">
                        Os 10 problemas que mais aparecem nos chamados · {{ props.totalChamados }}
                        {{ props.totalChamados === 1 ? 'chamado analisado' : 'chamados analisados' }} ·
                        {{ props.distintos }} {{ props.distintos === 1 ? 'tipo de problema' : 'tipos de problema' }}
                    </p>
                </div>

                <div class="pfp-periods" role="group" aria-label="Período">
                    <button
                        v-for="periodo in periodos"
                        :key="periodo.valor"
                        type="button"
                        class="pfp-period"
                        :class="{ 'pfp-period--active': props.filtros.dias === periodo.valor }"
                        :disabled="carregando"
                        @click="mudarPeriodo(periodo.valor)"
                    >
                        {{ periodo.label }}
                    </button>
                </div>
            </div>

            <div class="pfp-card" :class="{ 'is-loading': carregando }">
                <ProblemasFrequentesChart
                    v-if="props.problemas.length"
                    :key="props.filtros.dias"
                    :problemas="props.problemas"
                    :dias="props.filtros.dias"
                />
                <p v-else class="pfp-empty">Nenhum chamado registrado nesse período.</p>

                <p v-if="props.problemas.length" class="pfp-hint">
                    Problemas iguais são somados mesmo com diferença de maiúsculas ou espaços. Clique em uma linha
                    para ver os números dos chamados relacionados.
                </p>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.pfp-wrap {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1rem;
}

.pfp-header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
}

.pfp-title {
    font-size: 1.35rem;
    font-weight: 700;
    color: hsl(210 40% 96%);
}

.pfp-subtitle {
    font-size: 0.8rem;
    color: hsl(215 20% 55%);
    margin-top: 0.15rem;
}

.pfp-periods {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.pfp-period {
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 16%);
    color: hsl(210 40% 90%);
    border-radius: 0.55rem;
    padding: 0.4rem 0.8rem;
    font-size: 0.78rem;
    cursor: pointer;
}

.pfp-period:hover:not(:disabled) {
    border-color: hsl(217 91% 60% / 0.6);
}

.pfp-period--active {
    background: hsl(217 91% 60%);
    border-color: hsl(217 91% 60%);
    color: white;
    font-weight: 600;
}

.pfp-card {
    background: hsl(222 50% 6%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.9rem;
    padding: 1.25rem;
}

.pfp-card.is-loading {
    opacity: 0.6;
    transition: opacity 0.15s ease;
}

.pfp-empty {
    text-align: center;
    padding: 2.5rem 1rem;
    color: hsl(215 16% 47%);
    font-size: 0.85rem;
}

.pfp-hint {
    margin-top: 1rem;
    font-size: 0.72rem;
    color: hsl(215 20% 55%);
}
</style>
