<script setup lang="ts">
/*
 * One "Related" row of cards on a public page. `suggested` marks automatic
 * suggestions (same deity, tag or city) so they are never mistaken for curated links.
 */
import { Sparkles } from '@lucide/vue';
import ArticleCard from '@/components/cards/ArticleCard.vue';
import FestivalCard from '@/components/cards/FestivalCard.vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import ServiceCard from '@/components/cards/ServiceCard.vue';
import TempleCard from '@/components/cards/TempleCard.vue';
import { useTrans } from '@/composables/useTrans';
import type {
    ArticleCard as ArticleCardType,
    FestivalOccurrenceCard,
    ProviderCard as ProviderCardType,
    ServiceCard as ServiceCardType,
    TempleCard as TempleCardType,
} from '@/types/domain';

type Item =
    | ArticleCardType
    | FestivalOccurrenceCard
    | ProviderCardType
    | ServiceCardType
    | TempleCardType;

withDefaults(
    defineProps<{
        id: string;
        title: string;
        kind: 'articles' | 'festivals' | 'providers' | 'services' | 'temples';
        items: Item[];
        description?: string | null;
        suggested?: boolean;
        itemLabel?: string | null;
    }>(),
    { description: null, suggested: false, itemLabel: null },
);

const { t } = useTrans();
</script>

<template>
    <section v-if="items.length" :aria-labelledby="`${id}-heading`">
        <div class="flex flex-wrap items-center gap-2">
            <h2 :id="`${id}-heading`" class="text-xl font-bold">
                {{ title }}
            </h2>
            <span
                v-if="suggested"
                class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                :title="
                    t(
                        'Suggested automatically by deity, topic or city. Editors have not curated these yet.',
                    )
                "
            >
                <Sparkles class="size-3" aria-hidden="true" />
                {{ t('Suggested') }}
            </span>
        </div>
        <p v-if="description" class="mt-1 text-sm text-muted-foreground">
            {{ description }}
        </p>
        <slot name="actions" />
        <div
            class="mt-4 grid gap-4"
            :class="
                kind === 'festivals'
                    ? 'md:grid-cols-2'
                    : 'sm:grid-cols-2 xl:grid-cols-3'
            "
        >
            <div
                v-for="item in items"
                :key="item.id"
                :class="itemLabel ? 'grid gap-2' : 'contents'"
            >
                <span
                    v-if="itemLabel"
                    class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >{{ itemLabel }}</span
                >
                <ArticleCard
                    v-if="kind === 'articles'"
                    :article="item as ArticleCardType"
                />
                <FestivalCard
                    v-else-if="kind === 'festivals'"
                    :occurrence="item as FestivalOccurrenceCard"
                    compact
                />
                <ProviderCard
                    v-else-if="kind === 'providers'"
                    :provider="item as ProviderCardType"
                />
                <ServiceCard
                    v-else-if="kind === 'services'"
                    :service="item as ServiceCardType"
                />
                <TempleCard v-else :temple="item as TempleCardType" />
            </div>
        </div>
    </section>
</template>
