<script setup lang="ts">
import type { Component } from 'vue';

export type Choice = {
    value: string;
    label: string;
    description?: string;
    icon?: Component;
    disabled?: boolean;
    badge?: string;
};

const props = withDefaults(
    defineProps<{
        name: string;
        legend: string;
        options: Choice[];
        modelValue: string | null;
        error?: string;
        hint?: string;
        columns?: string;
    }>(),
    { error: '', hint: '', columns: 'sm:grid-cols-2' },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <fieldset
        :id="`field-${name}`"
        tabindex="-1"
        class="flex flex-col gap-2 focus:outline-none"
        :aria-describedby="
            error ? `${name}-error` : hint ? `${name}-hint` : undefined
        "
        :aria-invalid="!!error || undefined"
    >
        <legend class="mb-1 text-sm font-medium">{{ legend }}</legend>
        <p
            v-if="hint"
            :id="`${name}-hint`"
            class="-mt-1 mb-1 text-xs text-muted-foreground"
        >
            {{ hint }}
        </p>
        <div class="grid grid-cols-1 gap-2.5" :class="columns">
            <label
                v-for="option in options"
                :key="option.value"
                class="relative flex min-h-12 cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                :class="[
                    props.modelValue === option.value
                        ? 'border-primary bg-primary/10 shadow-[0_0_0_1px_var(--primary)]'
                        : 'border-border bg-card hover:border-primary/40',
                    option.disabled ? 'cursor-not-allowed opacity-50' : '',
                ]"
            >
                <input
                    type="radio"
                    class="sr-only"
                    :name="name"
                    :value="option.value"
                    :checked="props.modelValue === option.value"
                    :disabled="option.disabled"
                    :aria-labelledby="`${name}-${option.value}-label`"
                    :aria-describedby="
                        option.description
                            ? `${name}-${option.value}-description`
                            : undefined
                    "
                    @change="emit('update:modelValue', option.value)"
                />
                <component
                    :is="option.icon"
                    v-if="option.icon"
                    class="mt-0.5 size-5 shrink-0 text-gold"
                    aria-hidden="true"
                />
                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span
                        :id="`${name}-${option.value}-label`"
                        class="flex flex-wrap items-center justify-between gap-2 text-sm font-semibold"
                    >
                        {{ option.label }}
                        <span
                            v-if="option.badge"
                            class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                            >{{ option.badge }}</span
                        >
                    </span>
                    <span
                        v-if="option.description"
                        :id="`${name}-${option.value}-description`"
                        class="text-xs text-muted-foreground"
                        >{{ option.description }}</span
                    >
                </span>
                <span
                    class="mt-0.5 grid size-4 shrink-0 grid-cols-1 place-items-center rounded-full border"
                    :class="
                        props.modelValue === option.value
                            ? 'border-primary bg-primary'
                            : 'border-muted-foreground/50'
                    "
                    aria-hidden="true"
                >
                    <span
                        v-if="props.modelValue === option.value"
                        class="size-1.5 rounded-full bg-primary-foreground"
                    />
                </span>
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
