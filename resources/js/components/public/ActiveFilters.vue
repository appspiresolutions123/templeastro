<script setup lang="ts">
import { X } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

export type ActiveFilterChip = { key: string; label: string };

defineProps<{ chips: ActiveFilterChip[] }>();
const emit = defineEmits<{ remove: [key: string]; clear: [] }>();

const { t } = useTrans();
</script>

<template>
    <div
        v-if="chips.length"
        class="flex flex-wrap items-center gap-2"
        :aria-label="t('Active filters')"
        role="group"
    >
        <button
            v-for="chip in chips"
            :key="chip.key"
            type="button"
            class="group inline-flex min-h-8 max-w-full items-center gap-1.5 rounded-full border border-gold/35 bg-gold/10 py-1 pr-2 pl-3 text-sm font-medium text-foreground transition hover:border-gold/70 hover:bg-gold/15 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            :aria-label="t('Remove filter :name', { name: chip.label })"
            @click="emit('remove', chip.key)"
        >
            <span class="truncate">{{ chip.label }}</span>
            <X
                class="size-3.5 shrink-0 text-gold transition group-hover:scale-110"
                aria-hidden="true"
            />
        </button>
        <button
            type="button"
            class="min-h-8 rounded-full px-2 text-sm font-semibold text-muted-foreground underline-offset-4 transition hover:text-foreground hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            @click="emit('clear')"
        >
            {{ t('Clear all') }}
        </button>
    </div>
</template>
