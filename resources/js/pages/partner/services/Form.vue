<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Send } from '@lucide/vue';
import { computed } from 'vue';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Partner/ServiceController';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import TagInput from '@/components/admin/ops/providers/TagInput.vue';
import ImagePicker from '@/components/partner/ImagePicker.vue';
import LinesEditor from '@/components/partner/LinesEditor.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import ProposalSummary from '@/components/partner/ProposalSummary.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type {
    PartnerOption,
    ServiceLineField,
    ServiceValues,
    SubmissionRow,
} from '@/types/partner';

const props = defineProps<{
    service: ServiceValues | null;
    imageUrl: string | null;
    pending: SubmissionRow | null;
    domain: 'pooja' | 'astrology' | 'vastu';
    categories: PartnerOption<number>[];
    modes: PartnerOption[];
    cities: PartnerOption<number>[];
}>();

const { t } = useTrans();
const { dateTime } = useFormat();
const editing = computed(() => props.service !== null);

const lines = (field: ServiceLineField) => [...(props.service?.[field] ?? [])];

const form = useForm({
    title: props.service?.title ?? '',
    service_category_id: (props.service?.service_category_id ?? '') as
        | number
        | string,
    summary: props.service?.summary ?? '',
    description: props.service?.description ?? '',
    steps: lines('steps'),
    preparation: lines('preparation'),
    inclusions: lines('inclusions'),
    exclusions: lines('exclusions'),
    materials: lines('materials'),
    deliverables: lines('deliverables'),
    limitations: props.service?.limitations ?? '',
    delivery_modes: [...(props.service?.delivery_modes ?? [])],
    languages: [...(props.service?.languages ?? [])],
    tradition: props.service?.tradition ?? '',
    duration_minutes: props.service?.duration_minutes ?? 60,
    lead_time_hours: props.service?.lead_time_hours ?? 48,
    pricing_type: props.service?.pricing_type ?? 'fixed',
    price_rupees: (props.service?.price_minor
        ? props.service.price_minor / 100
        : '') as number | string,
    price_note: props.service?.price_note ?? '',
    service_city_ids: [...(props.service?.service_city_ids ?? [])],
    image_path: props.service?.image_path ?? null,
    te_title: props.service?.te.title ?? '',
    te_summary: props.service?.te.summary ?? '',
    te_description: props.service?.te.description ?? '',
});

const inPerson = computed(() =>
    form.delivery_modes.some((mode) => mode === 'home' || mode === 'on_site'),
);

const submit = () => {
    const options = { preserveScroll: true };

    form.transform((data) => ({
        ...data,
        service_category_id:
            data.service_category_id === '' ? null : data.service_category_id,
        service_city_ids: inPerson.value ? data.service_city_ids : [],
    }));

    if (props.service?.id) {
        form.put(update.url(props.service.id), options);
    } else {
        form.post(store.url(), options);
    }
};

const pricingOptions = computed(() => [
    { value: 'fixed', label: t('Fixed price') },
    { value: 'quote', label: t('Quote after review') },
]);
</script>

