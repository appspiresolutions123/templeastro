<script setup lang="ts">
/*
 * Ecosystem links on a temple page: festivals celebrated there, priests serving
 * the city and library reading about the deity.
 */
import RelatedSection from '@/components/ecosystem/RelatedSection.vue';
import { useTrans } from '@/composables/useTrans';
import type { TempleCrossLinks } from '@/types/ecosystem';

defineProps<{
    related: TempleCrossLinks;
    templeName: string;
    deity: string | null;
    cityName: string | null;
}>();

const { t } = useTrans();
</script>

<template>
    <div class="grid gap-10">
        <RelatedSection
            id="temple-festivals"
            kind="festivals"
            :items="related.festivals"
            :suggested="related.festivals_suggested"
            :title="t('Festivals celebrated here')"
            :description="
                related.festivals_suggested
                    ? t(
                          'Festivals of :deity. Confirm temple-specific celebrations with the temple.',
                          { deity: deity ?? '' },
                      )
                    : t(
                          'Festivals editors linked to :temple. Confirm timings with the temple.',
                          { temple: templeName },
                      )
            "
        />
        <RelatedSection
            id="temple-priests"
            kind="providers"
            :items="related.priests"
            :title="
                t('Verified priests serving :city', { city: cityName ?? '' })
            "
            :description="
                t(
                    'Independent priests you can book through Temple Astro for home or online poojas. They do not represent this temple.',
                )
            "
        />
        <RelatedSection
            id="temple-reading"
            kind="articles"
            :items="related.articles"
            :suggested="related.articles_suggested"
            :title="t('Read in the Dharma library')"
        />
    </div>
</template>
