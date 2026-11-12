import { reactive } from 'vue';

export type ConfirmOptions = {
    title: string;
    description?: string;
    confirmLabel: string;
    destructive?: boolean;
};

type ConfirmState = ConfirmOptions & {
    open: boolean;
    resolve: ((confirmed: boolean) => void) | null;
};

/** One shared confirmation dialog, rendered by PartnerConfirmHost in PartnerLayout. */
export const confirmState = reactive<ConfirmState>({
    open: false,
    title: '',
    description: '',
    confirmLabel: '',
    destructive: true,
    resolve: null,
});

/**
 * Settle the open confirmation (true when the partner confirmed).
 */
export function settleConfirm(confirmed: boolean): void {
    const resolve = confirmState.resolve;

    confirmState.open = false;
    confirmState.resolve = null;
    resolve?.(confirmed);
}

/**
 * Ask the partner to confirm an action in a styled dialog instead of window.confirm.
 */
export function useConfirm() {
    return (options: ConfirmOptions) =>
        new Promise<boolean>((resolve) => {
            confirmState.resolve?.(false);
            Object.assign(confirmState, {
                description: '',
                destructive: true,
                ...options,
                open: true,
                resolve,
            });
        });
}
