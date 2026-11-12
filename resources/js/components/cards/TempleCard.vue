<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Clock3, Landmark, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { show as templeShow } from '@/routes/temples';
import type { TempleCard } from '@/types/domain';

const props = defineProps<{ temple: TempleCard }>();

const page = usePage();
const { t } = useTrans();
const { date } = useFormat();

const href = computed(() =>
    templeShow.url({ locale: page.props.locale, slug: props.temple.slug }),
);
const accent = computed(() => props.temple.accent ?? '#FFC83D');
const isStale = computed(() => {
    if (!props.temple.last_checked_at) {
        return true;
    }

    return (
        Date.now() -
            new Date(
                `${props.temple.last_checked_at}T00:00:00+05:30`,
            ).getTime() >
        90 * 86400 * 1000
    );
});
</script>

<template>
    <article
        class="group relative flex card-hover flex-col overflow-hidden rounded-2xl border border-border bg-card"
    >
        <div
            class="relative h-24 overflow-hidden"
            :style="{
                background: `radial-gradient(120% 140% at 0% 0%, ${accent}55 0%, transparent 55%), radial-gradient(100% 120% at 100% 100%, #3D6DFF33 0%, transparent 55%), linear-gradient(135deg, #0D1530, #0A0F22)`,
            }"
        >
            <div
                class="absolute inset-0 bg-grid opacity-40"
                aria-hidden="true"
            />
            <span
                class="absolute top-4 left-4 grid size-10 place-items-center rounded-xl bg-white/10 ring-1 ring-white/15 backdrop-blur"
            >
                <Landmark class="size-5 text-gold" aria-hidden="true" />
            </span>
            <span
                class="absolute top-4 right-4 rounded-full bg-black/35 px-2.5 py-1 text-[11px] font-medium text-white/85 ring-1 ring-white/10 backdrop-blur"
            >
                {{ temple.deity }}
            </span>
            <SaveButton
                class="absolute right-4 bottom-3 z-10"
                type="temple"
                :id="temple.id"
                :name="temple.name"
            />
        </div>
        <div class="flex flex-1 flex-col gap-2 p-5">
            <h3 class="text-lg leading-snug font-semibold">
                <Link
                    :href="href"
                    class="after:absolute after:inset-0 focus:outline-none"
                    >{{ temple.name }}</Link
                >
            </h3>
            <p
                v-if="temple.local_name"
                class="text-sm text-muted-foreground"
                lang="te"
            >
                {{ temple.local_name }}
            </p>
            <p
                v-if="temple.city"
                class="inline-flex items-center gap-1.5 text-sm text-muted-foreground"
            >
                <MapPin class="size-3.5 text-gold" aria-hidden="true" />
                {{ temple.city.name }}, {{ temple.city.state }}
            </p>
            <div
                class="mt-auto flex items-center justify-between gap-3 border-t border-border/70 pt-3"
            >
                <span
                    class="inline-flex items-center gap-1.5 text-xs"
                    :class="isStale ? 'text-warning' : 'text-muted-foreground'"
                >
                    <Clock3 class="size-3.5" aria-hidden="true" />
                    <template v-if="temple.last_checked_at">{{
                        t('Last checked :date', {
                            date: date(temple.last_checked_at),
                        })
                    }}</template>
                    <template v-else>{{ t('Not yet checked') }}</template>
                </span>
                <span
                    class="grid size-8 place-items-center rounded-full bg-primary/15 text-primary transition group-hover:bg-primary group-hover:text-primary-foreground"
                    aria-hidden="true"
                >
                    <ArrowUpRight class="size-4" />
                </span>
            </div>
        </div>
    </article>
</template>
