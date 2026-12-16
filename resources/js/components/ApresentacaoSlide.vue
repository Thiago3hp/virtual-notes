<script setup lang="ts">
import type { Slide } from '@/types';

const props = defineProps<{
    slide: Slide;
}>();
</script>

<template>
    <section class="sl" :class="`sl--${props.slide.tipo}`">
        <!-- CAPA -->
        <template v-if="props.slide.tipo === 'capa'">
            <p class="sl-kicker">Virtual Notes</p>
            <h1 class="sl-title">{{ props.slide.titulo }}</h1>
            <p class="sl-lead">
                {{ props.slide.periodo }}<template v-if="props.slide.filtro_status"> · {{ props.slide.filtro_status }}</template>
            </p>

            <ul class="sl-stats">
                <li class="sl-stat">
                    <span class="sl-stat-value">{{ props.slide.total }}</span>
                    <span class="sl-stat-label">Chamados</span>
                </li>
                <li class="sl-stat sl-stat--aberto">
                    <span class="sl-stat-value">{{ props.slide.por_status.aberto }}</span>
                    <span class="sl-stat-label">Abertos</span>
                </li>
                <li class="sl-stat sl-stat--em_andamento">
                    <span class="sl-stat-value">{{ props.slide.por_status.em_andamento }}</span>
                    <span class="sl-stat-label">Em andamento</span>
                </li>
                <li class="sl-stat sl-stat--fechado">
                    <span class="sl-stat-value">{{ props.slide.por_status.fechado }}</span>
                    <span class="sl-stat-label">Concluídos</span>
                </li>
            </ul>
        </template>

        <!-- SUMÁRIO DOS LOCAIS -->
        <template v-else-if="props.slide.tipo === 'sumario'">
            <p class="sl-kicker">Roteiro</p>
            <h2 class="sl-heading">
                Locais<span v-if="props.slide.paginas > 1" class="sl-page"> ({{ props.slide.pagina }}/{{ props.slide.paginas }})</span>
            </h2>
            <ol class="sl-list">
                <li v-for="item in props.slide.itens" :key="item.local" class="sl-list-item">
                    <span class="sl-list-name">{{ item.local }}</span>
                    <span class="sl-list-total">{{ item.total }} {{ item.total === 1 ? 'chamado' : 'chamados' }}</span>
                </li>
            </ol>
        </template>

        <!-- UM LOCAL -->
        <template v-else-if="props.slide.tipo === 'local'">
            <p class="sl-kicker">Local</p>
            <h2 class="sl-heading">
                {{ props.slide.local }}
                <span class="sl-page">
                    · {{ props.slide.total_local }} {{ props.slide.total_local === 1 ? 'chamado' : 'chamados' }}
                    <template v-if="props.slide.paginas > 1"> ({{ props.slide.pagina }}/{{ props.slide.paginas }})</template>
                </span>
            </h2>

            <div class="sl-table-wrap">
                <table class="sl-table">
                    <thead>
                        <tr>
                            <th class="c-num">Nº</th>
                            <th>Problema</th>
                            <th>Palavras-chave</th>
                            <th>Técnico</th>
                            <th>Sala</th>
                            <th class="c-status">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="linha in props.slide.linhas" :key="linha.numero">
                            <td class="c-num">{{ linha.numero }}</td>
                            <td class="c-problema">{{ linha.problema }}</td>
                            <td>
                                <ul v-if="linha.palavras.length" class="sl-chips">
                                    <li v-for="palavra in linha.palavras" :key="palavra" class="sl-chip">{{ palavra }}</li>
                                </ul>
                                <span v-else class="sl-empty">—</span>
                            </td>
                            <td>{{ linha.tecnico ?? '—' }}</td>
                            <td>{{ linha.sala ?? '—' }}</td>
                            <td class="c-status">
                                <span class="sl-badge" :class="`sl-badge--${linha.status}`">{{ linha.status_rotulo }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- POR TÉCNICO -->
        <template v-else-if="props.slide.tipo === 'tecnicos'">
            <p class="sl-kicker">Equipe</p>
            <h2 class="sl-heading">
                Chamados por técnico<span v-if="props.slide.paginas > 1" class="sl-page"> ({{ props.slide.pagina }}/{{ props.slide.paginas }})</span>
            </h2>
            <ol class="sl-list">
                <li v-for="item in props.slide.itens" :key="item.tecnico" class="sl-list-item">
                    <span class="sl-list-name">{{ item.tecnico }}</span>
                    <span class="sl-list-total">{{ item.total }} {{ item.total === 1 ? 'chamado' : 'chamados' }}</span>
                </li>
            </ol>
        </template>

        <!-- ENCERRAMENTO -->
        <template v-else-if="props.slide.tipo === 'encerramento'">
            <p class="sl-kicker">Resumo final</p>
            <h2 class="sl-title">Fim da apresentação</h2>
            <ul class="sl-stats">
                <li class="sl-stat">
                    <span class="sl-stat-value">{{ props.slide.total }}</span>
                    <span class="sl-stat-label">Chamados</span>
                </li>
                <li class="sl-stat">
                    <span class="sl-stat-value">{{ props.slide.locais }}</span>
                    <span class="sl-stat-label">Locais</span>
                </li>
                <li class="sl-stat">
                    <span class="sl-stat-value">{{ props.slide.tecnicos }}</span>
                    <span class="sl-stat-label">Técnicos</span>
                </li>
            </ul>
        </template>
    </section>
</template>

<style scoped>
.sl {
    width: 100%;
    max-width: 78rem;
    margin: 0 auto;
    padding: clamp(1rem, 3vw, 3rem);
    display: flex;
    flex-direction: column;
    gap: clamp(0.75rem, 2vh, 1.5rem);
    color: hsl(210 40% 96%);
}

.sl--capa,
.sl--encerramento {
    align-items: center;
    text-align: center;
}

.sl-kicker {
    font-size: clamp(0.8rem, 1.4vw, 1.1rem);
    font-weight: 700;
    letter-spacing: 0.18em;
    text-transform: uppercase;
    color: hsl(217 91% 65%);
}

.sl-title {
    font-size: clamp(2rem, 5vw, 4.25rem);
    font-weight: 800;
    line-height: 1.1;
}

.sl-heading {
    font-size: clamp(1.6rem, 3.6vw, 3rem);
    font-weight: 800;
    line-height: 1.15;
}

.sl-page {
    font-size: 0.55em;
    font-weight: 600;
    color: hsl(215 20% 62%);
}

.sl-lead {
    font-size: clamp(1rem, 2vw, 1.6rem);
    color: hsl(215 20% 70%);
    text-transform: capitalize;
}

.sl-stats {
    list-style: none;
    margin: clamp(0.5rem, 2vh, 1.5rem) 0 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: clamp(0.75rem, 2vw, 1.5rem);
}

.sl-stat {
    min-width: clamp(8rem, 16vw, 12rem);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.25rem;
    padding: clamp(0.8rem, 2vh, 1.4rem) 1.25rem;
    background: hsl(222 46% 9%);
    border: 1px solid hsl(222 33% 16%);
    border-radius: 1rem;
}

.sl-stat-value {
    font-size: clamp(2rem, 5vw, 3.75rem);
    font-weight: 800;
    line-height: 1;
}

.sl-stat-label {
    font-size: clamp(0.75rem, 1.3vw, 1.05rem);
    color: hsl(215 20% 65%);
}

.sl-stat--aberto .sl-stat-value {
    color: hsl(213 94% 68%);
}

.sl-stat--em_andamento .sl-stat-value {
    color: hsl(38 92% 60%);
}

.sl-stat--fechado .sl-stat-value {
    color: hsl(142 71% 55%);
}

.sl-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: clamp(0.4rem, 1vh, 0.75rem);
    counter-reset: item;
}

