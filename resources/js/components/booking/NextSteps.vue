<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';

/**
 * "What happens next" for the request → offer → pay flow. `current` is the zero-based step
 * the devotee is on; earlier steps show as done.
 */
const props = withDefaults(
    defineProps<{ current?: number; title?: string | null }>(),
    { current: 0, title: null },
);

const { t } = useTrans();

const steps = computed(() => [
    {
        title: t('Send your request'),
        body: t('Free — nothing is charged when you submit.'),
    },
    {
        title: t('We review and confirm the provider'),
        body: t('Our team reviews new requests within 24 staffed hours.'),
    },
    {
        title: t('You get one exact offer'),
        body: t(
            'Provider, time and itemised price. Accept it, or ask us to change something.',
        ),
    },
    {
        title: t('Pay securely and you are confirmed'),
        body: t(
            'Confirmed only after the payment is verified. We remind you before the day.',
        ),
    },
]);
</script>

<template>
    <section
        class="rounded-2xl border border-border bg-card p-5"
        :aria-label="title ?? t('What happens next')"
    >
        <h2 class="font-semibold">{{ title ?? t('What happens next') }}</h2>
        <ol class="mt-4 grid gap-4">
            <li
                v-for="(step, index) in steps"
                :key="step.title"
                class="relative flex gap-3"
                :aria-current="index === current ? 'step' : undefined"
            >
                <span
                    v-if="index < steps.length - 1"
                    class="absolute top-8 bottom-[-1rem] left-[0.9375rem] w-px bg-border"
                    aria-hidden="true"
                />
                <span
                    class="relative grid size-8 shrink-0 place-items-center rounded-full text-sm font-semibold ring-1"
                    :class="
                        index < current
                            ? 'bg-success/15 text-success ring-success/40'
                            : index === current
                              ? 'bg-primary text-primary-foreground ring-primary'
                              : 'bg-muted text-muted-foreground ring-border'
                    "
                    aria-hidden="true"
                >
                    <Check v-if="index < current" class="size-4" />
                    <template v-else>{{ index + 1 }}</template>
                </span>
                <span class="min-w-0 pt-1">
                    <span class="block text-sm font-medium">
                        {{ step.title }}
                        <span v-if="index < current" class="sr-only"
                            >({{ t('done') }})</span
                        >
                    </span>
                    <span class="block text-xs text-muted-foreground">{{
                        step.body
                    }}</span>
                </span>
            </li>
        </ol>
    </section>
</template>
