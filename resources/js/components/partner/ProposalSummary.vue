<script setup lang="ts">
/*
 * Read-only list of the values a partner proposed in a submission.
 */
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PartnerOption } from '@/types/partner';

const props = withDefaults(
    defineProps<{
        data: Record<string, unknown>;
        cities?: PartnerOption<number>[];
        categories?: PartnerOption<number>[];
        modes?: PartnerOption[];
    }>(),
    { cities: () => [], categories: () => [], modes: () => [] },
);

const { t } = useTrans();
const { money } = useFormat();

const labels = computed<Record<string, string>>(() => ({
    name: t('Name'),
    headline: t('Headline'),
    bio: t('Bio'),
    languages: t('Languages'),
    specializations: t('Specializations'),
    traditions: t('Traditions'),
    experience_years: t('Years of experience'),
    service_city_ids: t('Service cities'),
    delivery_modes: t('Delivery modes'),
    photo_path: t('Photo'),
    image_path: t('Image'),
    title: t('Title'),
    summary: t('Summary'),
    description: t('Description'),
    steps: t('Steps'),
    preparation: t('Preparation'),
    inclusions: t('Inclusions'),
    exclusions: t('Exclusions'),
    materials: t('Materials'),
    deliverables: t('Deliverables'),
    limitations: t('Limitations'),
    tradition: t('Tradition'),
    duration_minutes: t('Duration (minutes)'),
    lead_time_hours: t('Notice needed (hours)'),
    pricing_type: t('Pricing'),
    price_minor: t('Price'),
    price_note: t('Quote note'),
    service_category_id: t('Category'),
    temple_ids: t('Temples visited'),
    departure_city_ids: t('Departure cities'),
    duration_days: t('Days'),
    duration_nights: t('Nights'),
    itinerary: t('Itinerary'),
    transport_mode: t('Travel by'),
    stay_category: t('Stay'),
    group_size_min: t('Minimum group'),
    group_size_max: t('Maximum group'),
    elderly_friendly: t('Elderly-friendly'),
    accessibility_notes: t('Accessibility notes'),
    cover_image_path: t('Cover image'),
    price_adult_minor: t('Price per adult'),
    price_child_minor: t('Price per child'),
    cancellation_terms: t('Cancellation terms'),
}));

const format = (key: string, value: unknown): string => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (key === 'temple_ids' && Array.isArray(value)) {
        return t(':count temples', { count: value.length });
    }

    if (key === 'elderly_friendly') {
        return value ? t('Yes') : t('No');
    }

    if (
        key === 'price_minor' ||
        key === 'price_adult_minor' ||
        key === 'price_child_minor'
    ) {
        return money(Number(value));
    }

    if (key === 'pricing_type') {
        return value === 'quote' ? t('Quote after review') : t('Fixed price');
    }

    if (key === 'service_city_ids' && Array.isArray(value)) {
        return (
            value
                .map(
                    (id) =>
                        props.cities.find((city) => city.value === Number(id))
                            ?.label ?? String(id),
                )
                .join(', ') || '—'
        );
    }

    if (key === 'delivery_modes' && Array.isArray(value)) {
        return value
            .map(
                (mode) =>
                    props.modes.find((option) => option.value === mode)
                        ?.label ?? String(mode),
            )
            .join(', ');
    }

    if (key === 'service_category_id') {
        return (
            props.categories.find((option) => option.value === Number(value))
                ?.label ?? String(value)
        );
    }

    if (Array.isArray(value)) {
        return (
            value
                .map((item) =>
                    item !== null && typeof item === 'object'
                        ? String((item as { title?: unknown }).title ?? '')
                        : String(item),
                )
                .join(' · ') || '—'
        );
    }

    if (
        key === 'photo_path' ||
        key === 'image_path' ||
        key === 'cover_image_path'
    ) {
        return t('New image');
    }

    return String(value);
};

const rows = computed(() => {
    const out: { key: string; label: string; value: string }[] = [];

    for (const [key, value] of Object.entries(props.data)) {
        if (key === 'translations') {
            const te = (value as Record<string, Record<string, unknown>>)?.te;

            for (const [field, text] of Object.entries(te ?? {})) {
                if (field !== 'approved') {
                    out.push({
                        key: `te_${field}`,
                        label: t(':field (Telugu)', {
                            field: labels.value[field] ?? field,
                        }),
                        value: format(field, text),
                    });
                }
            }

            continue;
        }

        out.push({
            key,
            label: labels.value[key] ?? key,
            value: format(key, value),
        });
    }

    return out;
});

const imagePath = computed(() => {
    const path =
        props.data.photo_path ??
        props.data.image_path ??
        props.data.cover_image_path;

    return typeof path === 'string' && path ? `/${path}` : null;
});
</script>

<template>
    <div class="grid gap-3">
        <img
            v-if="imagePath"
            :src="imagePath"
            alt=""
            class="h-24 w-36 rounded-lg object-cover ring-1 ring-border"
        />
        <dl
            class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[minmax(8rem,auto)_1fr]"
        >
            <template v-for="row in rows" :key="row.key">
                <dt class="font-medium text-muted-foreground">
                    {{ row.label }}
                </dt>
                <dd class="min-w-0 break-words whitespace-pre-line">
                    {{ row.value }}
                </dd>
            </template>
        </dl>
    </div>
</template>
