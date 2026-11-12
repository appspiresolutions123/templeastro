<script setup lang="ts">
import { Minus, Plus, Type } from '@lucide/vue';
import { onMounted } from 'vue';
import { useTrans } from '@/composables/useTrans';

/**
 * A−/A+ reading size for library articles, remembered per browser. Storage can be unavailable
 * (private windows, blocked site data), so every access is wrapped.
 */
const size = defineModel<number>({ default: 100 });

const STORAGE_KEY = 'ta.reading-size';
const SIZES = [90, 100, 112, 125, 140];

const { t } = useTrans();

onMounted(() => {
    try {
        const stored = Number(window.localStorage.getItem(STORAGE_KEY));

        if (SIZES.includes(stored)) {
            size.value = stored;
        }
    } catch {
        // Storage unavailable: keep the default size.
    }
});

function step(delta: number) {
    const index = Math.min(
        SIZES.length - 1,
        Math.max(0, SIZES.indexOf(size.value) + delta),
    );
    size.value = SIZES[index];

    try {
        window.localStorage.setItem(STORAGE_KEY, String(size.value));
    } catch {
        // Storage unavailable: the size applies to this page view only.
    }
}
</script>

<template>
    <div
        class="inline-flex items-center gap-1 rounded-full border border-border bg-card p-1"
        role="group"
        :aria-label="t('Reading size')"
    >
        <Type class="mx-1.5 size-4 text-muted-foreground" aria-hidden="true" />
        <button
            type="button"
            class="grid size-9 place-items-center rounded-full transition hover:bg-muted disabled:opacity-40"
            :disabled="size === SIZES[0]"
            :aria-label="t('Decrease text size')"
            @click="step(-1)"
        >
            <Minus class="size-4" />
        </button>
        <span
            class="min-w-11 text-center text-xs font-semibold tabular-nums"
            aria-live="polite"
            >{{ size }}%</span
        >
        <button
            type="button"
            class="grid size-9 place-items-center rounded-full transition hover:bg-muted disabled:opacity-40"
            :disabled="size === SIZES[SIZES.length - 1]"
            :aria-label="t('Increase text size')"
            @click="step(1)"
        >
            <Plus class="size-4" />
        </button>
    </div>
</template>
