<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CloudCheck, Hourglass } from '@lucide/vue';
import { computed } from 'vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import Stepper from '@/components/site/Stepper.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { DraftMeta, WizardService } from '@/types/services';

const props = defineProps<{
    service: WizardService;
    draftMeta: DraftMeta;
    step: number;
}>();

const page = usePage();
const { t } = useTrans();
const { dateTime, zoneLabel } = useFormat();

const steps = computed(() => [
    t('Details'),
    t('Schedule'),
    t('Review'),
    t('Offer & payment'),
]);
const signedIn = computed(() => !!page.props.auth?.user);
</script>

<template>
    <section class="relative overflow-hidden border-b border-border/60">
        <div
            class="pointer-events-none absolute inset-0 opacity-70 bg-aurora"
            aria-hidden="true"
        />
        <div class="relative container-page flex flex-col gap-5 py-6 sm:py-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <Link
                        :href="service.detail_url"
                        class="mb-2 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft class="size-4" aria-hidden="true" />
                        {{ t('Back to offer') }}
                    </Link>
                    <p
                        class="text-xs font-semibold tracking-[0.18em] text-gold uppercase"
                    >
                        {{
                            service.domain === 'pooja'
                                ? t('Request a pooja')
                                : t('Request an appointment')
                        }}
                    </p>
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        {{ service.title }}
                    </h1>
                </div>
            </div>
            <div class="flex flex-col gap-2">
                <Stepper :steps="steps" :current="step" />
                <p class="text-sm font-medium sm:hidden">
                    {{
                        t('Step :n of :total · :label', {
                            n: step + 1,
                            total: steps.length,
                            label: steps[step],
                        })
                    }}
                </p>
            </div>
            <p
                class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
                aria-live="polite"
            >
                <span
                    v-if="draftMeta.saved_at"
                    class="inline-flex items-center gap-1.5"
                >
                    <CloudCheck
                        class="size-3.5 text-success"
                        aria-hidden="true"
                    />
                    {{
                        t('Draft saved securely on our server at :time :zone', {
                            time: dateTime(draftMeta.saved_at),
                            zone: zoneLabel(),
                        })
                    }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <Hourglass class="size-3.5" aria-hidden="true" />
                    {{
                        t(
                            'Drafts are deleted after :hours hours without changes. Nothing is stored on this device.',
                            { hours: draftMeta.ttl_hours },
                        )
                    }}
                </span>
                <span v-if="!signedIn">{{
                    t('You can fill this in now and sign in before submitting.')
                }}</span>
            </p>
            <InfoCallout
                v-if="draftMeta.expired"
                tone="warning"
                :title="t('Your earlier draft expired')"
            >
                {{
                    t(
                        'For your privacy, unsubmitted details are deleted after :hours hours without changes. Please enter them again.',
                        { hours: draftMeta.ttl_hours },
                    )
                }}
            </InfoCallout>
        </div>
    </section>
</template>
