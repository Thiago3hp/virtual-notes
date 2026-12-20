<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, ComunicadoHistorico, PreviaComunicado } from '@/types';

const props = defineProps<{
    previa: PreviaComunicado;
    historico: ComunicadoHistorico[];
    em_envio: boolean;
    limites: { minimo: number; maximo: number };
    rodape: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Comunicados', href: '/comunicados' }];

const form = useForm({ mensagem: '', personalizar: false });
const confirmando = ref(false);

const tamanho = computed(() => form.mensagem.trim().length);
const curta = computed(() => tamanho.value < props.limites.minimo);
const estourou = computed(() => form.mensagem.length > props.limites.maximo);
const semDestinatarios = computed(() => props.previa.destinatarios === 0);
const podeEnviar = computed(() => !curta.value && !estourou.value && !semDestinatarios.value && !props.em_envio && !form.processing);
const podeTestar = computed(() => !curta.value && !estourou.value && !form.processing);

// Mesma regra do servidor (saudação opcional + mensagem + rodapé fixo), só para mostrar como fica.
const textoPrevia = computed(() => {
    const abertura = form.personalizar ? 'Olá, Maria!\n\n' : '';
    const corpo = form.mensagem.trim() || 'Sua mensagem aparece aqui…';
    return { abertura, corpo, rodape: props.rodape.replace(/[_*]/g, '') };
});

function enviar() {
    form.post('/comunicados', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('mensagem');
            confirmando.value = false;
        },
        onError: () => {
            confirmando.value = false;
        },
    });
}

function testar() {
    form.post('/comunicados/teste', { preserveScroll: true });
}

function cancelar(item: ComunicadoHistorico) {
    if (!confirm(`Cancelar o envio? As ${item.pendentes} mensagens que ainda não saíram não serão enviadas.`)) return;
    router.post(`/comunicados/${item.id}/cancelar`, {}, { preserveScroll: true });
}

