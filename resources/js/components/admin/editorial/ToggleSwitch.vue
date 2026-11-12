<script setup lang="ts">
const model = defineModel<boolean>({ default: false });

withDefaults(
    defineProps<{
        id?: string;
        label: string;
        description?: string;
        disabled?: boolean;
        srOnlyLabel?: boolean;
    }>(),
    {
        id: undefined,
        description: undefined,
        disabled: false,
        srOnlyLabel: false,
    },
);
</script>

<template>
    <div class="flex items-start gap-3">
        <button
            :id="id"
            type="button"
            role="switch"
            :aria-checked="model"
            :disabled="disabled"
            class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border border-transparent transition outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
            :class="model ? 'bg-primary' : 'bg-muted-foreground/30'"
            @click="model = !model"
        >
            <span class="sr-only" v-if="srOnlyLabel">{{ label }}</span>
            <span
                class="pointer-events-none block size-5 rounded-full bg-white shadow transition-transform"
                :class="model ? 'translate-x-5' : 'translate-x-0.5'"
            />
        </button>
        <label
            v-if="!srOnlyLabel"
            :for="id"
            class="min-w-0 cursor-pointer text-sm"
        >
            <span class="font-medium">{{ label }}</span>
            <span
                v-if="description"
                class="block text-xs text-muted-foreground"
                >{{ description }}</span
            >
        </label>
    </div>
</template>
