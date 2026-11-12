<script setup lang="ts">
import InfoCallout from '@/components/site/InfoCallout.vue';
import { useTrans } from '@/composables/useTrans';

/*
 * Pilgrimage packages never sell darshan or seva tickets: shown on every package page,
 * the request form and the devotee's trip.
 */
withDefaults(defineProps<{ compact?: boolean; text?: string | null }>(), {
    compact: false,
    text: null,
});

const { t } = useTrans();
</script>

<template>
    <InfoCallout
        tone="gold"
        :title="t('Darshan and seva tickets are not included')"
        data-testid="darshan-notice"
    >
        <p>
            {{
                text ??
                t(
                    'Book darshan, seva and accommodation tickets on the temple’s official channel. The tour operator only assists with travel, stay and queues; Temple Astro and the operator do not sell temple tickets.',
                )
            }}
        </p>
        <p v-if="!compact" class="mt-1">
            {{
                t(
                    'Tip: book your darshan slot first, then request the departure that matches it.',
                )
            }}
        </p>
    </InfoCallout>
</template>
