<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Languages } from '@lucide/vue';
import { ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ReasonDialog from '@/components/admin/editorial/ReasonDialog.vue';
import SettingsNav from '@/components/admin/editorial/SettingsNav.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { index as contentIndex } from '@/routes/admin/content';
import { update } from '@/routes/admin/settings/flags';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: '/admin/settings' },
            { title: 'Locales', href: '/admin/settings/locales' },
        ],
    },
});

const props = defineProps<{
    locales: { code: string; label: string; native: string }[];
    coverage: {
        type: string;
        label: string;
        total: number;
        published: number;
        telugu: number;
        telugu_pending: number;
    }[];
    checkoutFlag: {
        id: number;
        label: string;
        description: string | null;
        value: boolean;
    } | null;
    policyTelugu: {
        slug: string;
        title: string;
        version: number;
        approved: boolean;
    }[];
}>();

const dialogOpen = ref(false);
const percent = (part: number, total: number) =>
    total ? Math.round((part / total) * 100) : 0;
const missingPolicies = props.policyTelugu.filter((p) => !p.approved);
</script>

<template>
    <Head title="Locales" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Locales"
            description="Each language variant is reviewed separately; untranslated pages show an English fallback notice."
        />
        <SettingsNav />

        <ul class="flex flex-wrap gap-2">
            <li
                v-for="locale in locales"
                :key="locale.code"
                class="inline-flex items-center gap-2 rounded-full border border-border bg-card px-4 py-2 text-sm"
            >
                <Languages class="size-4 text-gold" aria-hidden="true" />
                {{ locale.label }}
                <span class="text-muted-foreground" :lang="locale.code">{{
                    locale.native
                }}</span>
                <span class="rounded bg-muted px-1.5 font-mono text-xs">{{
                    locale.code
                }}</span>
            </li>
        </ul>

        <section class="flex flex-col gap-3" aria-labelledby="coverage-title">
            <h2 id="coverage-title" class="text-base font-semibold">
                Telugu coverage of published content
            </h2>
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <li
                    v-for="row in coverage"
                    :key="row.type"
                    class="flex flex-col gap-2 rounded-2xl border border-border bg-card p-4"
                >
                    <p class="text-sm text-muted-foreground">{{ row.label }}</p>
                    <p class="text-2xl font-bold">
                        {{ row.telugu
                        }}<span
                            class="text-base font-normal text-muted-foreground"
                        >
                            / {{ row.published }}</span
                        >
                    </p>
                    <div
                        class="h-2 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="percent(row.telugu, row.published)"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="`${row.label} Telugu coverage`"
                    >
                        <div
                            class="h-full rounded-full bg-gradient-to-r from-gold to-vermilion"
                            :style="{
                                width: `${percent(row.telugu, row.published)}%`,
                            }"
                        />
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ percent(row.telugu, row.published) }}% approved ·
                        {{ row.telugu_pending }} Telugu version{{
                            row.telugu_pending === 1 ? '' : 's'
                        }}
                        in progress
                    </p>
                    <a
                        :href="
                            contentIndex.url({
                                query: {
                                    type: row.type,
                                    locale: 'te_missing',
                                    status: 'published',
                                },
                            })
                        "
                        class="text-xs font-medium text-primary hover:underline"
                        >Find untranslated</a
                    >
                </li>
            </ul>
        </section>

        <section
            v-if="checkoutFlag"
            class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-5"
            aria-labelledby="checkout-title"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="checkout-title" class="text-base font-semibold">
                        Checkout in Telugu
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ checkoutFlag.description }}
                    </p>
                </div>
                <Button
                    :variant="checkoutFlag.value ? 'outline' : 'default'"
                    @click="dialogOpen = true"
                    >{{
                        checkoutFlag.value
                            ? 'Disable Telugu checkout'
                            : 'Enable Telugu checkout'
                    }}</Button
                >
            </div>
            <p class="text-sm">
                Currently
                <strong
                    :class="
                        checkoutFlag.value ? 'text-success' : 'text-vermilion'
                    "
                    >{{ checkoutFlag.value ? 'enabled' : 'disabled' }}</strong
                >.
            </p>
            <InfoCallout
                v-if="missingPolicies.length"
                tone="warning"
                title="Binding text not reviewed in Telugu"
            >
                {{
                    missingPolicies
                        .map((p) => `${p.title} v${p.version}`)
                        .join(', ')
                }}
                {{ missingPolicies.length === 1 ? 'has' : 'have' }} no approved
                Telugu variant. Do not silently substitute English for binding
                consent — keep Telugu checkout disabled until they are approved.
            </InfoCallout>
            <InfoCallout v-else tone="success"
                >All published policies have an approved Telugu
                variant.</InfoCallout
            >
        </section>

        <ReasonDialog
            v-if="checkoutFlag"
            v-model:open="dialogOpen"
            :title="
                checkoutFlag.value
                    ? 'Disable Telugu checkout'
                    : 'Enable Telugu checkout'
            "
            :url="update.url(checkoutFlag.id)"
            method="put"
            :extra="{ value: !checkoutFlag.value }"
            :confirm-label="checkoutFlag.value ? 'Disable' : 'Enable'"
            :destructive="checkoutFlag.value"
        />
    </div>
</template>
