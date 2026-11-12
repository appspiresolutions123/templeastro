<script setup lang="ts">
import { useTrans } from '@/composables/useTrans';

const { t } = useTrans();

const directions = [
    { label: 'N', deity: 'Kubera', angle: 0 },
    { label: 'NE', deity: 'Ishanya', angle: 45 },
    { label: 'E', deity: 'Indra', angle: 90 },
    { label: 'SE', deity: 'Agni', angle: 135 },
    { label: 'S', deity: 'Yama', angle: 180 },
    { label: 'SW', deity: 'Nairutya', angle: 225 },
    { label: 'W', deity: 'Varuna', angle: 270 },
    { label: 'NW', deity: 'Vayu', angle: 315 },
];

const point = (angle: number, radius: number) => {
    const rad = ((angle - 90) * Math.PI) / 180;

    return { x: 200 + radius * Math.cos(rad), y: 200 + radius * Math.sin(rad) };
};
</script>

<template>
    <svg
        viewBox="0 0 400 400"
        class="h-auto w-full"
        role="img"
        :aria-label="
            t('Eight Vastu directions and their traditional presiding deities')
        "
    >
        <defs>
            <radialGradient
                id="vc-bg"
                cx="200"
                cy="200"
                r="200"
                gradientUnits="userSpaceOnUse"
            >
                <stop stop-color="#16204A" />
                <stop offset="1" stop-color="#070C1C" />
            </radialGradient>
            <linearGradient
                id="vc-needle"
                x1="200"
                y1="70"
                x2="200"
                y2="330"
                gradientUnits="userSpaceOnUse"
            >
                <stop stop-color="#F2414D" />
                <stop offset=".5" stop-color="#F2414D" />
                <stop offset=".5" stop-color="#E8ECFF" />
                <stop offset="1" stop-color="#9AA5C9" />
            </linearGradient>
        </defs>
        <circle
            cx="200"
            cy="200"
            r="196"
            fill="url(#vc-bg)"
            stroke="#3D6DFF"
            stroke-opacity=".35"
            stroke-width="2"
        />
        <g class="animate-spin-slow" style="transform-origin: 200px 200px">
            <circle
                cx="200"
                cy="200"
                r="168"
                stroke="#FFC53D"
                stroke-opacity=".35"
                stroke-dasharray="2 10"
            />
            <circle
                cx="200"
                cy="200"
                r="120"
                stroke="#3D6DFF"
                stroke-opacity=".3"
                stroke-dasharray="1 6"
            />
        </g>
        <g v-for="d in directions" :key="d.label">
            <line
                :x1="point(d.angle, 60).x"
                :y1="point(d.angle, 60).y"
                :x2="point(d.angle, 150).x"
                :y2="point(d.angle, 150).y"
                stroke="#E8ECFF"
                :stroke-opacity="d.label.length === 1 ? 0.35 : 0.15"
            />
            <text
                :x="point(d.angle, 172).x"
                :y="point(d.angle, 172).y + 6"
                text-anchor="middle"
                :fill="
                    d.label === 'N'
                        ? '#F2414D'
                        : d.label === 'NE'
                          ? '#FFC53D'
                          : '#E8ECFF'
                "
                :font-size="d.label.length === 1 ? 20 : 14"
                font-weight="700"
                font-family="Poppins, sans-serif"
            >
                {{ d.label }}
            </text>
            <text
                :x="point(d.angle, 136).x"
                :y="point(d.angle, 136).y + 4"
                text-anchor="middle"
                fill="#9AA5C9"
                font-size="10"
                font-family="Poppins, sans-serif"
            >
                {{ t(d.deity) }}
            </text>
        </g>
        <g class="animate-needle" style="transform-origin: 200px 200px">
            <path d="M200 76 214 200 200 324 186 200Z" fill="url(#vc-needle)" />
        </g>
        <circle cx="200" cy="200" r="16" fill="#FFC53D" />
        <circle cx="200" cy="200" r="6" fill="#070C1C" />
    </svg>
</template>
