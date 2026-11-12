<script setup lang="ts">
/*
 * Card section used on admin detail pages.
 */
withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        id?: string;
        flush?: boolean;
    }>(),
    {
        title: '',
        description: '',
        id: undefined,
        flush: false,
    },
);
</script>

<template>
    <section
        :id="id"
        class="scroll-mt-24 overflow-hidden rounded-2xl border border-border bg-card"
        :aria-labelledby="id && title ? `${id}-title` : undefined"
    >
        <header
            v-if="title || $slots.actions"
            class="flex flex-wrap items-start justify-between gap-3 border-b border-border/70 px-5 py-4"
        >
            <div class="min-w-0">
                <h2
                    :id="id ? `${id}-title` : undefined"
                    class="text-base font-semibold"
                >
                    {{ title }}
                </h2>
                <p
                    v-if="description"
                    class="mt-0.5 text-sm text-muted-foreground"
                >
                    {{ description }}
                </p>
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap gap-2">
                <slot name="actions" />
            </div>
        </header>
        <div :class="flush ? '' : 'p-5'">
            <slot />
        </div>
    </section>
</template>
