<script setup lang="ts">
import BrandMark from '@/components/site/BrandMark.vue';

withDefaults(defineProps<{ compact?: boolean; subtitle?: string }>(), {
    compact: false,
    subtitle: 'Sanatana Dharma services',
});
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <BrandMark :size="compact ? 32 : 38" />
        <span class="flex flex-col leading-none">
            <span class="text-[1.05rem] font-bold tracking-tight">
                Temple<span class="text-gold"> Astro</span>
            </span>
            <span
                v-if="!compact"
                class="mt-1 text-[0.62rem] font-medium tracking-[0.18em] text-muted-foreground uppercase"
                >{{ subtitle }}</span
            >
        </span>
    </span>
</template>
