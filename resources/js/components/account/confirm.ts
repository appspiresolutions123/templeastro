import { reactive } from 'vue';

export type ConfirmOptions = {
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
};

type ConfirmState = Required<ConfirmOptions> & {
    open: boolean;
    resolve: ((confirmed: boolean) => void) | null;
};

/** One confirmation dialog for the whole account area, rendered by ConfirmHost in AccountLayout. */
export const confirmState = reactive<ConfirmState>({
    open: false,
    title: '',
    description: '',
    confirmLabel: '',
    cancelLabel: '',
    destructive: true,
    resolve: null,
});

/** Ask the devotee to confirm an action; resolves true only when they confirm. */
export function confirmAction(options: ConfirmOptions): Promise<boolean> {
    confirmState.resolve?.(false);

    return new Promise((resolve) => {
        Object.assign(confirmState, {
            description: '',
            confirmLabel: '',
            cancelLabel: '',
            destructive: true,
            ...options,
            open: true,
            resolve,
        });
    });
}

export function settleConfirm(confirmed: boolean): void {
    const resolve = confirmState.resolve;

    confirmState.open = false;
    confirmState.resolve = null;
    resolve?.(confirmed);
}
