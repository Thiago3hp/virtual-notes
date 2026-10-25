<script setup lang="ts">
import { computed } from 'vue';
import type { PaginationMeta } from '@/types';

const props = defineProps<{
    meta: PaginationMeta;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    change: [page: number];
}>();

// Janela de páginas: 1 … atual-1, atual, atual+1 … última
const paginas = computed<(number | '…')[]>(() => {
    const { current_page: atual, last_page: ultima } = props.meta;
    const itens = new Set<number>([1, ultima, atual - 1, atual, atual + 1]);
    const ordenados = [...itens].filter((n) => n >= 1 && n <= ultima).sort((a, b) => a - b);

    const resultado: (number | '…')[] = [];
    ordenados.forEach((n, i) => {
        if (i > 0 && n - ordenados[i - 1] > 1) resultado.push('…');
        resultado.push(n);
    });
    return resultado;
});

function ir(page: number) {
    if (props.disabled || page === props.meta.current_page || page < 1 || page > props.meta.last_page) return;
    emit('change', page);
}
</script>

<template>
    <nav v-if="props.meta.total > 0" class="pg" aria-label="Paginação">
        <span class="pg-info">
            Mostrando {{ props.meta.from }}–{{ props.meta.to }} de {{ props.meta.total }}
        </span>

        <div v-if="props.meta.last_page > 1" class="pg-controls">
            <button
                type="button"
                class="pg-btn"
                :disabled="props.disabled || props.meta.current_page === 1"
                @click="ir(props.meta.current_page - 1)"
            >
                ‹ Anterior
            </button>

            <template v-for="(item, i) in paginas" :key="`${item}-${i}`">
                <span v-if="item === '…'" class="pg-gap">…</span>
                <button
                    v-else
                    type="button"
                    class="pg-btn pg-num"
                    :class="{ 'pg-btn--active': item === props.meta.current_page }"
                    :aria-current="item === props.meta.current_page ? 'page' : undefined"
                    :disabled="props.disabled"
                    @click="ir(item)"
                >
                    {{ item }}
                </button>
            </template>

            <button
                type="button"
                class="pg-btn"
                :disabled="props.disabled || props.meta.current_page === props.meta.last_page"
                @click="ir(props.meta.current_page + 1)"
            >
                Próxima ›
            </button>
        </div>
    </nav>
</template>

<style scoped>
.pg {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1.25rem;
    border-top: 1px solid hsl(222 33% 13%);
}

.pg-info {
    font-size: 0.75rem;
    color: hsl(215 16% 47%);
}

.pg-controls {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
}

.pg-btn {
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 16%);
    color: hsl(210 40% 90%);
    border-radius: 0.5rem;
    padding: 0.35rem 0.7rem;
    font-size: 0.78rem;
    cursor: pointer;
    transition: border-color 0.15s ease, background 0.15s ease;
}

.pg-num {
    min-width: 2rem;
    padding-inline: 0.5rem;
}

.pg-btn:hover:not(:disabled) {
    border-color: hsl(217 91% 60% / 0.6);
}

.pg-btn:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.pg-btn--active {
    background: hsl(217 91% 60%);
    border-color: hsl(217 91% 60%);
    color: white;
    font-weight: 600;
}

.pg-gap {
    color: hsl(215 16% 47%);
    padding: 0 0.15rem;
}
</style>
