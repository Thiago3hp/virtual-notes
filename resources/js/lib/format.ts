// "2026-10-25 14:30:00" -> "25/10/2026 às 14:30"
export function formatDateTime(value: string | null): string | null {
    if (!value) return null;
    const [datePart, timePart] = value.split(' ');
    const [year, month, day] = datePart.split('-');
    const hora = timePart ? timePart.slice(0, 5) : '';
    return `${day}/${month}/${year}${hora ? ` às ${hora}` : ''}`;
}

// "2026-10-25" -> "25/10/2026"
export function formatDate(value: string | null): string {
    if (!value) return '—';
    const [year, month, day] = value.split('-');
    return `${day}/${month}/${year}`;
}

export const statusLabel = {
    aberto: 'Aberta',
    em_andamento: 'Em Andamento',
    fechado: 'Concluída',
} as const;
