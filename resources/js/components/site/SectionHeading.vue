<script setup lang="ts">
withDefaults(
    defineProps<{
        eyebrow?: string;
        title: string;
        description?: string;
        as?: string;
        center?: boolean;
    }>(),
    { eyebrow: '', description: '', as: 'h2', center: false },
);
</script>

<template>
    <div
        class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between"
        :class="
            center ? 'items-center text-center md:flex-col md:items-center' : ''
        "
    >
        <div class="max-w-2xl" :class="center ? 'mx-auto' : ''">
            <p
                v-if="eyebrow"
                class="mb-2 inline-flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-gold uppercase"
            >
                <span class="h-px w-6 bg-gold/60" aria-hidden="true" />
                {{ eyebrow }}
            </p>
            <component
                :is="as"
                class="text-2xl font-bold tracking-tight sm:text-3xl"
            >
                {{ title }}
            </component>
            <p v-if="description" class="mt-2 text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <div v-if="$slots.default" class="shrink-0">
            <slot />
        </div>
    </div>
</template>
