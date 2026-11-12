<script setup lang="ts">
/*
 * Definition list for detail facts. Use slot `value-<key>` to customise a value.
 */
defineProps<{
    items: { key: string; label: string; value?: string | number | null }[];
    columns?: 1 | 2 | 3;
}>();
</script>

<template>
    <dl
        class="grid gap-x-6 gap-y-3 text-sm"
        :class="{
            'sm:grid-cols-2': columns === 2,
            'sm:grid-cols-2 lg:grid-cols-3': columns === 3,
        }"
    >
        <div v-for="item in items" :key="item.key" class="min-w-0">
            <dt class="text-xs tracking-wide text-muted-foreground uppercase">
                {{ item.label }}
            </dt>
            <dd class="mt-0.5 break-words">
                <slot :name="`value-${item.key}`" :item="item">{{
                    item.value === null ||
                    item.value === undefined ||
                    item.value === ''
                        ? '—'
                        : item.value
                }}</slot>
            </dd>
        </div>
    </dl>
</template>
