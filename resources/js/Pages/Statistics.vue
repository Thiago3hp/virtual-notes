<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { statistics } from '@/routes';
import type { BreadcrumbItem, MonthlyCount } from '@/types';
import AppLayout from '@/layouts/AppLayout.vue';
import CompletedByMonthChart from '@/components/CompletedByMonthChart.vue';

const props = defineProps<{
    concluidosPorMes: MonthlyCount[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Statistics',
        href: statistics(),
    },
];
</script>

<template>
    <Head title="Statistics" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-4 p-4">
            <CompletedByMonthChart :data="props.concluidosPorMes" />

            <Link href="/problemas-frequentes" class="stats-link">
                <span class="stats-link-title">Problemas frequentes</span>
                <span class="stats-link-text">Veja quais problemas mais aparecem nos chamados →</span>
            </Link>
        </div>
    </AppLayout>
</template>

<style scoped>
.stats-link {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
    background: hsl(222 50% 6%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.9rem;
    padding: 1rem 1.25rem;
    text-decoration: none;
    transition: border-color 0.15s ease, background 0.15s ease;
}

.stats-link:hover {
    border-color: hsl(217 91% 60% / 0.5);
    background: hsl(222 46% 8%);
}

.stats-link-title {
    font-size: 0.95rem;
    font-weight: 600;
    color: hsl(210 40% 96%);
}

.stats-link-text {
    font-size: 0.78rem;
    color: hsl(215 20% 55%);
}
</style>
