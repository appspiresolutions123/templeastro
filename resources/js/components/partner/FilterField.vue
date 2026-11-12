<script setup lang="ts">
/*
 * Compact labelled filter control for PartnerToolbar (native select or date input via slot).
 */
withDefaults(defineProps<{ id: string; label: string; wide?: boolean }>(), {
    wide: false,
});
</script>

<template>
    <div class="grid min-w-0 gap-1" :class="wide ? 'lg:w-56' : 'lg:w-40'">
        <label :for="id" class="text-xs font-medium text-muted-foreground">{{
            label
        }}</label>
        <slot />
    </div>
</template>
