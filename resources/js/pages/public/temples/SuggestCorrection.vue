<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Send, ShieldCheck } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import FormField from '@/components/public/FormField.vue';
import SeoHead from '@/components/public/SeoHead';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PageHeader from '@/components/site/PageHeader.vue';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import { index as templesIndex, show as templeShow } from '@/routes/temples';
import { store as correctionStore } from '@/routes/temples/correction';
import type { TempleCard } from '@/types/domain';
import type { Option, SeoMeta } from '@/types/public';

const props = defineProps<{
    seo: SeoMeta;
    temple: TempleCard;
    fields: Option[];
    submittedReference: string | null;
    prefillEmail: string | null;
}>();

const { t, locale } = useTrans();
const lp = (path = '') => localePath(locale.value, path);

const form = useForm({
    field: '',
    proposed_text: '',
    source_url: '',
    contact_permission: false,
    contact_email: props.prefillEmail ?? '',
});

const templeHref = computed(() =>
    templeShow.url({ locale: locale.value, slug: props.temple.slug }),
);
const order = ['field', 'proposed_text', 'source_url', 'contact_email'];

/** After a successful suggestion the form is tucked away until asked for again. */
const writeAnother = ref(false);

function submit() {
    form.post(
        correctionStore.url({ locale: locale.value, slug: props.temple.slug }),
        {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('field', 'proposed_text', 'source_url');
                writeAnother.value = false;
            },
            onError: async () => {
                await nextTick();
                const first = order.find((field) => field in form.errors);

                if (first) {
                    document.getElementById(`correction-${first}`)?.focus();
                }
            },
        },
    );
}
</script>

<template>
    <SeoHead :seo="seo" />
    <PageHeader
        :eyebrow="t('Suggest a correction')"
        :title="temple.name"
        :subtitle="
            t(
                'Tell our editors what is wrong or out of date. Your suggestion is checked against a source and approved by a reviewer before anything changes on the live page.',
            )
        "
        :breadcrumbs="[
            { label: t('Home'), href: lp() },
            { label: t('Temples'), href: templesIndex.url({ locale }) },
            { label: temple.name, href: templeHref },
            { label: t('Suggest a correction') },
        ]"
        compact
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
                            {{
                                t(
                                    'Thank you — your suggestion is in the editorial queue',
                                )
                            }}
                        </h2>
                        <p class="mt-1 text-muted-foreground">
                            {{ t('Your reference is') }}
                            <strong class="font-mono text-lg text-foreground">{{
                                submittedReference
                            }}</strong
                            >.
                            {{
                                t(
                                    'The live listing will not change until an editor verifies the source and a reviewer approves it.',
                                )
                            }}
                        </p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <Link
                                :href="templeHref"
                                class="inline-flex min-h-10 items-center rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground"
                                >{{ t('Back to the temple page') }}</Link
                            >
                            <button
                                v-if="!writeAnother"
                                type="button"
                                class="inline-flex min-h-10 items-center rounded-full border border-border px-4 text-sm font-medium transition hover:border-gold/50"
                                @click="writeAnother = true"
                            >
                                {{ t('Suggest another correction') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <form
                v-if="!submittedReference || writeAnother"
                class="grid gap-5 rounded-2xl border border-border bg-card p-5 sm:p-8"
                novalidate
                @submit.prevent="submit"
            >
                <FormField
                    id="correction-field"
                    :label="t('What needs correcting?')"
                    :error="form.errors.field"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <select
                            id="correction-field"
                            v-model="form.field"
                            class="ta-input"
                            required
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        >
                            <option value="" disabled>
                                {{ t('Choose a field') }}
                            </option>
                            <option
                                v-for="option in fields"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </template>
                </FormField>

                <FormField
                    id="correction-proposed_text"
                    :label="t('Your correction')"
                    :hint="t('Describe what is wrong and what it should say.')"
                    :error="form.errors.proposed_text"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <textarea
                            id="correction-proposed_text"
                            v-model="form.proposed_text"
                            rows="6"
                            maxlength="3000"
                            required
                            class="ta-input min-h-36 py-3"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <FormField
                    id="correction-source_url"
                    :label="t('Supporting source (optional)')"
                    :hint="
                        t(
                            'A link to the temple’s official notice, a government page or another reliable source.',
                        )
                    "
                    :error="form.errors.source_url"
                >
                    <template #default="{ describedBy, invalid }">
                        <input
                            id="correction-source_url"
                            v-model="form.source_url"
                            type="url"
                            inputmode="url"
                            maxlength="500"
                            placeholder="https://"
                            class="ta-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </FormField>

                <fieldset
                    class="grid gap-4 rounded-xl border border-border p-4"
                >
                    <legend class="px-1 text-sm font-medium">
                        {{ t('Hear back from us (optional)') }}
                    </legend>
                    <div class="flex items-start gap-3">
                        <input
                            id="correction-contact_permission"
                            v-model="form.contact_permission"
                            type="checkbox"
                            class="mt-1 size-5 shrink-0 accent-[var(--primary)]"
                        />
                        <label
                            for="correction-contact_permission"
                            class="text-sm text-muted-foreground"
                            >{{
                                t(
                                    'You may email me once about the outcome of this suggestion.',
                                )
                            }}</label
                        >
                    </div>
                    <FormField
                        v-if="form.contact_permission"
                        id="correction-contact_email"
                        :label="t('Email')"
                        :error="form.errors.contact_email"
                        required
                    >
                        <template #default="{ describedBy, invalid }">
                            <input
                                id="correction-contact_email"
                                v-model="form.contact_email"
                                type="email"
                                autocomplete="email"
                                maxlength="190"
                                class="ta-input"
                                :aria-invalid="invalid"
                                :aria-describedby="describedBy"
                            />
                        </template>
                    </FormField>
                </fieldset>

                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="submit"
                        class="inline-flex min-h-12 items-center gap-2 rounded-full bg-gold px-7 font-semibold text-gold-foreground hover:bg-gold/90 disabled:opacity-60"
                        :disabled="form.processing"
                    >
                        <Send class="size-4" aria-hidden="true" />
                        {{
                            form.processing
                                ? t('Sending…')
                                : t('Send suggestion')
                        }}
                    </button>
                    <Link
                        :href="templeHref"
                        class="text-sm font-medium underline underline-offset-4"
                        >{{ t('Cancel') }}</Link
                    >
                </div>
            </form>
        </div>

        <aside class="space-y-4 lg:sticky lg:top-32 lg:self-start">
            <div class="rounded-2xl border border-border bg-card p-5">
                <ShieldCheck class="size-6 text-gold" aria-hidden="true" />
                <h2 class="mt-3 font-semibold">{{ t('What happens next') }}</h2>
                <ol
                    class="mt-2 list-decimal space-y-1.5 pl-5 text-sm text-muted-foreground"
                >
                    <li>{{ t('Safety and spam checks') }}</li>
                    <li>{{ t('An editor reviews your suggestion') }}</li>
                    <li>{{ t('The source is verified') }}</li>
                    <li>{{ t('A reviewer approves the change') }}</li>
                    <li>
                        {{ t('The page is updated with a new checked date') }}
                    </li>
                </ol>
            </div>
            <InfoCallout tone="info" :title="t('Booking problem instead?')">
                <Link :href="lp('/contact?topic=booking')">{{
                    t('Contact booking support')
                }}</Link>
            </InfoCallout>
        </aside>
    </div>
</template>
