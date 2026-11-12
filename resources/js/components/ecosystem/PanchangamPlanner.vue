<script setup lang="ts">
/*
 * From the day's Panchangam to action: traditional "auspicious for" associations
 * linked to poojas, and an astrologer for a personal muhurtham.
 */
import { Link, usePage } from '@inertiajs/vue3';
import { Flower2, MoonStar } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';
import { localePath, serviceUrl } from '@/lib/links';
import type { ServiceCard } from '@/types/domain';
import type { PanchangamSuggestion } from '@/types/ecosystem';

defineProps<{
    suggestions: PanchangamSuggestion[];
    muhurthamServices: ServiceCard[];
}>();

const page = usePage();
const { t, locale } = useTrans();
</script>

<template>
    <section
        v-if="suggestions.length || muhurthamServices.length"
        aria-labelledby="planner-heading"
        class="rounded-2xl border border-border bg-card p-5 sm:p-6"
    >
        <h2
            id="planner-heading"
            class="flex items-center gap-2 text-xl font-bold"
        >
            <Flower2 class="size-5 text-gold" aria-hidden="true" />
            {{ t('Traditionally auspicious for') }}
        </h2>
        <p class="mt-1 text-sm text-muted-foreground">
            {{
                t(
                    'General customs for this tithi and weekday — not a personal muhurtham. Family and regional practice may differ.',
                )
            }}
        </p>

        <ul v-if="suggestions.length" class="mt-4 grid gap-3">
            <li
                v-for="item in suggestions"
                :key="item.reason"
                class="rounded-xl border border-border/70 bg-background/40 p-4"
            >
                <p class="text-sm font-medium">{{ item.reason }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <Link
                        v-for="service in item.services"
                        :key="service.id"
                        :href="serviceUrl(page.props.locale, service)"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-primary/12 px-3 text-sm font-medium text-foreground ring-1 ring-primary/25 transition hover:bg-primary/20"
                    >
                        {{ service.title }}
                        <span class="text-xs text-muted-foreground"
                            >· {{ service.price_label }}</span
                        >
                    </Link>
                </div>
            </li>
        </ul>

        <div
            class="mt-4 flex flex-col gap-3 rounded-xl border border-gold/30 bg-gold/8 p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-start gap-3">
                <MoonStar
                    class="mt-0.5 size-5 shrink-0 text-gold"
                    aria-hidden="true"
                />
                <div>
                    <p class="font-semibold">
                        {{ t('Need a muhurtham for your family event?') }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            t(
                                'A verified astrologer can choose a time using the birth details of the people involved.',
                            )
                        }}
                    </p>
                </div>
            </div>
            <Link
                :href="
                    muhurthamServices.length
                        ? serviceUrl(page.props.locale, muhurthamServices[0])
                        : localePath(locale, '/astrology')
                "
                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground"
                >{{ t('Get a muhurtham from an astrologer') }}</Link
            >
        </div>
    </section>
</template>
