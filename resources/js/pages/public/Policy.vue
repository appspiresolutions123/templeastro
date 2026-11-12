<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileText, Languages } from '@lucide/vue';
import Prose from '@/components/public/Prose.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { show as policyShow } from '@/routes/policies';
import type { SeoMeta } from '@/types/public';

defineProps<{
    seo: SeoMeta;
    policy: {
        slug: string;
        title: string;
        summary: string | null;
        version: number;
        effective_at: string | null;
        approved_at: string | null;
        html: string;
        tiers: {
            hours_before: number;
            refund_percent: number;
            label?: string;
        }[];
        is_fallback: boolean;
    };
    policies: { slug: string; title: string }[];
}>();

const { t, locale } = useTrans();
const { date } = useFormat();
const lp = (path = '') => localePath(locale.value, path);

const tierWindow = (tiers: { hours_before: number }[], index: number) => {
    const current = tiers[index];
    const previous = tiers[index - 1];

    if (index === 0) {
        return t(':hours hours or more before the start', {
            hours: current.hours_before,
        });
    }

    if (current.hours_before === 0) {
        return t('Less than :hours hours before the start', {
            hours: previous.hours_before,
        });
    }

    return t('Between :from and :to hours before the start', {
        from: current.hours_before,
        to: previous.hours_before,
    });
};
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="t('Policy')"
        :title="policy.title"
        :subtitle="policy.summary ?? ''"
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Policies') },
            { label: policy.title },
        ]"
    >
        <template #meta>
            <dl class="mt-5 flex flex-wrap gap-2 text-sm">
                <div
                    class="rounded-full border border-border bg-card/60 px-3 py-1"
                >
                    <dt class="inline text-muted-foreground">
                        {{ t('Version') }}:
                    </dt>
                    <dd class="inline font-semibold">{{ policy.version }}</dd>
                </div>
                <div
                    v-if="policy.effective_at"
                    class="rounded-full border border-border bg-card/60 px-3 py-1"
                >
                    <dt class="inline text-muted-foreground">
                        {{ t('Effective from') }}:
                    </dt>
                    <dd class="inline font-semibold">
                        {{ date(policy.effective_at) }}
                    </dd>
                </div>
            </dl>
        </template>
    </PageHeader>

    <div class="container-page grid gap-10 py-10 lg:grid-cols-[14rem_1fr]">
        <nav
            :aria-label="t('Policies')"
            class="lg:sticky lg:top-32 lg:self-start"
        >
            <ul class="scrollbar-none flex gap-2 overflow-x-auto lg:flex-col">
                <li v-for="item in policies" :key="item.slug" class="shrink-0">
                    <Link
                        :href="policyShow.url({ locale, slug: item.slug })"
                        class="flex min-h-10 items-center gap-2 rounded-xl px-3 text-sm font-medium transition"
                        :class="
                            item.slug === policy.slug
                                ? 'bg-primary/12 text-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        :aria-current="
                            item.slug === policy.slug ? 'page' : undefined
                        "
                    >
                        <FileText class="size-4" aria-hidden="true" />
                        {{ item.title }}
                    </Link>
                </li>
            </ul>
        </nav>

        <article class="max-w-3xl">
            <InfoCallout
                v-if="policy.is_fallback && locale !== 'en'"
                tone="warning"
                :title="t('Shown in English')"
                class="mb-6"
            >
                <span class="inline-flex items-center gap-1.5"
                    ><Languages class="size-4" aria-hidden="true" />
                    {{
                        t(
                            'A reviewed Telugu version of this policy is not yet available. The English text is the binding version.',
                        )
                    }}</span
                >
            </InfoCallout>

            <section
                v-if="policy.tiers.length"
                class="mb-8 overflow-hidden rounded-2xl border border-border bg-card"
                aria-labelledby="tiers-heading"
            >
                <h2
                    id="tiers-heading"
                    class="border-b border-border px-5 py-4 font-semibold"
                >
                    {{ t('Cancellation tiers at a glance') }}
                </h2>
                <table class="w-full text-sm">
                    <caption class="sr-only">
                        {{
                            t('Refund percentage by how early you cancel')
                        }}
                    </caption>
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">
                                {{ t('When you cancel') }}
                            </th>
                            <th
                                scope="col"
                                class="px-5 py-3 text-right font-medium"
                            >
                                {{ t('Refund') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(tier, index) in policy.tiers"
                            :key="tier.hours_before"
                            class="border-t border-border"
                        >
                            <td class="px-5 py-3">
                                {{ tierWindow(policy.tiers, index) }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 font-semibold"
                                    :class="
                                        tier.refund_percent === 100
                                            ? 'bg-success/12 text-success'
                                            : tier.refund_percent > 0
                                              ? 'bg-warning/12 text-warning'
                                              : 'bg-vermilion/12 text-vermilion'
                                    "
                                    >{{ tier.refund_percent }}%</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    class="border-t border-border px-5 py-3 text-xs text-muted-foreground"
                >
                    {{
                        t(
                            'If the provider cancels or does not attend, you are always offered a full refund.',
                        )
                    }}
                </p>
            </section>

            <Prose :html="policy.html" />

            <p
                class="mt-10 border-t border-border pt-6 text-sm text-muted-foreground"
            >
                {{ t('Questions about this policy?') }}
                <Link
                    :href="lp('/contact')"
                    class="font-medium text-foreground underline"
                    >{{ t('Contact us') }}</Link
                >
            </p>
        </article>
    </div>
</template>
