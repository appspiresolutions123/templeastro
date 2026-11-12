<script setup lang="ts">
withDefaults(defineProps<{ size?: number }>(), { size: 36 });
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 40 40"
        fill="none"
        aria-hidden="true"
    >
        <defs>
            <linearGradient id="ta-bg" x1="0" y1="0" x2="40" y2="40">
                <stop offset="0" stop-color="#3D6DFF" />
                <stop offset="1" stop-color="#1B2C8F" />
            </linearGradient>
            <linearGradient id="ta-flame" x1="20" y1="6" x2="20" y2="26">
                <stop offset="0" stop-color="#FFD66E" />
                <stop offset="0.55" stop-color="#FFB020" />
                <stop offset="1" stop-color="#F2414D" />
            </linearGradient>
        </defs>
        <rect width="40" height="40" rx="12" fill="url(#ta-bg)" />
        <path
            d="M7 16.5 20 8l13 8.5"
            stroke="#FFFFFF"
            stroke-opacity=".35"
            stroke-width="1.6"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <path
            d="M20 9.5c3.6 4 5.2 7 5.2 9.6A5.2 5.2 0 0 1 20 24.3a5.2 5.2 0 0 1-5.2-5.2c0-2.6 1.6-5.6 5.2-9.6Z"
            fill="url(#ta-flame)"
        />
        <path
            d="M20 15.2c1.5 1.8 2.2 3.1 2.2 4.2a2.2 2.2 0 0 1-4.4 0c0-1.1.7-2.4 2.2-4.2Z"
            fill="#FFF4D6"
        />
        <path
            d="M9.5 26.5h21c-.9 3.4-5.1 5.7-10.5 5.7S10.4 29.9 9.5 26.5Z"
            fill="#FFC53D"
        />
        <path
            d="M14 26.5h12"
            stroke="#1A1300"
            stroke-opacity=".25"
            stroke-width="1.2"
            stroke-linecap="round"
        />
    </svg>
</template>