<template>
    <Head
        :title="editing ? t('Propose service changes') : t('Add a service')"
    />

    <div class="flex flex-col gap-6">
        <div>
            <Button variant="ghost" size="sm" as-child>
                <Link href="/partner/services"
                    ><ArrowLeft aria-hidden="true" />
                    {{ t('My services') }}</Link
                >
            </Button>
        </div>
        <PartnerPageHeader
            :title="editing ? t('Propose service changes') : t('Add a service')"
            :description="
                editing
                    ? t(
                          'Devotees keep seeing the current version until an admin approves your changes.',
                      )
                    : t(
                          'Describe exactly what devotees receive. The Temple Astro team reviews every new service before it is published.',
                      )
            "
        />

        <InfoCallout
            v-if="pending"
            tone="gold"
            :title="t('Changes already awaiting approval')"
        >
            <p>
                {{
                    t('Sent :date. Sending again replaces that request.', {
                        date: dateTime(pending.created_at),
                    })
                }}
            </p>
            <details class="mt-2">
                <summary class="cursor-pointer">
                    {{ t('Show what you sent') }}
                </summary>
                <div class="mt-2 rounded-lg border border-border bg-card p-3">
                    <ProposalSummary
                        :data="pending.data"
                        :cities="cities"
                        :categories="categories"
                        :modes="modes"
                    />
                </div>
            </details>
        </InfoCallout>

        <form class="grid gap-6" novalidate @submit.prevent="submit">
            <Panel :title="t('Basics')">
                <div class="grid gap-4 md:grid-cols-2">
                    <FormField
                        id="title"
                        :label="t('Service title')"
                        required
                        class="md:col-span-2"
                        :error="form.errors.title"
                    >
                        <Input
                            id="title"
                            v-model="form.title"
                            maxlength="160"
                        />
                    </FormField>
                    <FormField
                        id="category"
                        :label="t('Category')"
                        :error="form.errors.service_category_id"
                    >
                        <NativeSelect
                            id="category"
                            v-model="form.service_category_id"
                            :options="categories"
                            :placeholder="t('Choose a category')"
                        />
                    </FormField>
                    <FormField
                        id="tradition"
                        :label="t('Tradition')"
                        :hint="t('Optional, e.g. Smarta or Sri Vaishnava')"
                        :error="form.errors.tradition"
                    >
                        <Input
                            id="tradition"
                            v-model="form.tradition"
                            maxlength="120"
                        />
                    </FormField>
                    <FormField
                        id="summary"
                        :label="t('Short summary')"
                        required
                        :hint="
                            t('One or two sentences shown on service cards.')
                        "
                        class="md:col-span-2"
                        :error="form.errors.summary"
                    >
                        <TextArea
                            id="summary"
                            v-model="form.summary"
                            :rows="2"
                            maxlength="500"
                        />
                    </FormField>
                    <FormField
                        id="description"
                        :label="t('Full description')"
                        class="md:col-span-2"
                        :error="form.errors.description"
                    >
                        <TextArea
                            id="description"
                            v-model="form.description"
                            :rows="6"
                            maxlength="5000"
                        />
                    </FormField>
                    <div class="md:col-span-2">
                        <ImagePicker
                            id="service-image"
                            v-model="form.image_path"
                            :label="t('Service image')"
                            :help="
                                t(
                                    'Optional. Use your own photo, for example of the ritual setup.',
                                )
                            "
                            :current-url="imageUrl"
                            :error="form.errors.image_path"
                        />
                    </div>
                </div>
            </Panel>

            <Panel :title="t('What devotees receive')">
                <div class="grid gap-6 md:grid-cols-2">
                    <LinesEditor
                        id="steps"
                        v-model="form.steps"
                        :legend="t('Steps')"
                        :hint="t('What happens, in order.')"
                        :error="form.errors.steps"
                    />
                    <LinesEditor
                        id="preparation"
                        v-model="form.preparation"
                        :legend="t('How to prepare')"
                        :error="form.errors.preparation"
                    />
                    <LinesEditor
                        id="inclusions"
                        v-model="form.inclusions"
                        :legend="t('Included')"
                        :error="form.errors.inclusions"
                    />
                    <LinesEditor
                        id="exclusions"
                        v-model="form.exclusions"
                        :legend="t('Not included')"
                        :error="form.errors.exclusions"
                    />
                    <LinesEditor
                        v-if="domain === 'pooja'"
                        id="materials"
                        v-model="form.materials"
                        :legend="t('Materials (samagri)')"
                        :error="form.errors.materials"
                    />
                    <LinesEditor
                        v-else
                        id="deliverables"
                        v-model="form.deliverables"
                        :legend="t('Deliverables')"
                        :hint="t('e.g. Written summary within 48 hours')"
                        :error="form.errors.deliverables"
                    />
                    <FormField
                        id="limitations"
                        :label="t('Limitations')"
                        :hint="t('What this service does not promise.')"
                        :error="form.errors.limitations"
                    >
                        <TextArea
                            id="limitations"
                            v-model="form.limitations"
                            :rows="3"
                            maxlength="2000"
                        />
                    </FormField>
                </div>
            </Panel>

            <Panel :title="t('Delivery and timing')">
                <div class="grid gap-5">
                    <CheckboxGroup
                        v-model="form.delivery_modes"
                        name="delivery_modes"
                        :legend="t('Delivery modes')"
                        :options="modes"
                        :error="form.errors.delivery_modes"
                    />
                    <CheckboxGroup
                        v-if="inPerson"
                        v-model="form.service_city_ids"
                        name="service_city_ids"
                        :legend="t('Cities for in-person visits')"
                        :options="cities"
                        :empty-text="t('No service cities are open yet.')"
                        :error="form.errors.service_city_ids"
                    />
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField
                            id="duration"
                            :label="t('Duration (minutes)')"
                            required
                            :error="form.errors.duration_minutes"
                        >
                            <Input
                                id="duration"
                                v-model="form.duration_minutes"
                                type="number"
                                min="15"
                                max="600"
                                step="15"
                            />
                        </FormField>
                        <FormField
                            id="lead-time"
                            :label="t('Notice needed (hours)')"
                            required
                            :error="form.errors.lead_time_hours"
                        >
                            <Input
                                id="lead-time"
                                v-model="form.lead_time_hours"
                                type="number"
                                min="0"
                                max="720"
                            />
                        </FormField>
                        <FormField
                            id="languages"
                            :label="t('Languages')"
                            :error="form.errors.languages"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TagInput
                                    id="languages"
                                    v-model="form.languages"
                                    :placeholder="t('Type and press Enter')"
                                    :described-by="describedBy"
                                    :invalid="invalid"
                                />
                            </template>
                        </FormField>
                    </div>
                </div>
            </Panel>

            <Panel :title="t('Price')">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        id="pricing-type"
                        :label="t('Pricing')"
                        required
                        :error="form.errors.pricing_type"
                    >
                        <NativeSelect
                            id="pricing-type"
                            v-model="form.pricing_type"
                            :options="pricingOptions"
                        />
                    </FormField>
                    <FormField
                        v-if="form.pricing_type === 'fixed'"
                        id="price"
                        :label="t('Price (₹)')"
                        required
                        :hint="t('Your fee for the service, in rupees.')"
                        :error="form.errors.price_rupees"
                    >
                        <Input
                            id="price"
                            v-model="form.price_rupees"
                            type="number"
                            min="1"
                            step="1"
                            inputmode="numeric"
                        />
                    </FormField>
                    <FormField
                        v-else
                        id="price-note"
                        :label="t('Quote note')"
                        required
                        :hint="
                            t(
                                'Explain what the price depends on, e.g. Depends on the property size.',
                            )
                        "
                        :error="form.errors.price_note"
                    >
                        <Input
                            id="price-note"
                            v-model="form.price_note"
                            maxlength="255"
                        />
                    </FormField>
                </div>
            </Panel>

            <Panel
                :title="t('Telugu version')"
                :description="
                    t(
                        'Shown to devotees who browse in Telugu. Leave blank to show the English text.',
                    )
                "
            >
                <div class="grid gap-4" lang="te">
                    <FormField
                        id="te_title"
                        :label="t('Title in Telugu')"
                        :error="form.errors.te_title"
                    >
                        <Input
                            id="te_title"
                            v-model="form.te_title"
                            maxlength="160"
                        />
                    </FormField>
                    <FormField
                        id="te_summary"
                        :label="t('Summary in Telugu')"
                        :error="form.errors.te_summary"
                    >
                        <TextArea
                            id="te_summary"
                            v-model="form.te_summary"
                            :rows="2"
                            maxlength="500"
                        />
                    </FormField>
                    <FormField
                        id="te_description"
                        :label="t('Description in Telugu')"
                        :error="form.errors.te_description"
                    >
                        <TextArea
                            id="te_description"
                            v-model="form.te_description"
                            :rows="5"
                            maxlength="5000"
                        />
                    </FormField>
                </div>
            </Panel>

            <div
                class="sticky bottom-0 z-10 -mx-4 flex flex-col gap-2 border-t border-border bg-background/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:justify-between md:-mx-6 md:px-6"
            >
                <p class="text-xs text-muted-foreground">
                    {{
                        editing
                            ? t(
                                  'Only the fields you changed are sent for approval.',
                              )
                            : t(
                                  'Your service is published after the Temple Astro team approves it.',
                              )
                    }}
                </p>
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    <Send v-else aria-hidden="true" />
                    {{ t('Send for approval') }}
                </Button>
            </div>
        </form>
    </div>
</template>
