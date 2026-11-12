<script setup lang="ts">
/**
 * Readable long-form typography for policy, help and statement pages (slot or sanitised HTML).
 */
withDefaults(defineProps<{ html?: string | null }>(), { html: null });
</script>

<template>
    <div v-if="html" class="ta-prose" v-html="html" />
    <div v-else class="ta-prose"><slot /></div>
</template>

<style scoped>
.ta-prose {
    color: var(--muted-foreground);
    line-height: 1.75;
    font-size: 1rem;
}
.ta-prose :deep(h2) {
    color: var(--foreground);
    font-size: 1.35rem;
    font-weight: 700;
    line-height: 1.3;
    margin: 2rem 0 0.75rem;
}
.ta-prose :deep(h3) {
    color: var(--foreground);
    font-size: 1.1rem;
    font-weight: 600;
    margin: 1.5rem 0 0.5rem;
}
.ta-prose :deep(> :first-child),
.ta-prose :deep(section > h2:first-child) {
    margin-top: 0;
}
.ta-prose :deep(p) {
    margin: 0.75rem 0;
}
.ta-prose :deep(ul),
.ta-prose :deep(ol) {
    margin: 0.75rem 0;
    padding-left: 1.4rem;
}
.ta-prose :deep(ul) {
    list-style: disc;
}
.ta-prose :deep(ol) {
    list-style: decimal;
}
.ta-prose :deep(li) {
    margin: 0.35rem 0;
}
.ta-prose :deep(li::marker) {
    color: var(--gold);
}
.ta-prose :deep(strong) {
    color: var(--foreground);
    font-weight: 600;
}
.ta-prose :deep(a) {
    color: var(--foreground);
    font-weight: 500;
    text-decoration: underline;
    text-underline-offset: 3px;
}
.ta-prose :deep(table) {
    width: 100%;
    margin: 1rem 0;
    border-collapse: collapse;
    font-size: 0.925rem;
    display: block;
    overflow-x: auto;
}
.ta-prose :deep(th),
.ta-prose :deep(td) {
    border: 1px solid var(--border);
    padding: 0.6rem 0.8rem;
    text-align: left;
}
.ta-prose :deep(th) {
    color: var(--foreground);
    background: color-mix(in oklab, var(--muted) 70%, transparent);
    font-weight: 600;
}
</style>
