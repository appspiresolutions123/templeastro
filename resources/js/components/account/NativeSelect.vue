<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { cn } from '@/lib/utils';

const model = defineModel<string | number | null>();

defineProps<{ class?: string; invalid?: boolean }>();
</script>

<template>
    <div class="relative">
        <select
            v-model="model"
            :aria-invalid="invalid || undefined"
            :class="
                cn(
                    'h-11 w-full min-w-0 appearance-none rounded-xl border border-input bg-background py-2 pr-9 pl-3 text-base shadow-xs transition outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30',
                    $props.class,
                )
            "
        >
            <slot />
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
    </div>
</template>
