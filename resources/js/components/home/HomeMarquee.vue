<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ items: string[] }>();

const rows = computed(() => {
    const half = Math.ceil(props.items.length / 2);

    return [props.items.slice(0, half), props.items.slice(half)].filter(
        (row) => row.length,
    );
});
</script>

<template>
    <section
        class="relative border-y border-border/60 bg-surface py-5"
        aria-label="Services and festivals"
    >
        <div class="flex flex-col gap-3 overflow-hidden mask-fade-x">
            <div
                v-for="(row, r) in rows"
                :key="r"
                class="flex w-max gap-3 hover:[animation-play-state:paused]"
                :class="
                    r === 0
                        ? 'animate-marquee'
                        : 'animate-marquee-slow [animation-direction:reverse]'
                "
            >
                <span
                    v-for="(item, i) in [...row, ...row]"
                    :key="`${r}-${i}`"
                    class="inline-flex items-center gap-3 rounded-full border border-border bg-card px-4 py-2 text-sm font-medium whitespace-nowrap"
                    :aria-hidden="i >= row.length ? 'true' : undefined"
                >
                    <span
                        class="size-1.5 rounded-full"
                        :class="
                            i % 3 === 0
                                ? 'bg-gold'
                                : i % 3 === 1
                                  ? 'bg-vermilion'
                                  : 'bg-primary'
                        "
                        aria-hidden="true"
                    />
                    {{ item }}
                </span>
            </div>
        </div>
    </section>
</template>
