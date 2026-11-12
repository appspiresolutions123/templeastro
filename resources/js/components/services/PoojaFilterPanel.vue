<script setup lang="ts">
import { MapPin } from '@lucide/vue';
import { computed } from 'vue';
import FilterDrawer from '@/components/public/FilterDrawer.vue';
import FilterOptions from '@/components/public/FilterOptions.vue';
import {
    ALL_CITIES,
    poojaOptionLabels,
} from '@/components/services/poojaFilters';
import type { PoojaFilterControls } from '@/components/services/poojaFilters';
import { useTrans } from '@/composables/useTrans';
import type { CitySummary } from '@/types/domain';
import type { PoojaFacets } from '@/types/services';

const props = defineProps<{
    controls: PoojaFilterControls;
    facets: PoojaFacets;
    coverageCity: CitySummary | null;
    total: number;
    showCategory?: boolean;
    idPrefix: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const { t } = useTrans();
const labels = computed(() => poojaOptionLabels(t));
const state = computed(() => props.controls.state);

const categoryOptions = computed(() => [
    { value: null, label: t('All categories') },
    ...props.facets.categories
        .filter((c) => c.services_count > 0)
        .map((c) => ({
            value: c.slug,
            label: c.name,
            count: c.services_count,
        })),
]);

const modeOptions = computed(() => [
    { value: null, label: t('Any mode') },
    ...Object.entries(labels.value.mode).map(([value, label]) => ({
        value,
        label,
    })),
]);

const languageOptions = computed(() => [
    { value: null, label: t('Any language') },
    ...props.facets.languages.map((l) => ({ value: l, label: t(l) })),
]);

const traditionOptions = computed(() => [
    { value: null, label: t('Any tradition') },
    ...props.facets.traditions.map((value) => ({ value, label: t(value) })),
]);

const durationOptions = computed(() => [
    { value: null, label: t('Any length') },
    ...Object.entries(labels.value.duration).map(([value, label]) => ({
        value,
        label,
    })),
]);

const budgetOptions = computed(() => [
    { value: null, label: t('Any price') },
    ...Object.entries(labels.value.budget).map(([value, label]) => ({
        value,
        label,
    })),
]);

const cityOptions = computed(() => {
    const cities = [...props.facets.cities];

    if (
        props.coverageCity &&
        !cities.some((c) => c.slug === props.coverageCity?.slug)
    ) {
        cities.push({
            slug: props.coverageCity.slug,
            name: props.coverageCity.name,
            is_service_zone: props.coverageCity.is_service_zone,
        });
    }

    return cities.map((city) => ({
        value: city.slug,
        label: city.is_service_zone
            ? city.name
            : t(':city (online only)', { city: city.name }),
    }));
});

const resultLabel = computed(() =>
    props.total === 1
        ? t('Show 1 pooja')
        : t('Show :count poojas', { count: props.total }),
);

function onCityChange(event: Event) {
    props.controls.set('city', (event.target as HTMLSelectElement).value);
}
</script>

<template>
    <FilterDrawer
        :id="`${idPrefix}-filters`"
        v-model:open="open"
        :result-label="resultLabel"
        :active-count="controls.activeCount.value"
        @clear="controls.clearAll()"
    >
        <div class="flex flex-col gap-2">
            <label
                :for="`${idPrefix}-city`"
                class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                >{{ t('Bookable in') }}</label
            >
            <div class="relative">
                <MapPin
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-gold"
                    aria-hidden="true"
                />
                <select
                    :id="`${idPrefix}-city`"
                    :value="state.city ?? ALL_CITIES"
                    class="h-11 w-full rounded-xl border border-border bg-background/60 pr-3 pl-9 text-sm text-foreground transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none [&>option]:bg-card"
                    @change="onCityChange"
                >
                    <option :value="ALL_CITIES">
                        {{ t('All cities') }}
                    </option>
                    <option
                        v-for="option in cityOptions"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <p class="text-xs text-muted-foreground">
                {{
                    t(
                        'Home poojas only show where we have verified priests. Online poojas show everywhere.',
                    )
                }}
            </p>
        </div>
        <FilterOptions
            v-if="showCategory"
            :label="t('Category')"
            :options="categoryOptions"
            :model-value="state.category"
            @update:model-value="controls.set('category', $event)"
        />
        <FilterOptions
            :label="t('Mode')"
            :options="modeOptions"
            :model-value="state.mode"
            @update:model-value="controls.set('mode', $event)"
        />
        <FilterOptions
            :label="t('Price')"
            :options="budgetOptions"
            :model-value="state.budget"
            @update:model-value="controls.set('budget', $event)"
        />
        <FilterOptions
            :label="t('Duration')"
            :options="durationOptions"
            :model-value="state.duration"
            @update:model-value="controls.set('duration', $event)"
        />
        <FilterOptions
            v-if="facets.languages.length"
            :label="t('Ritual language')"
            :options="languageOptions"
            :model-value="state.language"
            @update:model-value="controls.set('language', $event)"
        />
        <FilterOptions
            v-if="facets.traditions.length"
            :label="t('Tradition')"
            :options="traditionOptions"
            :model-value="state.tradition"
            @update:model-value="controls.set('tradition', $event)"
        />
    </FilterDrawer>
</template>
