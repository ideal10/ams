export interface AbstractPaginator<T> {
    data: Array<T>;
    path: string;
    per_page: number;
    next_page_url: string | null;
    prev_page_url: string | null;
}

export interface LengthAwarePaginator<T> extends AbstractPaginator<T> {
    total: number;
    current_page: number;
    last_page: number;
    first_page_url: string;
    last_page_url: string;
    from: number | null;
    to: number | null;
    links: {
        url: string | null;
        label: string;
        active: boolean;
    }[];
}

export interface CursorPaginator<T> extends AbstractPaginator<T> {
    next_cursor: any;
    prev_cursor: any;
}
