export type MonthlyCount = {
    month: string;
    label: string;
    total: number;
};

export type SemanaResumo = {
    numero: number;
    inicio: string;
    fim: string;
    total: number;
};

export type ProblemaFrequente = {
    posicao: number;
    chave: string;
    titulo: string;
    total: number;
    percentual: number;
};
