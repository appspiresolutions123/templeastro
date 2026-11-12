<script setup lang="ts">
import { cn } from '@/lib/utils';

const model = defineModel<string>({ default: '' });

defineProps<{ class?: string; invalid?: boolean }>();
</script>

<template>
    <textarea
        v-model="model"
        :aria-invalid="invalid || undefined"
        :class="
            cn(
                'w-full min-w-0 rounded-xl border border-input bg-transparent px-3 py-2.5 text-base shadow-xs transition outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30',
                $props.class,
            )
        "
    />
</template>
