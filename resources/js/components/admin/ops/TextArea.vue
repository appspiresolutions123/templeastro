<script setup lang="ts">
import { cn } from '@/lib/utils';

const model = defineModel<string | null>({ default: '' });

const props = withDefaults(defineProps<{ rows?: number; class?: string }>(), {
    rows: 3,
    class: '',
});
</script>

<template>
    <textarea
        v-model="model"
        :rows="rows"
        :class="
            cn(
                'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive md:text-sm dark:bg-input/30',
                props.class,
            )
        "
    />
</template>
