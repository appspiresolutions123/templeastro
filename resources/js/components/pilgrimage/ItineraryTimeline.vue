<script setup lang="ts">
import { useTrans } from '@/composables/useTrans';
import type { ItineraryDay } from '@/types/pilgrimage';

defineProps<{ days: ItineraryDay[] }>();

const { t } = useTrans();
</script>

<template>
    <ol class="relative grid gap-6 border-l border-gold/30 pl-6">
        <li v-for="day in days" :key="day.day" v-reveal class="relative">
            <span
                class="absolute top-0 -left-[2.15rem] grid size-8 place-items-center rounded-full bg-gold text-xs font-bold text-gold-foreground ring-4 ring-background"
                aria-hidden="true"
                >{{ day.day }}</span
            >
            <p class="text-xs font-semibold tracking-wide text-gold uppercase">
                {{ t('Day :day', { day: day.day }) }}
            </p>
            <h3 class="mt-0.5 font-semibold">{{ day.title }}</h3>
            <p
                v-if="day.details"
                class="mt-1 text-sm whitespace-pre-line text-muted-foreground"
            >
                {{ day.details }}
            </p>
        </li>
    </ol>
</template>
