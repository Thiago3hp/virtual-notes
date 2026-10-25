export type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

// Formato devolvido por ChamadoResource::collection($paginator).
export type Paginated<T> = {
    data: T[];
    meta: PaginationMeta;
};
