import type { ComputedRef, Ref } from 'vue';
import { computed, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: Appearance) => void;
};

/*
 * Temple Astro is dark only (brand: deep navy with blue, gold and vermilion accents).
 * These helpers keep their old signatures so existing callers keep working, but the
 * theme is always dark and any light/system choice saved earlier is cleared.
 */
export function updateTheme(_value?: Appearance): void {
    if (typeof window === 'undefined') {
        return;
    }

    document.documentElement.classList.add('dark');
}

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        localStorage.removeItem('appearance');
    } catch {
        // Storage can be unavailable (private mode); the theme is still dark.
    }

    document.cookie = 'appearance=dark;path=/;max-age=31536000;SameSite=Lax';
    updateTheme();
}

const appearance = ref<Appearance>('dark');

export function useAppearance(): UseAppearanceReturn {
    return {
        appearance,
        resolvedAppearance: computed<ResolvedAppearance>(() => 'dark'),
        updateAppearance: () => updateTheme(),
    };
}