function reutilizar(item: ComunicadoHistorico) {
    form.mensagem = item.mensagem;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Enquanto há envio em andamento, atualiza o andamento sozinho.
let timer: ReturnType<typeof setInterval> | undefined;
watch(
    () => props.em_envio || props.historico.some((h) => h.status === 'enviando'),
    (ativo) => {
        clearInterval(timer);
        if (ativo) {
            timer = setInterval(
                () => router.reload({ only: ['historico', 'em_envio', 'previa'] }),
                8000,
            );
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Comunicados" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="cm-wrap">
            <div>
                <h1 class="cm-title">Comunicados</h1>
                <p class="cm-subtitle">
                    Envie um aviso por WhatsApp para todos que já abriram um chamado. O envio é feito pelo bot, um por vez, em
                    ritmo lento, para proteger o número.
                </p>
            </div>

            <div class="cm-grid">
                <!-- Editor -->
                <section class="cm-card">
                    <label class="cm-label" for="mensagem">Mensagem</label>
                    <textarea
                        id="mensagem"
                        v-model="form.mensagem"
                        class="cm-textarea"
                        rows="9"
                        placeholder="Ex.: Informamos que o sistema ficará fora do ar amanhã, das 8h às 10h, para manutenção."
                    />
                    <div class="cm-row">
                        <p v-if="form.errors.mensagem" class="cm-error">{{ form.errors.mensagem }}</p>
                        <p v-else-if="curta && form.mensagem.length" class="cm-note">Mínimo de {{ props.limites.minimo }} caracteres.</p>
                        <span class="cm-counter" :class="{ 'cm-counter--bad': estourou }">{{ form.mensagem.length }} / {{ props.limites.maximo }}</span>
                    </div>

                    <label class="cm-check">
                        <input v-model="form.personalizar" type="checkbox" />
                        <span>Começar com o nome da pessoa (“Olá, Maria!”)</span>
                    </label>

                    <div v-if="!confirmando" class="cm-actions">
                        <button type="button" class="cm-btn" :disabled="!podeTestar" @click="testar">Enviar teste para mim</button>
                        <button type="button" class="cm-btn cm-btn--primary" :disabled="!podeEnviar" @click="confirmando = true">
                            Enviar comunicado…
                        </button>
                    </div>

                    <div v-else class="cm-confirm" role="alertdialog" aria-label="Confirmar envio">
                        <p class="cm-confirm-title">
                            Enviar para {{ props.previa.destinatarios }} {{ props.previa.destinatarios === 1 ? 'pessoa' : 'pessoas' }}?
                        </p>
                        <p class="cm-note">
                            Leva cerca de {{ props.previa.duracao_minutos }} min. O que já foi enviado não dá para desfazer; o que
                            ainda não saiu pode ser cancelado.
                        </p>
                        <div class="cm-actions">
                            <button type="button" class="cm-btn" :disabled="form.processing" @click="confirmando = false">Voltar</button>
                            <button type="button" class="cm-btn cm-btn--primary" :disabled="form.processing" @click="enviar">
                                {{ form.processing ? 'Enviando…' : 'Sim, enviar agora' }}
                            </button>
                        </div>
                    </div>

                    <p v-if="props.em_envio" class="cm-notice">
                        Já existe um comunicado em envio. Aguarde terminar ou cancele-o para enviar outro.
                    </p>
                </section>

                <!-- Prévia e público -->
                <aside class="cm-side">
                    <div class="cm-card">
                        <h2 class="cm-label">Como chega no WhatsApp</h2>
                        <div class="cm-bubble">
                            <p class="cm-bubble-text">
                                <template v-if="textoPrevia.abertura">{{ textoPrevia.abertura }}</template>{{ textoPrevia.corpo }}
                            </p>
                            <p class="cm-bubble-foot">{{ textoPrevia.rodape }}</p>
                        </div>
                        <p class="cm-note">O rodapé é automático: é o que permite à pessoa pedir para não receber mais.</p>
                    </div>

                    <div class="cm-card">
                        <h2 class="cm-label">Quem vai receber</h2>
                        <p class="cm-big">{{ props.previa.destinatarios }}</p>
                        <p class="cm-note">pessoas que já abriram chamado (números distintos, com WhatsApp válido).</p>
                        <ul class="cm-facts">
                            <li v-if="props.previa.optout">{{ props.previa.optout }} pediram para não receber (PARAR) e ficam de fora</li>
                            <li v-if="props.previa.invalidos">{{ props.previa.invalidos }} números inválidos ignorados</li>
                            <li>Intervalo de cerca de {{ props.previa.intervalo_segundos }} s entre mensagens, com pausas a cada lote</li>
                        </ul>
                    </div>
                </aside>
            </div>

            <!-- Histórico -->
            <section class="cm-card">
                <h2 class="cm-label">Histórico</h2>
                <p v-if="!props.historico.length" class="cm-note">Nenhum comunicado enviado ainda.</p>

                <ul v-else class="cm-history">
                    <li v-for="item in props.historico" :key="item.id" class="cm-item">
                        <div class="cm-item-head">
                            <span class="cm-badge" :class="`cm-badge--${item.status}`">{{ item.status_rotulo }}</span>
                            <span v-if="item.tipo === 'teste'" class="cm-tag">Teste</span>
                            <span class="cm-item-meta">{{ item.criado_em }}<template v-if="item.autor"> · {{ item.autor }}</template></span>
                        </div>

                        <p class="cm-item-text" :title="item.mensagem">{{ item.resumo }}</p>

                        <div class="cm-progress" role="progressbar" :aria-valuenow="item.percentual" aria-valuemin="0" aria-valuemax="100">
                            <div class="cm-progress-fill" :style="{ width: `${item.percentual}%` }" />
                        </div>

                        <div class="cm-item-foot">
                            <span>{{ item.enviados }} enviados</span>
                            <span v-if="item.pendentes">{{ item.pendentes }} pendentes</span>
                            <span v-if="item.falhas" class="cm-warn">{{ item.falhas }} falhas</span>
                            <span v-if="item.cancelados">{{ item.cancelados }} cancelados</span>
                            <span class="cm-spacer" />
                            <button type="button" class="cm-link" @click="reutilizar(item)">Usar este texto</button>
                            <button v-if="item.pode_cancelar" type="button" class="cm-link cm-link--danger" @click="cancelar(item)">
                                Cancelar envio
                            </button>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.cm-wrap {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    padding: 1rem;
    color: hsl(210 40% 92%);
}

.cm-title {
    font-size: 1.35rem;
    font-weight: 700;
    color: hsl(210 40% 96%);
}

.cm-subtitle {
    margin-top: 0.15rem;
    max-width: 48rem;
    font-size: 0.8rem;
    color: hsl(215 20% 55%);
}

.cm-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr);
    gap: 1rem;
}

@media (max-width: 900px) {
    .cm-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

.cm-side {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.cm-card {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    background: hsl(222 50% 6%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.9rem;
    padding: 1.25rem;
}

.cm-label {
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: hsl(215 20% 55%);
}

.cm-textarea {
    width: 100%;
    resize: vertical;
    min-height: 9rem;
    background: hsl(222 44% 9%);
    border: 1px solid hsl(222 33% 16%);
    border-radius: 0.7rem;
    padding: 0.8rem 0.9rem;
    font-size: 0.9rem;
    line-height: 1.5;
    color: hsl(210 40% 94%);
    font-family: inherit;
}

.cm-textarea:focus {
    outline: none;
    border-color: hsl(217 91% 60%);
}

.cm-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.cm-counter {
    margin-left: auto;
    font-size: 0.72rem;
    color: hsl(215 20% 55%);
}

.cm-counter--bad {
    color: hsl(0 84% 68%);
    font-weight: 700;
}

.cm-error {
    font-size: 0.78rem;
    color: hsl(0 84% 68%);
}

.cm-note {
    font-size: 0.74rem;
    color: hsl(215 20% 55%);
}

.cm-check {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.82rem;
    cursor: pointer;
}

.cm-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
}

.cm-btn {
    background: hsl(222 44% 12%);
    border: 1px solid hsl(222 33% 20%);
    border-radius: 0.6rem;
    padding: 0.55rem 1rem;
    font-size: 0.85rem;
    color: hsl(210 40% 94%);
    cursor: pointer;
}

.cm-btn:hover:not(:disabled) {
    border-color: hsl(217 91% 60% / 0.6);
}

.cm-btn:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.cm-btn--primary {
    margin-left: auto;
    background: hsl(217 91% 60%);
    border-color: hsl(217 91% 60%);
    color: white;
    font-weight: 700;
}

.cm-confirm {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    background: hsl(38 92% 50% / 0.1);
    border: 1px solid hsl(38 92% 50% / 0.35);
    border-radius: 0.7rem;
    padding: 0.9rem;
}

.cm-confirm-title {
    font-weight: 700;
}

.cm-notice {
    font-size: 0.78rem;
    color: hsl(38 92% 70%);
}

.cm-bubble {
    background: hsl(150 30% 16%);
    border-radius: 0.8rem 0.8rem 0.8rem 0.2rem;
    padding: 0.8rem 0.9rem;
    max-width: 100%;
}

.cm-bubble-text {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-size: 0.85rem;
    line-height: 1.45;
}

.cm-bubble-foot {
    margin-top: 0.6rem;
    font-size: 0.72rem;
    font-style: italic;
    color: hsl(150 15% 65%);
}

.cm-big {
    font-size: 2.2rem;
    font-weight: 800;
    line-height: 1;
}

.cm-facts {
    margin: 0;
    padding-left: 1.1rem;
    font-size: 0.76rem;
    color: hsl(215 20% 62%);
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.cm-history {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
}

.cm-item {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    background: hsl(222 44% 8%);
    border: 1px solid hsl(222 33% 14%);
    border-radius: 0.7rem;
    padding: 0.8rem 0.95rem;
}

.cm-item-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.cm-item-meta {
    margin-left: auto;
    font-size: 0.72rem;
    color: hsl(215 20% 55%);
}

.cm-item-text {
    font-size: 0.85rem;
    color: hsl(210 40% 90%);
}

.cm-badge,
.cm-tag {
    padding: 0.12em 0.65em;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
}

.cm-tag {
    background: hsl(215 20% 40% / 0.3);
    color: hsl(215 20% 75%);
}

.cm-badge--enviando {
    background: hsl(38 92% 50% / 0.18);
    color: hsl(38 92% 62%);
}

.cm-badge--concluido {
    background: hsl(142 71% 45% / 0.18);
    color: hsl(142 71% 58%);
}

.cm-badge--cancelado {
    background: hsl(0 84% 60% / 0.16);
    color: hsl(0 84% 70%);
}

.cm-progress {
    height: 0.4rem;
    background: hsl(222 40% 14%);
    border-radius: 999px;
    overflow: hidden;
}

.cm-progress-fill {
    height: 100%;
    background: hsl(217 91% 60%);
    transition: width 0.3s ease;
}

.cm-item-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.9rem;
    font-size: 0.74rem;
    color: hsl(215 20% 62%);
}

.cm-warn {
    color: hsl(0 84% 70%);
    font-weight: 700;
}

.cm-spacer {
    flex: 1;
}

.cm-link {
    background: none;
    border: none;
    padding: 0;
    font-size: 0.74rem;
    color: hsl(217 91% 68%);
    cursor: pointer;
}

.cm-link:hover {
    text-decoration: underline;
}

.cm-link--danger {
    color: hsl(0 84% 70%);
}
</style>
