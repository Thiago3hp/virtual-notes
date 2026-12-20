export type PreviaComunicado = {
    destinatarios: number;
    invalidos: number;
    optout: number;
    intervalo_segundos: number;
    duracao_minutos: number;
};

export type ComunicadoHistorico = {
    id: number;
    tipo: 'envio' | 'teste';
    mensagem: string;
    resumo: string;
    autor: string | null;
    criado_em: string | null;
    status: 'enviando' | 'concluido' | 'cancelado';
    status_rotulo: string;
    total: number;
    enviados: number;
    falhas: number;
    pendentes: number;
    cancelados: number;
    percentual: number;
    pode_cancelar: boolean;
};
