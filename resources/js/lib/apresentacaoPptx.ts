// Gera um arquivo .pptx (PowerPoint) com os MESMOS slides da apresentação,
// no navegador, a partir dos dados que a página já carregou.
//
// Layout 16:9 (13,33" x 7,5"), tema escuro igual ao do painel. Roteiro:
// capa, sumário, um bloco por local (tabela), chamados por técnico e
// encerramento. Funciona também no Google Slides e no Keynote.
import type PptxGenJS from 'pptxgenjs';
import type { Slide, SlideLocal } from '@/types';

export type MetaPptx = {
    periodo: string;
    filtro_status: string | null;
    geradoEm?: Date;
};

type Construtor = new () => PptxGenJS;

const COR = {
    fundo: '0B1020',
    cartao: '121A2E',
    cabecalho: '1B2740',
    borda: '24324F',
    texto: 'F1F5F9',
    mudo: '94A3B8',
    azul: '3B82F6',
    azulClaro: '93C5FD',
    ambar: 'FBBF24',
    verde: '4ADE80',
} as const;

const FONTE = 'Calibri';
const LARGURA = 13.333;
const MARGEM = 0.6;
const LARGURA_UTIL = LARGURA - MARGEM * 2;
const MESTRE = 'VN_MESTRE';

const COR_STATUS: Record<string, string> = {
    aberto: COR.azulClaro,
    em_andamento: COR.ambar,
    fechado: COR.verde,
};

export function nomeDoArquivo(meta: MetaPptx): string {
    const slug = (texto: string) =>
        texto
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');

    const data = (meta.geradoEm ?? new Date()).toISOString().slice(0, 10);
    const partes = ['apresentacao-chamados', slug(meta.periodo)];
    if (meta.filtro_status) partes.push(slug(meta.filtro_status));
    partes.push(data);

    return `${partes.filter(Boolean).join('-')}.pptx`;
}

function paginacao(pagina: number, paginas: number): string {
    return paginas > 1 ? ` (${pagina}/${paginas})` : '';
}

function plural(n: number, singular: string, pluralTexto: string): string {
    return `${n} ${n === 1 ? singular : pluralTexto}`;
}

export function construirPptx(Pptx: Construtor, slides: Slide[], meta: MetaPptx): PptxGenJS {
    const pptx = new Pptx();
    pptx.layout = 'LAYOUT_WIDE';
    pptx.title = 'Apresentação dos chamados';
    pptx.subject = meta.periodo;
    pptx.author = 'Virtual Notes';
    pptx.company = 'Virtual Notes';

    const rodape = `Virtual Notes · Apresentação dos chamados · ${meta.periodo}${meta.filtro_status ? ` · ${meta.filtro_status}` : ''}`;

    pptx.defineSlideMaster({
        title: MESTRE,
        background: { color: COR.fundo },
        objects: [
            { rect: { x: 0, y: 0, w: LARGURA, h: 0.08, fill: { color: COR.azul } } },
            { text: { text: rodape, options: { x: MARGEM, y: 7.05, w: 10.5, h: 0.3, fontFace: FONTE, fontSize: 10, color: COR.mudo } } },
        ],
        slideNumber: { x: LARGURA - MARGEM - 1, y: 7.05, w: 1, h: 0.3, fontFace: FONTE, fontSize: 10, color: COR.mudo, align: 'right' },
    });

    const novoSlide = () => pptx.addSlide({ masterName: MESTRE });

    for (const slide of slides) {
        switch (slide.tipo) {
            case 'capa': {
                const s = novoSlide();
                s.addText('VIRTUAL NOTES', { x: MARGEM, y: 1.1, w: LARGURA_UTIL, h: 0.4, align: 'center', fontFace: FONTE, fontSize: 14, bold: true, color: COR.azul, charSpacing: 6 });
                s.addText(slide.titulo, { x: MARGEM, y: 1.6, w: LARGURA_UTIL, h: 1.1, align: 'center', fontFace: FONTE, fontSize: 44, bold: true, color: COR.texto });
                const subtitulo = slide.filtro_status ? `${slide.periodo} · ${slide.filtro_status}` : slide.periodo;
                s.addText(subtitulo, { x: MARGEM, y: 2.8, w: LARGURA_UTIL, h: 0.5, align: 'center', fontFace: FONTE, fontSize: 22, color: COR.mudo });
                cartoes(s, 4.0, [
                    { valor: slide.total, rotulo: 'Chamados', cor: COR.texto },
                    { valor: slide.por_status.aberto, rotulo: 'Abertos', cor: COR.azulClaro },
                    { valor: slide.por_status.em_andamento, rotulo: 'Em andamento', cor: COR.ambar },
                    { valor: slide.por_status.fechado, rotulo: 'Concluídos', cor: COR.verde },
                ]);
                break;
            }

            case 'sumario': {
                const s = novoSlide();
                cabecalho(s, 'ROTEIRO', `Locais${paginacao(slide.pagina, slide.paginas)}`);
                lista(s, slide.itens.map((i, n) => ({ nome: `${n + 1}. ${i.local}`, total: plural(i.total, 'chamado', 'chamados') })));
                break;
            }

            case 'local': {
                const s = novoSlide();
                cabecalho(s, 'LOCAL', `${slide.local} · ${plural(slide.total_local, 'chamado', 'chamados')}${paginacao(slide.pagina, slide.paginas)}`);
                tabelaDoLocal(s, slide);
                break;
            }

            case 'tecnicos': {
                const s = novoSlide();
                cabecalho(s, 'EQUIPE', `Chamados por técnico${paginacao(slide.pagina, slide.paginas)}`);
                lista(s, slide.itens.map((i, n) => ({ nome: `${n + 1}. ${i.tecnico}`, total: plural(i.total, 'chamado', 'chamados') })));
                break;
            }

            case 'encerramento': {
                const s = novoSlide();
                s.addText('RESUMO FINAL', { x: MARGEM, y: 1.6, w: LARGURA_UTIL, h: 0.4, align: 'center', fontFace: FONTE, fontSize: 14, bold: true, color: COR.azul, charSpacing: 6 });
                s.addText('Fim da apresentação', { x: MARGEM, y: 2.1, w: LARGURA_UTIL, h: 1.0, align: 'center', fontFace: FONTE, fontSize: 44, bold: true, color: COR.texto });
                cartoes(s, 3.7, [
                    { valor: slide.total, rotulo: 'Chamados', cor: COR.texto },
                    { valor: slide.locais, rotulo: 'Locais', cor: COR.azulClaro },
                    { valor: slide.tecnicos, rotulo: 'Técnicos', cor: COR.verde },
                ]);
                break;
            }
        }
    }

    return pptx;
}

