<script setup lang="ts">
import { Check } from '@lucide/vue';

export type ChipOption = { value: string | null; label: string };

const props = defineProps<{
    label: string;
    options: ChipOption[];
    modelValue: string | null;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const select = (value: string | null) =>
    emit('update:modelValue', props.modelValue === value ? null : value);
</script>

<template>
    <div class="flex min-w-0 flex-col gap-2">
        <p
            :id="`chips-${label}`"
            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
        >
            {{ label }}
        </p>
        <div
            role="group"
            :aria-labelledby="`chips-${label}`"
            class="-mx-1 scrollbar-none flex gap-2 overflow-x-auto px-1 pb-1 sm:flex-wrap sm:overflow-visible"
        >
            <button
                v-for="option in options"
                :key="option.value ?? 'all'"
                type="button"
                :aria-pressed="modelValue === option.value"
                class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-sm font-medium whitespace-nowrap transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :class="
                    modelValue === option.value
                        ? 'border-primary bg-primary text-primary-foreground shadow-[0_0_0_3px_var(--glow-blue)]'
                        : 'border-border bg-card text-muted-foreground hover:border-primary/50 hover:text-foreground'
                "
                @click="select(option.value)"
            >
                <Check
                    v-if="modelValue === option.value"
                    class="size-3.5"
                    aria-hidden="true"
                />
                {{ option.label }}
            </button>
        </div>
    </div>
</template>
