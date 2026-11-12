<script setup lang="ts">
const model = defineModel<string | null>({ default: '' });

withDefaults(
    defineProps<{
        id: string;
        rows?: number;
        maxlength?: number;
        describedBy?: string;
        invalid?: boolean;
    }>(),
    {
        rows: 3,
        maxlength: undefined,
        describedBy: undefined,
        invalid: false,
    },
);
</script>

<template>
    <textarea
        :id="id"
        v-model="model"
        :rows="rows"
        :maxlength="maxlength"
        :aria-describedby="describedBy"
        :aria-invalid="invalid || undefined"
        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
    />
</template>
