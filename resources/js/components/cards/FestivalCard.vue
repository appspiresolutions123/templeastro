<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, CalendarPlus, MapPinned } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import {
    calendar as festivalCalendar,
    show as festivalShow,
} from '@/routes/festivals';
import type { FestivalOccurrenceCard } from '@/types/domain';

const props = withDefaults(
    defineProps<{
        occurrence: FestivalOccurrenceCard;
        compact?: boolean;
        /** Offer an .ics download for upcoming dates. */
        withCalendar?: boolean;
        /** Today's civil date (YYYY-MM-DD) from the server, used with `withCalendar`. */
        today?: string | null;
    }>(),
    { compact: false, withCalendar: false, today: null },
);

const page = usePage();
const { t } = useTrans();
const { date } = useFormat();

const href = computed(() =>
    props.occurrence.festival
        ? festivalShow.url({
              locale: page.props.locale,
              year: props.occurrence.year,
              slug: props.occurrence.festival.slug,
          })
        : '#',
);
const calendarHref = computed(() => {
    const occurrence = props.occurrence;
    const isUpcoming =
        !props.today ||
        (occurrence.ends_on ?? occurrence.starts_on) >= props.today;

    return props.withCalendar && occurrence.festival && isUpcoming
        ? festivalCalendar.url({
              locale: page.props.locale,
              year: occurrence.year,
              slug: occurrence.festival.slug,
              occurrence: occurrence.id,
          })
        : null;
});
const accent = computed(() => props.occurrence.festival?.accent ?? '#FFC83D');
const day = computed(() =>
    date(props.occurrence.starts_on, { day: 'numeric' }),
);
const month = computed(() =>
    date(props.occurrence.starts_on, { month: 'short' }),
);
const range = computed(() =>
    props.occurrence.ends_on &&
    props.occurrence.ends_on !== props.occurrence.starts_on
        ? `${date(props.occurrence.starts_on, { day: 'numeric', month: 'short' })} – ${date(props.occurrence.ends_on)}`
        : date(props.occurrence.starts_on, {
              weekday: 'short',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }),
);
</script>

<template>
    <article
        class="group relative flex card-hover gap-4 overflow-hidden rounded-2xl border border-border bg-card p-4"
        :class="compact ? '' : 'sm:p-5'"
    >
        <div
            class="grid w-16 shrink-0 place-items-center self-start rounded-xl py-2.5 text-center ring-1 ring-white/10"
            :style="{
                background: `linear-gradient(160deg, ${accent}40, ${accent}12)`,
            }"
        >
            <span class="text-2xl leading-none font-bold">{{ day }}</span>
            <span
                class="mt-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                >{{ month }}</span
            >
        </div>
        <div class="min-w-0 flex-1">
            <h3 class="leading-snug font-semibold">
                <Link
                    :href="href"
                    class="after:absolute after:inset-0 focus:outline-none"
                    >{{ occurrence.festival?.name }}</Link
                >
            </h3>
            <p class="mt-0.5 text-sm text-muted-foreground">{{ range }}</p>
            <p
                v-if="!compact && occurrence.festival?.summary"
                class="mt-2 line-clamp-2 text-sm text-muted-foreground"
            >
                {{ occurrence.festival.summary }}
            </p>
            <div class="mt-2.5 flex flex-wrap gap-1.5">
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                >
                    <MapPinned class="size-3" aria-hidden="true" />
                    {{ t(occurrence.region) }}
                </span>
                <span
                    v-if="occurrence.convention"
                    class="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                >
                    {{ t(occurrence.convention) }}
                </span>
                <span
                    v-if="!occurrence.is_primary"
                    class="rounded-full bg-gold/12 px-2 py-0.5 text-[11px] font-semibold text-gold ring-1 ring-gold/30"
                    >{{ t('Regional variant') }}</span
                >
            </div>
            <a
                v-if="calendarHref"
                :href="calendarHref"
                download
                class="relative z-10 mt-3 inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border px-2.5 text-xs font-medium text-muted-foreground transition hover:border-primary/50 hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :aria-label="
                    t('Add :name to your calendar', {
                        name: occurrence.festival?.name ?? '',
                    })
                "
            >
                <CalendarPlus class="size-3.5" aria-hidden="true" />
                {{ t('Add to calendar') }}
            </a>
        </div>
        <ArrowUpRight
            class="size-4 shrink-0 text-muted-foreground transition group-hover:text-foreground"
            aria-hidden="true"
        />
    </article>
</template>
