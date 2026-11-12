<script setup lang="ts">
/*
 * Page header for console screens: title, a one-line description, optional meta
 * (status, counts) and actions — one primary button plus an ActionMenu for the rest.
 * `eyebrow` is accepted for backward compatibility but no longer rendered: the
 * breadcrumb bar and sidebar already say where you are.
 */
withDefaults(
    defineProps<{ title: string; description?: string; eyebrow?: string }>(),
    { description: '', eyebrow: '' },
);
</script>

<template>
    <div
        class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between"
    >
        <div class="min-w-0 md:flex-1">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h1 class="text-xl font-bold tracking-tight sm:text-2xl">
                    {{ title }}
                </h1>
                <slot name="badge" />
            </div>
            <p
                v-if="description"
                class="mt-1 max-w-3xl text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
            <slot name="meta" />
        </div>
        <div
            v-if="$slots.actions"
            class="flex flex-wrap items-center gap-2 md:max-w-[60%] md:shrink-0 md:justify-end"
        >
            <slot name="actions" />
        </div>
    </div>
</template>
