import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import { nextSort } from '@/lib/sort';
import type { SortDirection, SortState } from '@/types';

type SortOptions = {
    /** Columns sorted descending first (numbers and dates). */
    descFirst?: string[];
};

/**
 * Sorting of a server-paginated table. Clicking a header keeps the other
 * query parameters (filters, date range), returns to the first page and
 * lets the server sort, so the order spans every page.
 */
export function useSort(
    state: () => SortState,
    options: SortOptions & { only?: string[] } = {},
) {
    function direction(column: string): SortDirection | null {
        const current = state();

        return current.sort === column ? current.direction : null;
    }

    function toggle(column: string): void {
        const next = nextSort(
            state(),
            column,
            options.descFirst?.includes(column),
        );
        const query = Object.fromEntries(
            new URLSearchParams(window.location.search),
        );

        delete query.page;
        delete query.sort;
        delete query.direction;

        if (next.sort !== null && next.direction !== null) {
            query.sort = next.sort;
            query.direction = next.direction;
        }

        router.get(window.location.pathname, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: options.only,
        });
    }

    return { direction, toggle };
}

type SortValue = string | number | null | undefined;

/**
 * Sorting of a table whose rows are all on the page (not paginated).
 */
export function useLocalSort<T>(
    rows: () => T[],
    values: Record<string, (row: T) => SortValue>,
    options: SortOptions = {},
): {
    sorted: ComputedRef<T[]>;
    state: Ref<SortState>;
    direction: (column: string) => SortDirection | null;
    toggle: (column: string) => void;
} {
    const state = ref<SortState>({ sort: null, direction: null });

    const sorted = computed(() => {
        const { sort, direction } = state.value;
        const value = sort !== null ? values[sort] : undefined;

        if (!value || direction === null) {
            return rows();
        }

        const factor = direction === 'asc' ? 1 : -1;

        return [...rows()].sort((a, b) => {
            const left = value(a);
            const right = value(b);

            // Empty values first when ascending, like the database.
            if (left === right) return 0;
            if (left === null || left === undefined) return -factor;
            if (right === null || right === undefined) return factor;

            const order =
                typeof left === 'number' && typeof right === 'number'
                    ? left - right
                    : String(left).localeCompare(String(right));

            return order * factor;
        });
    });

    function direction(column: string): SortDirection | null {
        return state.value.sort === column ? state.value.direction : null;
    }

    function toggle(column: string): void {
        state.value = nextSort(
            state.value,
            column,
            options.descFirst?.includes(column),
        );
    }

    return { sorted, state, direction, toggle };
}
