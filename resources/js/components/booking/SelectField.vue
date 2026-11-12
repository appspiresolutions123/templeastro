<script setup lang="ts">
const model = defineModel<string | number | null>({ default: null });

withDefaults(
    defineProps<{
        id: string;
        options: { value: string | number; label: string }[];
        placeholder?: string;
        describedBy?: string;
        invalid?: boolean;
    }>(),
    { placeholder: '', describedBy: undefined, invalid: false },
);
</script>

<template>
    <select
        :id="id"
        v-model="model"
        :aria-describedby="describedBy"
        :aria-invalid="invalid || undefined"
        class="h-11 w-full rounded-md border border-input bg-background px-3 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm"
    >
        <option v-if="placeholder" :value="null">{{ placeholder }}</option>
        <option
            v-for="option in options"
            :key="option.value"
            :value="option.value"
        >
            {{ option.label }}
        </option>
    </select>
</template>
