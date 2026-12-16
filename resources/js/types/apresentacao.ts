import type { ChamadoStatus } from './chamado';

export type LinhaApresentacao = {
    numero: number;
    problema: string;
    frase: string | null;
    tecnico: string | null;
    sala: string | null;
    status: ChamadoStatus;
    status_rotulo: string;
    data: string | null;
};

export type SlideCapa = {
    tipo: 'capa';
    secao: string;
    titulo: string;
    periodo: string;
    filtro_status: string | null;
    total: number;
    por_status: Record<ChamadoStatus, number>;
};

export type SlideSumario = {
    tipo: 'sumario';
    secao: string;
    pagina: number;
    paginas: number;
    itens: { local: string; total: number }[];
};

export type SlideLocal = {
    tipo: 'local';
    secao: string;
    local: string;
    pagina: number;
    paginas: number;
    total_local: number;
    linhas: LinhaApresentacao[];
};

export type SlideTecnicos = {
    tipo: 'tecnicos';
    secao: string;
    pagina: number;
    paginas: number;
    itens: { tecnico: string; total: number }[];
};

export type SlideEncerramento = {
    tipo: 'encerramento';
    secao: string;
    total: number;
    locais: number;
    tecnicos: number;
};

export type Slide = SlideCapa | SlideSumario | SlideLocal | SlideTecnicos | SlideEncerramento;

export type ResumoApresentacao = {
    total: number;
    por_status: Record<ChamadoStatus, number>;
    periodo: string;
    filtro_status: string | null;
    excede_limite: boolean;
    limite: number;
};
