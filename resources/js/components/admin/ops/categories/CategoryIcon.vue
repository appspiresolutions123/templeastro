<script setup lang="ts">
/*
 * Renders a curated category icon name (App\Support\CategoryIcons) as a lucide component.
 */
import {
    Baby,
    Bell,
    BookOpen,
    Building2,
    CalendarHeart,
    Compass,
    Droplets,
    Flame,
    Flower2,
    Gem,
    HandHeart,
    Heart,
    Home,
    House,
    Landmark,
    Leaf,
    Map as MapIcon,
    Moon,
    Music,
    Orbit,
    ScrollText,
    Sparkles,
    Star,
    Sun,
    Sunrise,
    Tag,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{ name?: string | null; class?: string }>(),
    { name: null, class: 'size-4' },
);

const icons: Record<string, Component> = {
    flame: Flame,
    sparkles: Sparkles,
    baby: Baby,
    house: House,
    home: Home,
    droplets: Droplets,
    'flower-2': Flower2,
    bell: Bell,
    'hand-heart': HandHeart,
    orbit: Orbit,
    compass: Compass,
    'calendar-heart': CalendarHeart,
    sun: Sun,
    moon: Moon,
    star: Star,
    sunrise: Sunrise,
    'building-2': Building2,
    map: MapIcon,
    landmark: Landmark,
    'book-open': BookOpen,
    'scroll-text': ScrollText,
    music: Music,
    leaf: Leaf,
    gem: Gem,
    heart: Heart,
};

const icon = computed(
    () => (props.name ? icons[props.name] : undefined) ?? Tag,
);
</script>

<template>
    <component :is="icon" :class="props.class" aria-hidden="true" />
</template>
