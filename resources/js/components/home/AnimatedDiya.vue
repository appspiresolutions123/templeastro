<script setup lang="ts">
withDefaults(defineProps<{ size?: number }>(), { size: 120 });
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 120 120"
        fill="none"
        aria-hidden="true"
        class="overflow-visible"
    >
        <defs>
            <radialGradient
                id="diya-glow"
                cx="60"
                cy="52"
                r="46"
                gradientUnits="userSpaceOnUse"
            >
                <stop stop-color="#FFC53D" stop-opacity=".55" />
                <stop offset="1" stop-color="#FFC53D" stop-opacity="0" />
            </radialGradient>
            <linearGradient
                id="diya-flame"
                x1="60"
                y1="18"
                x2="60"
                y2="70"
                gradientUnits="userSpaceOnUse"
            >
                <stop stop-color="#FFF4D6" />
                <stop offset=".35" stop-color="#FFD66E" />
                <stop offset=".75" stop-color="#FF9F43" />
                <stop offset="1" stop-color="#F2414D" />
            </linearGradient>
            <linearGradient
                id="diya-bowl"
                x1="20"
                y1="72"
                x2="100"
                y2="104"
                gradientUnits="userSpaceOnUse"
            >
                <stop stop-color="#C2410C" />
                <stop offset=".5" stop-color="#9A3412" />
                <stop offset="1" stop-color="#7C2D12" />
            </linearGradient>
        </defs>
        <circle
            cx="60"
            cy="52"
            r="46"
            fill="url(#diya-glow)"
            class="animate-glow"
        />
        <g class="animate-flicker">
            <path
                d="M60 18c9 12 13 21 13 29a13 13 0 0 1-26 0c0-8 4-17 13-29Z"
                fill="url(#diya-flame)"
            />
            <path
                d="M60 36c4 5 6 9 6 12a6 6 0 0 1-12 0c0-3 2-7 6-12Z"
                fill="#FFF8E6"
            />
        </g>
        <path d="M58 62h4v8h-4z" fill="#3B2410" />
        <path
            d="M14 70h92c-3 18-21 32-46 32S17 88 14 70Z"
            fill="url(#diya-bowl)"
        />
        <path
            d="M14 70h92"
            stroke="#FFC53D"
            stroke-width="3"
            stroke-linecap="round"
        />
        <path
            d="M30 82c8 6 18 9 30 9s22-3 30-9"
            stroke="#FFC53D"
            stroke-opacity=".5"
            stroke-width="2"
            stroke-linecap="round"
            stroke-dasharray="2 6"
        />
    </svg>
</template>
