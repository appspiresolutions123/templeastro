<script setup lang="ts">
import { computed } from 'vue';
import HomeConsult from '@/components/home/HomeConsult.vue';
import HomeDaily from '@/components/home/HomeDaily.vue';
import HomeDomains from '@/components/home/HomeDomains.vue';
import HomeFamily from '@/components/home/HomeFamily.vue';
import HomeFaqCta from '@/components/home/HomeFaqCta.vue';
import HomeHero from '@/components/home/HomeHero.vue';
import HomeHowItWorks from '@/components/home/HomeHowItWorks.vue';
import HomeMarquee from '@/components/home/HomeMarquee.vue';
import HomeMoments from '@/components/home/HomeMoments.vue';
import HomePartners from '@/components/home/HomePartners.vue';
import HomePilgrimage from '@/components/home/HomePilgrimage.vue';
import HomePoojas from '@/components/home/HomePoojas.vue';
import HomeReviews from '@/components/home/HomeReviews.vue';
import HomeTemplesLibrary from '@/components/home/HomeTemplesLibrary.vue';
import HomeTrust from '@/components/home/HomeTrust.vue';
import HomeVastu from '@/components/home/HomeVastu.vue';
import SeoHead from '@/components/public/SeoHead';
import type {
    ArticleCard as ArticleCardType,
    CitySummary,
    FestivalOccurrenceCard,
    ServiceCard as ServiceCardType,
    TempleCard as TempleCardType,
} from '@/types/domain';
import type { PublicReview } from '@/types/engagement';
import type { HomeAstrologer, HomeSection, HomeStats } from '@/types/home';
import type { PackageCard } from '@/types/pilgrimage';
import type { HelpCard, HomePanchangam, SeoMeta } from '@/types/public';

const props = defineProps<{
    sections: HomeSection[];
    seo: SeoMeta;
    hero: {
        eyebrow: string | null;
        title: string | null;
        subtitle: string | null;
    };
    selectedCity: CitySummary | null;
    serviceZones: CitySummary[];
    panchangam: HomePanchangam;
    festivals: FestivalOccurrenceCard[];
    services: ServiceCardType[];
    temples: TempleCardType[];
    articles: ArticleCardType[];
    help: HelpCard[];
    astrologers: HomeAstrologer[];
    astrologyServices: ServiceCardType[];
    poojaServices: ServiceCardType[];
    vastuServices: ServiceCardType[];
    marquee: string[];
    stats: HomeStats;
    pilgrimagePackages: PackageCard[];
    reviews: PublicReview[];
}>();

/** Managed order and visibility (Admin → Homepage); unknown or hidden sections are skipped. */
const visible = computed(() =>
    props.sections.filter((section) => section.visible),
);
</script>

<template>
    <SeoHead :seo="seo" />

    <template v-for="section in visible" :key="section.key">
        <HomeHero
            v-if="section.key === 'hero'"
            :hero="hero"
            :astrologers="astrologers"
            :stats="stats"
            :panchangam="panchangam"
            :content="section"
        />
        <HomeMarquee
            v-else-if="section.key === 'marquee' && marquee.length"
            :items="marquee"
        />
        <HomeDomains v-else-if="section.key === 'domains'" :content="section" />
        <HomeConsult
            v-else-if="section.key === 'consult' && astrologers.length"
            :astrologers="astrologers"
            :services="astrologyServices"
            :content="section"
        />
        <HomePoojas
            v-else-if="section.key === 'poojas' && poojaServices.length"
            :services="poojaServices"
            :content="section"
        />
        <HomePilgrimage
            v-else-if="
                section.key === 'pilgrimage' && pilgrimagePackages.length
            "
            :packages="pilgrimagePackages"
            :content="section"
        />
        <HomeMoments v-else-if="section.key === 'moments'" :content="section" />
        <HomeReviews
            v-else-if="section.key === 'reviews' && reviews.length >= 3"
            :reviews="reviews"
            :content="section"
        />
        <HomeFamily v-else-if="section.key === 'family'" :content="section" />
        <HomePartners
            v-else-if="section.key === 'partners'"
            :content="section"
        />
        <HomeVastu
            v-else-if="section.key === 'vastu'"
            :services="vastuServices"
            :content="section"
        />
        <HomeDaily
            v-else-if="section.key === 'daily'"
            :panchangam="panchangam"
            :festivals="festivals"
            :content="section"
        />
        <HomeHowItWorks v-else-if="section.key === 'how'" :content="section" />
        <HomeTemplesLibrary
            v-else-if="section.key === 'temples' || section.key === 'library'"
            :temples="temples"
            :articles="articles"
            :part="section.key"
            :content="section"
        />
        <HomeTrust
            v-else-if="section.key === 'trust'"
            :stats="stats"
            :content="section"
        />
        <HomeFaqCta
            v-else-if="section.key === 'faq' || section.key === 'cta'"
            :help="help"
            :part="section.key"
            :content="section"
        />
    </template>
</template>