type Pagina = ReturnType<PptxGenJS['addSlide']>;

function cabecalho(s: Pagina, kicker: string, titulo: string) {
    s.addText(kicker, { x: MARGEM, y: 0.45, w: LARGURA_UTIL, h: 0.3, fontFace: FONTE, fontSize: 12, bold: true, color: COR.azul, charSpacing: 5 });
    s.addText(titulo, { x: MARGEM, y: 0.75, w: LARGURA_UTIL, h: 0.7, fontFace: FONTE, fontSize: 30, bold: true, color: COR.texto, fit: 'shrink' });
}

function cartoes(s: Pagina, y: number, itens: { valor: number; rotulo: string; cor: string }[]) {
    const largura = 2.7;
    const espaco = 0.3;
    const total = itens.length * largura + (itens.length - 1) * espaco;
    const inicio = (LARGURA - total) / 2;

    itens.forEach((item, i) => {
        const x = inicio + i * (largura + espaco);
        s.addShape('roundRect', { x, y, w: largura, h: 1.9, fill: { color: COR.cartao }, line: { color: COR.borda, width: 1 }, rectRadius: 0.15 });
        s.addText(String(item.valor), { x, y: y + 0.2, w: largura, h: 1.0, align: 'center', fontFace: FONTE, fontSize: 48, bold: true, color: item.cor });
        s.addText(item.rotulo, { x, y: y + 1.2, w: largura, h: 0.4, align: 'center', fontFace: FONTE, fontSize: 16, color: COR.mudo });
    });
}

function lista(s: Pagina, itens: { nome: string; total: string }[]) {
    const altura = 0.52;
    const passo = 0.64;

    itens.forEach((item, i) => {
        const y = 1.65 + i * passo;
        s.addShape('roundRect', { x: MARGEM, y, w: LARGURA_UTIL, h: altura, fill: { color: COR.cartao }, line: { color: COR.borda, width: 1 }, rectRadius: 0.1 });
        s.addText(item.nome, { x: MARGEM + 0.25, y, w: 8.5, h: altura, valign: 'middle', fontFace: FONTE, fontSize: 18, bold: true, color: COR.texto, fit: 'shrink' });
        s.addText(item.total, { x: LARGURA - MARGEM - 3.25, y, w: 3, h: altura, valign: 'middle', align: 'right', fontFace: FONTE, fontSize: 16, color: COR.mudo });
    });
}

function tabelaDoLocal(s: Pagina, slide: SlideLocal) {
    const cabecalhoCelula = (texto: string): PptxGenJS.TableCell => ({
        text: texto.toUpperCase(),
        options: { bold: true, fontFace: FONTE, fontSize: 10, color: COR.mudo, fill: { color: COR.cabecalho }, valign: 'middle' },
    });

    const celula = (texto: string, extra: Partial<PptxGenJS.TableCellProps> = {}): PptxGenJS.TableCell => ({
        text: texto,
        options: { fontFace: FONTE, fontSize: 12, color: COR.texto, fill: { color: COR.cartao }, valign: 'middle', ...extra },
    });

    const linhas: PptxGenJS.TableRow[] = [
        ['Nº', 'Problema', 'Descrição', 'Técnico', 'Sala', 'Status'].map(cabecalhoCelula),
        ...slide.linhas.map((linha) => [
            celula(String(linha.numero), { bold: true, color: COR.mudo }),
            celula(linha.problema, { bold: true }),
            celula(linha.frase || '—', { color: linha.frase ? 'DCE6F2' : COR.mudo }),
            celula(linha.tecnico || '—', { color: linha.tecnico ? COR.texto : COR.mudo }),
            celula(linha.sala || '—', { color: linha.sala ? COR.texto : COR.mudo }),
            celula(linha.status_rotulo, { bold: true, color: COR_STATUS[linha.status] ?? COR.texto }),
        ]),
    ];

    s.addTable(linhas, {
        x: MARGEM,
        y: 1.65,
        w: LARGURA_UTIL,
        colW: [0.7, 2.9, 4.1, 1.9, 1.2, 1.43],
        rowH: [0.4, ...slide.linhas.map(() => 0.72)],
        margin: [0.06, 0.1, 0.06, 0.1],
        border: { type: 'solid', pt: 0.75, color: COR.borda },
    });
}

/** Gera o arquivo e dispara o download no navegador. A biblioteca só é carregada neste momento. */
export async function baixarPptx(slides: Slide[], meta: MetaPptx): Promise<string> {
    const { default: Pptx } = await import('pptxgenjs');
    const pptx = construirPptx(Pptx as unknown as Construtor, slides, meta);
    const fileName = nomeDoArquivo(meta);

    await pptx.writeFile({ fileName });

    return fileName;
}
