import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { reactive, watch } from 'vue';

type FilterValue = string | number | null | undefined;

/**
 * Keeps a set of list filters in sync with the URL query string.
 * Changes trigger a debounced Inertia visit that preserves page state.
 */
export function useFilters<T extends Record<string, FilterValue>>(
    initial: T,
    options: { only?: string[]; debounce?: number } = {},
) {
    const filters = reactive({ ...initial }) as T;

    const apply = useDebounceFn(() => {
        const query: Record<string, string | number> = {};

        for (const [key, value] of Object.entries(filters)) {
            if (value !== null && value !== undefined && value !== '') {
                query[key] = value;
            }
        }

        router.get(window.location.pathname, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: options.only,
        });
    }, options.debounce ?? 300);

    watch(() => ({ ...filters }), apply, { deep: true });

    function reset(): void {
        for (const key of Object.keys(filters)) {
            (filters as Record<string, FilterValue>)[key] = null;
        }
    }

    return { filters, reset };
}
