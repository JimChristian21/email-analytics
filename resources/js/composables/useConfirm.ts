import { reactive } from 'vue';

export type ConfirmOptions = {
    title: string;
    description?: string;
    confirmText?: string;
    destructive?: boolean;
};

type ConfirmState = ConfirmOptions & {
    open: boolean;
    resolve: ((confirmed: boolean) => void) | null;
};

const state = reactive<ConfirmState>({
    open: false,
    title: '',
    description: undefined,
    confirmText: undefined,
    destructive: false,
    resolve: null,
});

/**
 * Promise-based confirmation dialog. A single <ConfirmDialog /> is mounted in
 * the app layout and driven by this shared state.
 */
export function useConfirm() {
    function confirm(options: ConfirmOptions): Promise<boolean> {
        state.resolve?.(false);

        Object.assign(state, {
            confirmText: undefined,
            description: undefined,
            destructive: false,
            ...options,
            open: true,
        });

        return new Promise((resolve) => {
            state.resolve = resolve;
        });
    }

    function settle(confirmed: boolean): void {
        state.resolve?.(confirmed);
        state.resolve = null;
        state.open = false;
    }

    return { state, confirm, settle };
}
