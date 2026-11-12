<script setup lang="ts" generic="T extends string | number">
/*
 * Multi-select rendered as a fieldset of checkbox chips (keyboard and screen-reader friendly).
 */
import { Check } from '@lucide/vue';

const model = defineModel<T[]>({ default: () => [] });

defineProps<{
    legend: string;
    options: { value: T; label: string; hint?: string }[];
    error?: string;
    name: string;
    emptyText?: string;
}>();

const toggle = (value: T, checked: boolean) => {
    model.value = checked
        ? [...model.value, value]
        : model.value.filter((existing) => existing !== value);
};
</script>

<template>
    <fieldset
        class="grid gap-2"
        :aria-describedby="error ? `${name}-error` : undefined"
    >
        <legend class="mb-1.5 text-sm font-medium">{{ legend }}</legend>
        <p v-if="!options.length" class="text-sm text-muted-foreground">
            {{ emptyText ?? 'No options available.' }}
        </p>
        <div class="flex flex-wrap gap-2">
            <label
                v-for="option in options"
                :key="option.value"
                class="relative inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-full border px-3 text-sm transition has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                :class="
                    model.includes(option.value)
                        ? 'border-primary/50 bg-primary/15 text-foreground'
                        : 'border-border text-muted-foreground hover:border-primary/30'
                "
            >
                <input
                    type="checkbox"
                    class="sr-only"
                    :name="`${name}[]`"
                    :value="option.value"
                    :checked="model.includes(option.value)"
                    @change="
                        toggle(
                            option.value,
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                <Check
                    v-if="model.includes(option.value)"
                    class="size-3.5 text-primary"
                    aria-hidden="true"
                />
                <span>{{ option.label }}</span>
                <span
                    v-if="option.hint"
                    class="text-xs text-muted-foreground"
                    >{{ option.hint }}</span
                >
            </label>
        </div>
        <p
            v-if="error"
            :id="`${name}-error`"
            class="text-sm text-vermilion"
            role="alert"
        >
            {{ error }}
        </p>
    </fieldset>
</template>