.sl-list-item {
    counter-increment: item;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: clamp(0.6rem, 1.6vh, 1rem) 1.25rem;
    background: hsl(222 46% 9%);
    border: 1px solid hsl(222 33% 16%);
    border-radius: 0.8rem;
    font-size: clamp(1rem, 2vw, 1.6rem);
}

.sl-list-name::before {
    content: counter(item) '. ';
    color: hsl(215 20% 55%);
    font-weight: 600;
}

.sl-list-name {
    font-weight: 700;
}

.sl-list-total {
    color: hsl(215 20% 70%);
    white-space: nowrap;
}

.sl-table-wrap {
    overflow-x: auto;
}

.sl-table {
    width: 100%;
    border-collapse: collapse;
    font-size: clamp(0.8rem, 1.45vw, 1.2rem);
}

.sl-table th {
    text-align: left;
    padding: 0.6rem 0.8rem;
    font-size: 0.72em;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: hsl(215 20% 62%);
    border-bottom: 2px solid hsl(222 33% 20%);
    white-space: nowrap;
}

.sl-table td {
    padding: clamp(0.5rem, 1.4vh, 0.9rem) 0.8rem;
    border-bottom: 1px solid hsl(222 33% 14%);
    vertical-align: top;
}

.c-num {
    width: 3.5rem;
    color: hsl(215 20% 62%);
    font-weight: 700;
}

.c-problema {
    font-weight: 700;
}

.c-status {
    white-space: nowrap;
}

.sl-chips {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.sl-chip {
    padding: 0.15em 0.65em;
    border-radius: 999px;
    background: hsl(217 91% 60% / 0.16);
    color: hsl(213 94% 76%);
    font-size: 0.88em;
    font-weight: 600;
}

.sl-empty {
    color: hsl(215 16% 47%);
}

.sl-badge {
    display: inline-block;
    padding: 0.15em 0.7em;
    border-radius: 999px;
    font-size: 0.88em;
    font-weight: 700;
}

.sl-badge--aberto {
    background: hsl(217 91% 60% / 0.16);
    color: hsl(213 94% 70%);
}

.sl-badge--em_andamento {
    background: hsl(38 92% 50% / 0.18);
    color: hsl(38 92% 62%);
}

.sl-badge--fechado {
    background: hsl(142 71% 45% / 0.18);
    color: hsl(142 71% 58%);
}
</style>
