<script setup lang="ts">
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type { Direction } from '@/types/services';

const props = withDefaults(
    defineProps<{
        name: string;
        legend: string;
        hint?: string;
        modelValue: Direction | null;
        error?: string;
    }>(),
    { hint: '', error: '' },
);
const emit = defineEmits<{ 'update:modelValue': [value: Direction] }>();

const { t } = useTrans();

const grid = computed<{ value: Direction; short: string; label: string }[]>(
    () => [
        { value: 'nw', short: t('NW'), label: t('North-west') },
        { value: 'n', short: t('N'), label: t('North') },
        { value: 'ne', short: t('NE'), label: t('North-east') },
        { value: 'w', short: t('W'), label: t('West') },
        { value: 'unknown', short: '?', label: t('Not sure') },
        { value: 'e', short: t('E'), label: t('East') },
        { value: 'sw', short: t('SW'), label: t('South-west') },
        { value: 's', short: t('S'), label: t('South') },
        { value: 'se', short: t('SE'), label: t('South-east') },
    ],
);
</script>

<template>
    <fieldset
        :id="`field-${name}`"
        tabindex="-1"
        class="flex flex-col gap-2 focus:outline-none"
        :aria-describedby="
            error ? `${name}-error` : hint ? `${name}-hint` : undefined
        "
    >
        <legend class="text-sm font-medium">{{ legend }}</legend>
        <p
            v-if="hint"
            :id="`${name}-hint`"
            class="text-xs text-muted-foreground"
        >
            {{ hint }}
        </p>
        <div class="relative grid w-fit grid-cols-3 gap-1.5 rounded-full p-3">
            <div
                class="pointer-events-none absolute inset-0 rounded-full border border-dashed border-border"
                aria-hidden="true"
            />
            <label
                v-for="cell in grid"
                :key="cell.value"
                :title="cell.label"
                class="relative grid size-12 cursor-pointer grid-cols-1 place-items-center rounded-xl border text-sm font-semibold transition has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                :class="
                    props.modelValue === cell.value
                        ? 'border-primary bg-primary text-primary-foreground'
                        : cell.value === 'unknown'
                          ? 'border-border bg-muted text-muted-foreground hover:border-primary/40'
                          : 'border-border bg-card hover:border-primary/40'
                "
            >
                <input
                    type="radio"
                    class="sr-only"
                    :name="name"
                    :value="cell.value"
                    :checked="props.modelValue === cell.value"
                    @change="emit('update:modelValue', cell.value)"
                />
                <span aria-hidden="true">{{ cell.short }}</span>
                <span class="sr-only">{{ cell.label }}</span>
            </label>
        </div>
        <p
            v-if="error"
            :id="`${name}-error`"
            class="text-sm font-medium text-vermilion"
        >
            {{ error }}
        </p>
    </fieldset>
</template>
