<script setup lang="ts">
/*
 * Accessible native <select> styled like the UI kit inputs (works well on mobile and with keyboards).
 */
import { cn } from '@/lib/utils';

type Option = { value: string | number; label: string; disabled?: boolean };

const model = defineModel<string | number | null>({ default: '' });

const props = withDefaults(
    defineProps<{ options: Option[]; placeholder?: string; class?: string }>(),
    {
        placeholder: '',
        class: '',
    },
);
</script>

<template>
    <select
        v-model="model"
        :class="
            cn(
                'h-9 w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive dark:bg-input/30',
                props.class,
            )
        "
    >
        <option v-if="placeholder" value="">{{ placeholder }}</option>
        <option
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            :disabled="option.disabled"
        >
            {{ option.label }}
        </option>
    </select>
</template>
