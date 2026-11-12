<script setup lang="ts">
import { SlidersHorizontal, X } from '@lucide/vue';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useTrans } from '@/composables/useTrans';

/**
 * Listing filters: a sticky sidebar on large screens and a slide-in drawer on smaller ones.
 * The slot renders once, so field ids stay unique in both layouts.
 */
const props = withDefaults(
    defineProps<{
        id: string;
        resultLabel?: string;
        activeCount?: number;
    }>(),
    { resultLabel: '', activeCount: 0 },
);

const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ clear: [] }>();

const { t } = useTrans();
const panel = ref<HTMLElement | null>(null);

watch(open, async (value) => {
    document.documentElement.style.overflow = value ? 'hidden' : '';

    if (value) {
        await nextTick();
        panel.value?.focus();
    }
});

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && open.value) {
        open.value = false;
    }
}

onBeforeUnmount(() => {
    document.documentElement.style.overflow = '';
});
</script>

<template>
    <div class="contents" @keydown="onKeydown">
        <Transition
            enter-active-class="transition-opacity duration-200"
            leave-active-class="transition-opacity duration-150"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-[60] bg-black/70 backdrop-blur-sm lg:hidden"
                aria-hidden="true"
                @click="open = false"
            />
        </Transition>
        <aside
            :id="props.id"
            ref="panel"
            tabindex="-1"
            :aria-label="t('Filters')"
            class="[scrollbar-width:thin] [scrollbar-color:var(--border)_transparent] lg:sticky lg:top-32 lg:block lg:max-h-[calc(100vh-9rem)] lg:self-start lg:overflow-y-auto lg:overscroll-contain lg:rounded-2xl lg:border lg:border-border lg:bg-card/70 lg:p-5 lg:outline-none"
            :class="
                open
                    ? 'fixed inset-y-0 right-0 z-[61] flex w-[min(24rem,92vw)] flex-col overflow-y-auto border-l border-border bg-background shadow-2xl outline-none lg:static lg:z-auto lg:w-auto lg:shadow-none'
                    : 'hidden'
            "
        >
            <div
                class="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-border bg-background/95 px-5 py-4 backdrop-blur lg:static lg:mb-4 lg:border-0 lg:bg-transparent lg:p-0"
            >
                <p class="inline-flex items-center gap-2 font-semibold">
                    <SlidersHorizontal
                        class="size-4 text-gold"
                        aria-hidden="true"
                    />
                    {{ t('Filters') }}
                </p>
                <div class="flex items-center gap-1">
                    <button
                        v-if="activeCount"
                        type="button"
                        class="rounded-full px-2.5 py-1 text-sm font-medium text-muted-foreground transition hover:text-foreground"
                        @click="emit('clear')"
                    >
                        {{ t('Reset') }}
                    </button>
                    <button
                        type="button"
                        class="grid size-9 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground lg:hidden"
                        :aria-label="t('Close filters')"
                        @click="open = false"
                    >
                        <X class="size-5" aria-hidden="true" />
                    </button>
                </div>
            </div>
            <div class="flex flex-1 flex-col gap-6 px-5 py-5 lg:p-0">
                <slot />
            </div>
            <div
                class="sticky bottom-0 border-t border-border bg-background/95 p-4 backdrop-blur lg:hidden"
            >
                <button
                    type="button"
                    class="inline-flex h-12 w-full items-center justify-center rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90"
                    @click="open = false"
                >
                    {{ resultLabel ? resultLabel : t('Show results') }}
                </button>
            </div>
        </aside>
    </div>
</template>
