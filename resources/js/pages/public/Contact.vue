<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Clock, LifeBuoy, Mail, Send } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import FormField from '@/components/public/FormField.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { store as contactStore } from '@/routes/contact';
import type { Option, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    topics: Option[];
    prefill: {
        name: string | null;
        email: string | null;
        topic: string | null;
        subject: string | null;
    };
    submittedReference: string | null;
}>();

const page = usePage();
const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const newKey = () =>
    typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () =>
              Math.floor(Math.random() * 16).toString(16),
          );

const form = useForm({
    name: props.prefill.name ?? '',
    email: props.prefill.email ?? '',
    topic: props.prefill.topic ?? '',
    subject: props.prefill.subject ?? '',
    booking_reference: '',
    message: '',
    consent: false,
    submission_key: newKey(),
});

const summary = ref<HTMLElement | null>(null);
const errorList = computed(
    () => Object.entries(form.errors) as [string, string][],
);
const fieldOrder = [
    'name',
    'email',
    'topic',
    'booking_reference',
    'subject',
    'message',
    'consent',
];

function submit() {
    form.post(contactStore.url({ locale: locale.value }), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.submission_key = newKey();
        },
        onError: async () => {
            await nextTick();
            const first = fieldOrder.find((field) => field in form.errors);

            if (first) {
                document.getElementById(`contact-${first}`)?.focus();
            } else {
                summary.value?.focus();
            }
        },
    });
}
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="t('Support')"
        :title="t('Contact us')"
        :subtitle="
            t(
                'Ask a question, report a problem or request a correction. Every message receives a reference so you can follow up.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Contact us') },
        ]"
    />

    <div
        class="container-page grid grid-cols-1 gap-10 py-10 lg:grid-cols-[minmax(0,1fr)_20rem]"
    >
        <div>
            <div
                v-if="submittedReference"
                class="mb-8 rounded-2xl border border-success/35 bg-success/8 p-6"
                role="status"
                aria-live="polite"
            >
                <div class="flex items-start gap-3">
                    <CheckCircle2
                        class="mt-0.5 size-6 shrink-0 text-success"
                        aria-hidden="true"
                    />
                    <div>
                        <h2 class="text-lg font-semibold">
                            {{ t('We have received your message') }}
                        </h2>
                        <p class="mt-1 text-muted-foreground">
                            {{ t('Your reference is') }}
                            <strong class="font-mono text-lg text-foreground">{{
                                submittedReference
                            }}</strong
                            >.
                            {{
                                t(
                                    'Quote it if you write to us again. We reply by email within our support hours.',
                                )
                            }}
                        </p>
                        <p v-if="page.props.auth.user" class="mt-2 text-sm">
                            <Link
                                :href="lp('/account/support')"
                                class="font-medium underline underline-offset-4"
                                >{{ t('Track it in your account') }}</Link
                            >
                        </p>
                    </div>
                </div>
            </div>

            <div
                v-if="errorList.length"
                ref="summary"
                tabindex="-1"
                class="mb-6 rounded-2xl border border-vermilion/40 bg-vermilion/8 p-4 text-sm"
                role="alert"
            >
                <p class="font-semibold">
                    {{ t('Please check the highlighted fields') }}
                </p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-muted-foreground">
                    <li v-for="[field, message] in errorList" :key="field">
                        <a :href="`#contact-${field}`" class="underline">{{
                            message
                        }}</a>
                    </li>
                </ul>
            </div>

            <form
                class="grid gap-5 rounded-2xl border border-border bg-card p-5 sm:p-8"
                novalidate
                @submit.prevent="submit"
            >
                <div class="grid gap-5 sm:grid-cols-2">
                    <FormField
                        id="contact-name"
                        :label="t('Your name')"
                        :error="form.errors.name"
                        required
                    >
                        <template #default="{ describedBy, invalid }">
                            <input
                                id="contact-name"
                                v-model="form.name"
                                type="text"
                                autocomplete="name"
                                maxlength="120"
                                required
                                class="ta-input"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                    <FormField
                        id="contact-email"
                        :label="t('Email')"
                        :hint="t('We reply to this address.')"
                        :error="form.errors.email"
                        required
                    >
                        <template #default="{ describedBy, invalid }">
                            <input
                                id="contact-email"
                                v-model="form.email"
                                type="email"
                                autocomplete="email"
                                maxlength="190"
                                required
                                class="ta-input"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <FormField
                        id="contact-topic"
                        :label="t('Topic')"
                        :error="form.errors.topic"
                        required
                    >
                        <template #default="{ describedBy, invalid }">
                            <select
                                id="contact-topic"
                                v-model="form.topic"
                                required
                                class="ta-input"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            >
                                <option value="" disabled>
                                    {{ t('Choose a topic') }}
                                </option>
                                <option
                                    v-for="topic in topics"
                                    :key="topic.value"
                                    :value="topic.value"
                                >
                                    {{ topic.label }}
                                </option>
                            </select>
                        </template>
                    </FormField>
                    <FormField
                        id="contact-booking_reference"
                        :label="t('Booking reference (optional)')"
                        :hint="t('For example TA-7K2Q9M')"
                        :error="form.errors.booking_reference"
                    >
                        <template #default="{ describedBy, invalid }">
                            <input
                                id="contact-booking_reference"
                                v-model="form.booking_reference"
                                type="text"
                                maxlength="16"
                                autocapitalize="characters"
                                class="ta-input font-mono uppercase"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                </div>

                <InfoCallout
                    v-if="form.topic === 'urgent_appointment'"
                    tone="warning"
                    :title="t('Appointment today?')"
                >
                    <template v-if="page.props.support.urgent_phone">{{
                        t(
                            'For a service starting within a few hours, call :phone as well as sending this message.',
                            { phone: page.props.support.urgent_phone },
                        )
                    }}</template>
                    <template v-else>{{
                        t(
                            'Urgent messages are prioritised and answered first during support hours.',
                        )
                    }}</template>
                </InfoCallout>

                <FormField
                    id="contact-subject"
                    :label="t('Subject (optional)')"
                    :error="form.errors.subject"
                >
                    <template #default="{ describedBy, invalid }">
                        <input
                            id="contact-subject"
                            v-model="form.subject"
                            type="text"
                            maxlength="160"
                            class="ta-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <FormField
                    id="contact-message"
                    :label="t('Message')"
                    :hint="t('Do not include card numbers, OTPs or passwords.')"
                    :error="form.errors.message"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <textarea
                            id="contact-message"
                            v-model="form.message"
                            rows="6"
                            maxlength="5000"
                            required
                            class="ta-input min-h-36 py-3"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <div>
                    <div class="flex items-start gap-3">
                        <input
                            id="contact-consent"
                            v-model="form.consent"
                            type="checkbox"
                            class="mt-1 size-5 shrink-0 rounded border-border accent-[var(--primary)]"
                            :aria-invalid="!!form.errors.consent"
                            :aria-describedby="
                                form.errors.consent
                                    ? 'contact-consent-error'
                                    : undefined
                            "
                        />
                        <label
                            for="contact-consent"
                            class="text-sm text-muted-foreground"
                        >
                            {{
                                t(
                                    'I agree that Temple Astro may use these details to reply to me about this message, as described in the',
                                )
                            }}
                            <Link
                                :href="lp('/policies/privacy')"
                                class="font-medium text-foreground underline"
                                >{{ t('Privacy notice') }}</Link
                            >.
                            {{ t('This does not sign you up for marketing.') }}
                        </label>
                    </div>
                    <p
                        v-if="form.errors.consent"
                        id="contact-consent-error"
                        class="mt-1.5 pl-8 text-sm text-vermilion"
                    >
                        {{ form.errors.consent }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        class="inline-flex min-h-12 items-center gap-2 rounded-full bg-gold px-7 font-semibold text-gold-foreground transition hover:bg-gold/90 disabled:opacity-60"
                        :disabled="form.processing"
                    >
                        <Send class="size-4" aria-hidden="true" />
                        {{
                            form.processing ? t('Sending…') : t('Send message')
                        }}
                    </button>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t('Sending twice will not create a duplicate case.')
                        }}
                    </p>
                </div>
            </form>
        </div>

        <aside class="space-y-4 lg:sticky lg:top-32 lg:self-start">
            <div class="rounded-2xl border border-border bg-card p-5">
                <Clock class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('Support hours') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ page.props.support.hours }}
                </p>
            </div>
            <div class="rounded-2xl border border-border bg-card p-5">
                <Mail class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('Email') }}</h2>
                <a
                    :href="`mailto:${page.props.support.email}`"
                    class="mt-1 block text-sm font-medium underline"
                    >{{ page.props.support.email }}</a
                >
            </div>
            <div class="rounded-2xl border border-border bg-card p-5">
                <LifeBuoy class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('Quick answers') }}</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    <li>
                        <Link
                            :href="lp('/help/how-booking-works')"
                            class="hover:underline"
                            >{{ t('How booking works') }}</Link
                        >
                    </li>
                    <li>
                        <Link
                            :href="lp('/help/cancellation-and-refund-tiers')"
                            class="hover:underline"
                            >{{ t('Cancellation and refund tiers') }}</Link
                        >
                    </li>
                    <li>
                        <Link
                            :href="lp('/help/suggesting-a-correction')"
                            class="hover:underline"
                            >{{ t('Suggesting a correction') }}</Link
                        >
                    </li>
                </ul>
            </div>
        </aside>
    </div>
</template>
