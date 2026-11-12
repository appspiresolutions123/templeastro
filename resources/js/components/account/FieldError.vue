<script setup lang="ts">
defineProps<{ id: string; message?: string | null }>();
</script>

<template>
    <p
        v-if="message"
        :id="id"
        class="mt-1.5 text-sm font-medium text-vermilion"
        role="alert"
    >
        {{ message }}
    </p>
</template>
