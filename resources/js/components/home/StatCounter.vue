<script setup lang="ts">
import { ref } from 'vue';
import { useCountUp } from '@/composables/useCountUp';

const props = defineProps<{ value: number; label: string; suffix?: string }>();

const el = ref<HTMLElement | null>(null);
const shown = useCountUp(() => props.value, el);
</script>

<template>
    <div
        ref="el"
        class="rounded-2xl border border-border bg-card/80 p-5 backdrop-blur"
    >
        <p
            class="text-gradient text-4xl font-extrabold tracking-tight"
            aria-hidden="true"
        >
            {{ shown }}{{ suffix }}
        </p>
        <p class="sr-only">{{ value }}{{ suffix }}</p>
        <p class="mt-1 text-sm text-muted-foreground">{{ label }}</p>
    </div>
</template>
