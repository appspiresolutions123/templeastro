<script setup lang="ts">
const model = defineModel<boolean>({ default: false });

defineProps<{ id: string; disabled?: boolean; describedBy?: string }>();
</script>

<template>
    <button
        :id="id"
        type="button"
        role="switch"
        :aria-checked="model"
        :aria-describedby="describedBy"
        :disabled="disabled"
        class="relative inline-flex h-7 w-12 shrink-0 items-center rounded-full border border-border transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
        :class="model ? 'bg-primary' : 'bg-muted'"
        @click="model = !model"
    >
        <span
            class="inline-block size-5 rounded-full bg-white shadow transition-transform"
            :class="model ? 'translate-x-6' : 'translate-x-1'"
            aria-hidden="true"
        />
    </button>
</template>
