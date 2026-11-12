import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Warn before leaving a form with unsaved edits: browser tab close / reload and
 * Inertia GET visits (links, back button). Form submissions are never blocked.
 */
export function useUnsavedChanges(
    isDirty: () => boolean,
    message = 'You have unsaved changes. Leave this page and discard them?',
) {
    let removeInertiaListener: (() => void) | undefined;

    const onBeforeUnload = (event: BeforeUnloadEvent) => {
        if (isDirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    };

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload);
        removeInertiaListener = router.on('before', (event) => {
            const visit = event.detail.visit;

            if (
                visit.method === 'get' &&
                !visit.preserveState &&
                isDirty() &&
                !window.confirm(message)
            ) {
                event.preventDefault();
            }
        });
    });

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onBeforeUnload);
        removeInertiaListener?.();
    });
}
