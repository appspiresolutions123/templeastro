<script setup lang="ts">
withDefaults(
    defineProps<{
        initials: string;
        accent?: string | null;
        photoUrl?: string | null;
        size?: 'sm' | 'md' | 'lg' | 'xl';
        verified?: boolean;
    }>(),
    { accent: null, photoUrl: null, size: 'md', verified: false },
);

const sizes = {
    sm: 'size-10 text-sm',
    md: 'size-14 text-lg',
    lg: 'size-20 text-2xl',
    xl: 'size-28 text-4xl',
};
</script>

<template>
    <span class="relative inline-block shrink-0">
        <span
            class="grid place-items-center overflow-hidden rounded-2xl font-bold text-white shadow-lg ring-2 ring-white/10"
            :class="sizes[size]"
            :style="{
                background: `linear-gradient(135deg, ${accent ?? '#3D6DFF'} 0%, #0B1124 130%)`,
            }"
        >
            <img
                v-if="photoUrl"
                :src="photoUrl"
                alt=""
                class="size-full object-cover"
            />
            <span v-else aria-hidden="true">{{ initials }}</span>
        </span>
        <span
            v-if="verified"
            class="absolute -right-1 -bottom-1 grid size-5 place-items-center rounded-full bg-success text-[10px] text-white ring-2 ring-background"
            aria-hidden="true"
            >✓</span
        >
    </span>
</template>
