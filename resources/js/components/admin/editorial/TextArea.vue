<script setup lang="ts">
const model = defineModel<string | null | undefined>({ default: '' });

withDefaults(
    defineProps<{
        id?: string;
        rows?: number;
        invalid?: boolean;
        describedby?: string;
        placeholder?: string;
        lang?: string;
        mono?: boolean;
    }>(),
    {
        id: undefined,
        rows: 4,
        invalid: false,
        describedby: undefined,
        placeholder: undefined,
        lang: undefined,
        mono: false,
    },
);
</script>

<template>
    <textarea
        :id="id"
        v-model="model"
        :rows="rows"
        :lang="lang"
        :placeholder="placeholder"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedby"
        class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30"
        :class="
            mono ? 'font-mono text-[13px] leading-relaxed' : 'leading-relaxed'
        "
    />
</template>
