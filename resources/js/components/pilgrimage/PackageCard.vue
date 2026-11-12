<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarDays,
    HeartHandshake,
    MapPin,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { pilgrimageImage } from '@/lib/pilgrimage';
import { show as packageShow } from '@/routes/pilgrimages';
import type { PackageCard } from '@/types/pilgrimage';

const props = defineProps<{ pkg: PackageCard }>();

const { t, locale } = useTrans();
const { date } = useFormat();

const href = computed(() =>
    packageShow.url({ locale: locale.value, slug: props.pkg.slug }),
);
const image = computed(() =>
    pilgrimageImage(props.pkg.slug, props.pkg.image_url),
);
const templeLine = computed(() =>
    props.pkg.temples
        .slice(0, 3)
        .map((temple) => temple.name)
        .join(' · '),
);
</script>

<template>
    <article
        class="group relative flex card-hover flex-col overflow-hidden rounded-2xl border border-border bg-card"
    >
        <div class="relative aspect-[16/9] overflow-hidden">
            <img
                :src="image"
                alt=""
                loading="lazy"
                class="size-full object-cover transition duration-700 group-hover:scale-105"
            />
            <div
                class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent"
                aria-hidden="true"
            />
            <span
                class="absolute top-3 left-3 rounded-full bg-black/45 px-2.5 py-1 text-xs font-semibold text-white ring-1 ring-white/15 backdrop-blur"
                >{{ pkg.duration_label }}</span
            >
            <span
                v-if="pkg.elderly_friendly"
                class="absolute top-3 right-3 inline-flex items-center gap-1 rounded-full bg-emerald-500/85 px-2.5 py-1 text-[11px] font-semibold text-white"
            >
                <HeartHandshake class="size-3.5" aria-hidden="true" />
                {{ t('Elderly-friendly') }}
            </span>
            <p
                class="absolute right-3 bottom-3 left-3 line-clamp-1 text-xs text-white/85"
            >
                {{ templeLine }}
            </p>
        </div>
        <div class="flex flex-1 flex-col gap-3 p-5">
            <h3 class="text-base leading-snug font-semibold">
                <Link
                    :href="href"
                    class="after:absolute after:inset-0 focus-visible:outline-none"
                    >{{ pkg.title }}</Link
                >
            </h3>
            <p
                v-if="pkg.summary"
                class="line-clamp-2 text-sm text-muted-foreground"
            >
                {{ pkg.summary }}
            </p>
            <ul class="grid gap-1.5 text-sm text-muted-foreground">
                <li
                    v-if="pkg.departure_cities.length"
                    class="flex items-center gap-2"
                >
                    <MapPin
                        class="size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    {{
                        t('From :cities', {
                            cities: pkg.departure_cities.join(', '),
                        })
                    }}
                </li>
                <li class="flex items-center gap-2">
                    <CalendarDays
                        class="size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    <template v-if="pkg.next_departure">
                        {{
                            t('Next departure :date', {
                                date: date(pkg.next_departure),
                            })
                        }}
                    </template>
                    <template v-else>{{ t('New dates coming soon') }}</template>
                </li>
                <li v-if="pkg.next_departure" class="flex items-center gap-2">
                    <Users
                        class="size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    {{
                        t(':count seats across :departures departures', {
                            count: pkg.seats_left,
                            departures: pkg.open_departures,
                        })
                    }}
                </li>
            </ul>
            <div
                class="mt-auto flex items-end justify-between gap-3 border-t border-border/70 pt-3"
            >
                <div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('From, per adult') }}
                    </p>
                    <p class="text-lg font-bold text-gold">
                        {{ pkg.price_from }}
                    </p>
                </div>
                <p
                    v-if="pkg.operator"
                    class="flex items-center gap-1 text-right text-xs text-muted-foreground"
                >
                    <BadgeCheck
                        v-if="pkg.operator.verified"
                        class="size-4 shrink-0 text-emerald-400"
                        :aria-label="t('Verified operator')"
                    />
                    {{ pkg.operator.name }}
                </p>
            </div>
        </div>
    </article>
</template>
