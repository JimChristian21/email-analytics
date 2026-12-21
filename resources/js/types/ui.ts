export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type SortDirection = 'asc' | 'desc';

/** A table's sort as the server applied it; sort is null for the default order. */
export type SortState = {
    sort: string | null;
    direction: SortDirection | null;
};
