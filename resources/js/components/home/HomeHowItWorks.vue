<script setup lang="ts">
import type { HomeSection } from '@/types/home';
import {
    CalendarCheck2,
    ClipboardList,
    CreditCard,
    Sparkles,
} from '@lucide/vue';
import { computed } from 'vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { useTrans } from '@/composables/useTrans';

defineProps<{ content?: HomeSection | null }>();

const { t } = useTrans();

const steps = computed(() => [
    {
        icon: ClipboardList,
        title: t('Send a request'),
        text: t(
            'Choose a service, share only the details it needs and a preferred time.',
        ),
        when: t('2 minutes'),
    },
    {
        icon: Sparkles,
        title: t('Receive an exact offer'),
        text: t('We confirm a verified provider, the time and every fee.'),
        when: t('Within 24 staffed hours'),
    },
    {
        icon: CreditCard,
        title: t('Accept and pay securely'),
        text: t(
            'Hosted payment. Your booking confirms only after the gateway verifies it.',
        ),
        when: t('When you are ready'),
    },
    {
        icon: CalendarCheck2,
        title: t('Prepare and attend'),
        text: t(
            'Checklist, receipt, reschedule and support — all in your account.',
        ),
        when: t('On the day'),
    },
]);
</script>

<template>
    <section
        class="relative overflow-hidden border-y border-border/60 bg-surface py-16 sm:py-24"
        aria-labelledby="how-title"
    >
        <div class="container-page">
            <SectionHeading
                v-reveal
                center
                :eyebrow="t(content?.eyebrow ?? 'How booking works')"
                :title="
                    t(
                        content?.title ??
                            'Four calm steps from request to ritual',
                    )
                "
            />
            <ol class="relative mt-14 grid gap-8 lg:grid-cols-4">
                <div
                    class="absolute top-8 right-[12%] left-[12%] hidden h-0.5 overflow-hidden rounded-full bg-border lg:block"
                    aria-hidden="true"
                >
                    <div
                        v-reveal
                        class="h-full w-full origin-left bg-gradient-to-r from-gold via-vermilion to-primary [transition-duration:1600ms!important] [&:not(.is-revealed)]:scale-x-0"
                    />
                </div>
                <li
                    v-for="(step, i) in steps"
                    :key="step.title"
                    v-reveal="i * 150"
                    class="relative flex flex-col items-center text-center"
                >
                    <span
                        class="relative grid size-16 place-items-center rounded-2xl bg-card text-gold shadow-lg ring-1 ring-border"
                    >
                        <component
                            :is="step.icon"
                            class="size-7"
                            aria-hidden="true"
                        />
                        <span
                            class="absolute -top-2 -right-2 grid size-6 place-items-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                            >{{ i + 1 }}</span
                        >
                    </span>
                    <h3 class="mt-5 text-lg font-semibold">{{ step.title }}</h3>
                    <p class="mt-1 max-w-xs text-sm text-muted-foreground">
                        {{ step.text }}
                    </p>
                    <p
                        class="mt-3 rounded-full bg-gold/10 px-3 py-1 text-xs font-semibold text-gold ring-1 ring-gold/25"
                    >
                        {{ step.when }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
