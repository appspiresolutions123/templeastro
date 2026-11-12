<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { Option } from '@/types/admin-editorial';

const model = defineModel<string | number | null | undefined>();

withDefaults(
    defineProps<{
        id?: string;
        options: Option[];
        placeholder?: string;
        invalid?: boolean;
        describedby?: string;
        size?: 'sm' | 'default';
    }>(),
    {
        id: undefined,
        placeholder: undefined,
        invalid: false,
        describedby: undefined,
        size: 'default',
    },
);
</script>

<template>
    <div class="relative min-w-0">
        <select
            :id="id"
            v-model="model"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedby"
            class="w-full min-w-0 appearance-none rounded-md border border-input bg-transparent pr-8 pl-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30 [&>option]:bg-popover [&>option]:text-popover-foreground"
            :class="size === 'sm' ? 'h-8' : 'h-9'"
        >
            <option v-if="placeholder !== undefined" :value="null">
                {{ placeholder }}
            </option>
            <option
                v-for="option in options"
                :key="String(option.value)"
                :value="option.value"
            >
                {{ option.label }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
    </div>
</template>
