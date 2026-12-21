import type { SortDirection, SortState } from '@/types';

/**
 * The sort after clicking a column header: first direction, then the
 * other one, then back to the table's default order.
 */
export function nextSort(
    current: SortState,
    column: string,
    descFirst = false,
): SortState {
    const first: SortDirection = descFirst ? 'desc' : 'asc';

    if (current.sort !== column || current.direction === null) {
        return { sort: column, direction: first };
    }

    if (current.direction === first) {
        return { sort: column, direction: first === 'asc' ? 'desc' : 'asc' };
    }

    return { sort: null, direction: null };
}

/** The sort in the current URL, to keep it when other filters change. */
export function sortFromUrl(): Record<string, string> {
    const params = new URLSearchParams(window.location.search);
    const query: Record<string, string> = {};

    for (const key of ['sort', 'direction']) {
        const value = params.get(key);

        if (value) {
            query[key] = value;
        }
    }

    return query;
}
