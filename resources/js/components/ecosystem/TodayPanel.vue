<script setup lang="ts">
/*
 * Account dashboard "Today": Panchangam for the devotee's city and the festivals
 * this week. The next booking and family dates have their own dashboard cards.
 */
import { Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarHeart, Sun, Sunrise, Sunset } from '@lucide/vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { TodayPanel } from '@/types/ecosystem';

defineProps<{ today: TodayPanel }>();

const { t, locale } = useTrans();
const { date, longDate, clock } = useFormat();
const lp = (path = '') => localePath(locale.value, path);
</script>

<template>
    <section aria-labelledby="today-heading">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="today-heading" class="text-base font-semibold">
                {{ t('Today') }}
            </h2>
            <span class="text-sm text-muted-foreground">{{
                longDate(today.date)
            }}</span>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <Link
                v-if="today.panchangam"
                :href="today.panchangam.href"
                class="group card-hover rounded-2xl border border-gold/30 bg-gold/8 p-5 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            >
                <p
                    class="flex items-center gap-2 text-xs font-semibold tracking-wide text-gold uppercase"
                >
                    <Sun class="size-4" aria-hidden="true" />
                    {{
                        t('Panchangam · :city', {
                            city: today.panchangam.city.name,
                        })
                    }}
                </p>
                <template v-if="today.panchangam.available">
                    <p class="mt-2 font-semibold">
                        {{ t(today.panchangam.tithi ?? '') }}
                        <span class="text-muted-foreground">·</span>
                        {{ t(today.panchangam.nakshatra ?? '') }}
                    </p>
                    <p
                        class="mt-1 flex flex-wrap gap-3 text-sm text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1"
                            ><Sunrise class="size-3.5" aria-hidden="true" />
                            <span class="sr-only">{{ t('Sunrise') }}</span>
                            {{ clock(today.panchangam.sunrise) }}</span
                        >
                        <span class="inline-flex items-center gap-1"
                            ><Sunset class="size-3.5" aria-hidden="true" />
                            <span class="sr-only">{{ t('Sunset') }}</span>
                            {{ clock(today.panchangam.sunset) }}</span
                        >
                    </p>
                </template>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    {{ t('Today’s record is not published yet.') }}
                </p>
                <span
                    class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-primary"
                    >{{ t('Full Panchangam') }}
                    <ArrowRight
                        class="size-4 transition group-hover:translate-x-0.5"
                        aria-hidden="true"
                /></span>
            </Link>

            <div class="rounded-2xl border border-border bg-card p-5">
                <p
                    class="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    <CalendarHeart
                        class="size-4 text-gold"
                        aria-hidden="true"
                    />
                    {{ t('Festivals this week') }}
                </p>
                <ul v-if="today.festivals.length" class="mt-2 grid gap-1">
                    <li
                        v-for="festival in today.festivals"
                        :key="festival.href"
                    >
                        <Link
                            :href="festival.href"
                            class="-mx-2 flex min-h-9 items-center justify-between gap-3 rounded-lg px-2 text-sm transition hover:bg-muted hover:text-foreground"
                        >
                            <span class="truncate font-medium">{{
                                festival.name
                            }}</span>
                            <span class="shrink-0 text-muted-foreground">{{
                                date(festival.starts_on, {
                                    weekday: 'short',
                                    day: 'numeric',
                                    month: 'short',
                                })
                            }}</span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-muted-foreground">
                    {{ t('No major festival this week.') }}
                    <Link
                        :href="lp('/festivals')"
                        class="text-primary underline"
                        >{{ t('See the calendar') }}</Link
                    >
                </p>
            </div>
        </div>
    </section>
</template>
