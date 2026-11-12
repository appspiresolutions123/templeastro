<script setup lang="ts">
import { Check } from '@lucide/vue';

defineProps<{ steps: string[]; current: number }>();
</script>

<template>
    <ol class="flex items-center gap-2 sm:gap-3" aria-label="Progress">
        <li
            v-for="(step, index) in steps"
            :key="step"
            class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3"
            :aria-current="index === current ? 'step' : undefined"
        >
            <span
                class="grid size-8 shrink-0 place-items-center rounded-full text-sm font-semibold ring-1 transition"
                :class="
                    index < current
                        ? 'bg-success/15 text-success ring-success/40'
                        : index === current
                          ? 'bg-primary text-primary-foreground shadow-[0_0_0_4px_var(--glow-blue)] ring-primary'
                          : 'bg-muted text-muted-foreground ring-border'
                "
            >
                <Check
                    v-if="index < current"
                    class="size-4"
                    aria-hidden="true"
                />
                <span v-else>{{ index + 1 }}</span>
            </span>
            <span
                class="hidden truncate text-sm font-medium sm:block"
                :class="
                    index === current
                        ? 'text-foreground'
                        : 'text-muted-foreground'
                "
                >{{ step }}</span
            >
            <span
                v-if="index < steps.length - 1"
                class="h-px flex-1"
                :class="index < current ? 'bg-success/50' : 'bg-border'"
                aria-hidden="true"
            />
        </li>
    </ol>
</template>
