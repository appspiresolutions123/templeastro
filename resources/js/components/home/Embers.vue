<script setup lang="ts">
/*
 * Floating ember particles for dark hero and CTA bands. Pure CSS; deterministic positions.
 */
withDefaults(defineProps<{ count?: number }>(), { count: 18 });

const embers = (count: number) =>
    Array.from({ length: count }, (_, i) => ({
        left: `${(i * 53) % 100}%`,
        size: `${2 + ((i * 7) % 4)}px`,
        dur: `${8 + ((i * 3) % 7)}s`,
        delay: `${-((i * 1.7) % 9)}s`,
        drift: `${(i % 2 ? 1 : -1) * (10 + ((i * 11) % 40))}px`,
        hue: i % 3 === 0 ? '#F2414D' : i % 3 === 1 ? '#FFC53D' : '#FFE29A',
    }));
</script>

<template>
    <div
        class="pointer-events-none absolute inset-0 overflow-hidden"
        aria-hidden="true"
    >
        <span
            v-for="(ember, i) in embers(count)"
            :key="i"
            class="absolute bottom-0 animate-ember rounded-full"
            :style="{
                left: ember.left,
                width: ember.size,
                height: ember.size,
                background: ember.hue,
                boxShadow: `0 0 10px 2px ${ember.hue}`,
                '--dur': ember.dur,
                '--delay': ember.delay,
                '--drift': ember.drift,
            }"
        />
    </div>
</template>
