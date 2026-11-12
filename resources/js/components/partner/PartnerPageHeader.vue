<script setup lang="ts">
withDefaults(
    defineProps<{ title: string; description?: string; eyebrow?: string }>(),
    { description: '', eyebrow: '' },
);
</script>

<template>
    <div
        class="flex flex-col gap-4 border-b border-border/70 pb-5 xl:flex-row xl:items-end xl:justify-between"
    >
        <div class="min-w-0 xl:flex-1">
            <p
                v-if="eyebrow"
                class="mb-1 text-[11px] font-semibold tracking-[0.18em] text-gold uppercase"
            >
                {{ eyebrow }}
            </p>
            <h1 class="text-2xl font-bold tracking-tight">{{ title }}</h1>
            <p
                v-if="description"
                class="mt-1 max-w-3xl text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
