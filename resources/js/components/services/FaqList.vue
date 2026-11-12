<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';

defineProps<{ items: { q: string; a: string }[] }>();
</script>

<template>
    <div
        class="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card"
    >
        <details v-for="item in items" :key="item.q" class="group">
            <summary
                class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 font-medium transition hover:bg-muted/40 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none [&::-webkit-details-marker]:hidden"
            >
                {{ item.q }}
                <ChevronDown
                    class="size-4 shrink-0 text-muted-foreground transition group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <p class="px-5 pb-5 text-sm leading-relaxed text-muted-foreground">
                {{ item.a }}
            </p>
        </details>
    </div>
</template>
