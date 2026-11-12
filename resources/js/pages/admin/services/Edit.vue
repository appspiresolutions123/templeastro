<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { GitCommitVertical, Info } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    store,
    update,
    updateStatus,
} from '@/actions/App/Http/Controllers/Admin/Operations/ServiceController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import MediaPicker from '@/components/admin/MediaPicker.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import RelatedPicker from '@/components/admin/editorial/RelatedPicker.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import TagInput from '@/components/admin/ops/providers/TagInput.vue';
import type { AuditEntry } from '@/components/admin/ops/providers/types';
import IntakeQuestionsEditor from '@/components/admin/ops/services/IntakeQuestionsEditor.vue';
import ListEditor from '@/components/admin/ops/services/ListEditor.vue';
import type {
    IntakeQuestion,
    ServiceDetail,
    ServiceFormOptions,
    ServiceVersionRow,
} from '@/components/admin/ops/services/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useUnsavedChanges } from '@/components/admin/ops/useUnsavedChanges';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

const props = defineProps<{
    service: ServiceDetail | null;
    versions: ServiceVersionRow[];
    history: AuditEntry[];
    activeBookings: number;
    options: ServiceFormOptions;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Services', href: '/admin/services' }] },
});

const s = props.service;

const form = useForm({
    domain: s?.domain ?? 'pooja',
    service_category_id: (s?.service_category_id ?? '') as number | string,
    title: s?.title ?? '',
    slug: s?.slug ?? '',
    summary: s?.summary ?? '',
    description: s?.description ?? '',
    steps: s?.steps ?? ([] as string[]),
    preparation: s?.preparation ?? ([] as string[]),
    inclusions: s?.inclusions ?? ([] as string[]),
    exclusions: s?.exclusions ?? ([] as string[]),
    materials: s?.materials ?? ([] as string[]),
    deliverables: s?.deliverables ?? ([] as string[]),
    limitations: s?.limitations ?? '',
    delivery_modes: s?.delivery_modes ?? (['home'] as string[]),
    languages: s?.languages ?? (['Telugu'] as string[]),
    tradition: s?.tradition ?? '',
    property_type: s?.property_type ?? '',
    duration_minutes: (s?.duration_minutes ?? 60) as number | string,
    capacity: (s?.capacity ?? 1) as number | string,
    lead_time_hours: (s?.lead_time_hours ?? 48) as number | string,
    pricing_type: s?.pricing_type ?? 'fixed',
    price_rupees: (s?.price_rupees ?? '') as number | string,
    price_note: s?.price_note ?? '',
    assignment_model: s?.assignment_model ?? 'assigned',
    service_city_ids: s?.service_city_ids ?? ([] as number[]),
    related_festival_ids: s?.related_festival_ids ?? ([] as number[]),
    related_temple_ids: s?.related_temple_ids ?? ([] as number[]),
    related_article_ids: s?.related_article_ids ?? ([] as number[]),
    policy_version_id: (s?.policy_version_id ??
        props.options.policies[0]?.value ??
        '') as number | string,
    accepts_attachments: s?.accepts_attachments ?? false,
    requires_birth_details: s?.requires_birth_details ?? false,
    is_featured: s?.is_featured ?? false,
    accent: s?.accent ?? '',
    image_path: (s?.image_path ?? null) as string | null,
    provider_ids: s?.provider_ids ?? ([] as number[]),
    tax_percent: (s?.tax_percent ?? 0) as number | string,
    platform_fee_rupees: (s?.platform_fee_rupees ?? '') as number | string,
    materials_fee_rupees: (s?.materials_fee_rupees ?? '') as number | string,
    intake_questions: (s?.intake_questions ?? []) as IntakeQuestion[],
    eligibility: {
        min_participants: (s?.eligibility.min_participants ?? '') as
            | number
            | string,
        max_participants: (s?.eligibility.max_participants ?? '') as
            | number
            | string,
        adults_only: s?.eligibility.adults_only ?? false,
        notes: s?.eligibility.notes ?? '',
    },
    translation_te: {
        title: s?.translation_te.title ?? '',
        summary: s?.translation_te.summary ?? '',
        description: s?.translation_te.description ?? '',
        preparation: s?.translation_te.preparation ?? ([] as string[]),
    },
});

const formErrors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const categories = computed(() =>
    props.options.categories.filter((c) => c.domain === form.domain),
);
const providers = computed(() =>
    props.options.providers
        .filter((p) => p.domain === form.domain)
        .map((p) => ({
            value: p.value,
            label: p.label,
            hint: p.bookable ? undefined : '(not bookable)',
        })),
);

watch(
    () => form.domain,
    () => {
        if (
            !categories.value.some((c) => c.value === form.service_category_id)
        ) {
            form.service_category_id = '';
        }

        const allowed = new Set(providers.value.map((p) => p.value));
        form.provider_ids = form.provider_ids.filter((id) => allowed.has(id));
    },
);

const blankToNull = (value: unknown) => (value === '' ? null : value);

useUnsavedChanges(() => form.isDirty && !form.processing);

const statusMenu = computed(() =>
    !props.service
        ? []
        : [
              ...(props.service.status === 'published'
                  ? [
                        {
                            label: 'Pause new requests',
                            onSelect: () => openStatus('paused'),
                        },
                    ]
                  : []),
              ...(props.service.status !== 'draft'
                  ? [
                        {
                            label: 'Move to draft',
                            onSelect: () => openStatus('draft'),
                            destructive: true,
                        },
                    ]
                  : []),
          ],
);

const save = () => {
    form.transform((data) => ({
        ...data,
        service_category_id: blankToNull(data.service_category_id),
        policy_version_id: blankToNull(data.policy_version_id),
        property_type: blankToNull(data.property_type),
        image_path: blankToNull(data.image_path),
        tax_percent: data.tax_percent === '' ? 0 : data.tax_percent,
        platform_fee_rupees: blankToNull(data.platform_fee_rupees),
        materials_fee_rupees: blankToNull(data.materials_fee_rupees),
        eligibility: {
            ...data.eligibility,
            min_participants: blankToNull(data.eligibility.min_participants),
            max_participants: blankToNull(data.eligibility.max_participants),
        },
        price_rupees:
            data.pricing_type === 'quote'
                ? null
                : blankToNull(data.price_rupees),
    }));

    if (props.service) {
        form.put(update.url(props.service.id), { preserveScroll: true });
    } else {
        form.post(store.url());
    }
};

const statusOpen = ref(false);
const statusForm = useForm({
    status: '' as 'published' | 'paused' | 'draft' | '',
    reason: '',
});
const openStatus = (status: 'published' | 'paused' | 'draft') => {
    statusForm.clearErrors();
    statusForm.status = status;
    statusForm.reason = '';
    statusOpen.value = true;
};
const saveStatus = () =>
    statusForm.post(updateStatus.url(props.service!.id), {
        preserveScroll: true,
        onSuccess: () => (statusOpen.value = false),
    });

const statusTone: Record<string, string> = {
    published: 'success',
    paused: 'warning',
    draft: 'muted',
};
const statusCopy = {
    published: {
        title: 'Publish service',
        submit: 'Publish',
        text: 'New requests open immediately for covered cities.',
    },
    paused: {
        title: 'Pause service',
        submit: 'Pause',
        text: 'New requests stop. Existing bookings, offers and history are unaffected.',
    },
    draft: {
        title: 'Return to draft',
        submit: 'Move to draft',
        text: 'The service is hidden and stops taking new requests.',
    },
};

const domainError = computed(
    () => (statusForm.errors as Record<string, string | undefined>).domain,
);
</script>

<template>
    <Head :title="service ? service.title : 'New service'" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="service ? service.title : 'New service'"
            :description="
                service
                    ? `${service.domain_label} · ${service.price_label} · version ${service.current_version}`
                    : 'New services start as drafts with version 1.'
            "
        >
            <template v-if="service" #actions>
                <Button
                    v-if="service.status !== 'published'"
                    @click="openStatus('published')"
                    >Publish</Button
                >
                <ActionMenu :items="statusMenu" />
            </template>
            <template v-if="service" #badge>
                <StatusBadge
                    :tone="statusTone[service.status]"
                    :label="
                        service.status[0].toUpperCase() +
                        service.status.slice(1)
                    "
                />
            </template>
        </AdminPageHeader>

        <div class="grid gap-6 xl:grid-cols-3">
            <form
                class="flex min-w-0 flex-col gap-6 xl:col-span-2"
                novalidate
                @submit.prevent="save"
            >
                <Panel id="basics" title="Package">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="domain"
                            label="Domain"
                            required
                            :error="form.errors.domain"
                        >
                            <NativeSelect
                                id="domain"
                                v-model="form.domain"
                                :options="options.domains"
                            />
                        </FormField>
                        <FormField
                            id="category"
                            label="Category"
                            :error="form.errors.service_category_id"
                        >
                            <NativeSelect
                                id="category"
                                v-model="form.service_category_id"
                                :options="categories"
                                placeholder="No category"
                            />
                        </FormField>
                        <FormField
                            id="title"
                            label="Title"
                            required
                            :error="form.errors.title"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="title"
                                    v-model="form.title"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="slug"
                            label="URL slug"
                            hint="Leave blank to generate from the title."
                            :error="form.errors.slug"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="slug"
                                    v-model="form.slug"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="summary"
                            label="Summary"
                            class="sm:col-span-2"
                            :error="form.errors.summary"
                        >
                            <TextArea
                                id="summary"
                                v-model="form.summary"
                                :rows="2"
                            />
                        </FormField>
                        <FormField
                            id="description"
                            label="Description"
                            class="sm:col-span-2"
                            :error="form.errors.description"
                        >
                            <TextArea
                                id="description"
                                v-model="form.description"
                                :rows="5"
                            />
                        </FormField>
                        <FormField
                            id="limitations"
                            label="Limitations and honest disclaimers"
                            class="sm:col-span-2"
                            :error="form.errors.limitations"
                        >
                            <TextArea
                                id="limitations"
                                v-model="form.limitations"
                                :rows="2"
                            />
                        </FormField>
                    </div>
                </Panel>

                <Panel
                    id="scope"
                    title="Scope and preparation"
                    description="Shown to devotees before they request the service."
                >
                    <div class="grid gap-6 md:grid-cols-2">
                        <ListEditor
                            id="steps"
                            v-model="form.steps"
                            legend="Steps"
                            item-label="Step"
                            :error="form.errors.steps"
                        />
                        <ListEditor
                            id="preparation"
                            v-model="form.preparation"
                            legend="Preparation"
                            item-label="Item"
                            :error="form.errors.preparation"
                        />
                        <ListEditor
                            id="inclusions"
                            v-model="form.inclusions"
                            legend="Inclusions"
                            item-label="Inclusion"
                            :error="form.errors.inclusions"
                        />
                        <ListEditor
                            id="exclusions"
                            v-model="form.exclusions"
                            legend="Exclusions"
                            item-label="Exclusion"
                            :error="form.errors.exclusions"
                        />
                        <ListEditor
                            id="materials"
                            v-model="form.materials"
                            legend="Materials (samagri)"
                            item-label="Material"
                            :error="form.errors.materials"
                        />
                        <ListEditor
                            id="deliverables"
                            v-model="form.deliverables"
                            legend="Deliverables"
                            item-label="Deliverable"
                            :error="form.errors.deliverables"
                        />
                    </div>
                </Panel>

                <Panel id="delivery" title="Delivery and eligibility">
                    <div class="grid gap-5">
                        <CheckboxGroup
                            v-model="form.delivery_modes"
                            legend="Delivery modes"
                            name="delivery_modes"
                            :options="options.modes"
                            :error="form.errors.delivery_modes"
                        />
                        <CheckboxGroup
                            v-model="form.service_city_ids"
                            legend="City coverage (service zones)"
                            name="service_city_ids"
                            :options="options.cities"
                            :error="form.errors.service_city_ids"
                        />
                        <div class="grid gap-4 sm:grid-cols-3">
                            <FormField
                                id="duration"
                                label="Duration (minutes)"
                                required
                                :error="form.errors.duration_minutes"
                            >
                                <Input
                                    id="duration"
                                    v-model="form.duration_minutes"
                                    type="number"
                                    min="15"
                                    max="1440"
                                    step="15"
                                />
                            </FormField>
                            <FormField
                                id="capacity"
                                label="Capacity per slot"
                                required
                                :error="form.errors.capacity"
                            >
                                <Input
                                    id="capacity"
                                    v-model="form.capacity"
                                    type="number"
                                    min="1"
                                    max="50"
                                />
                            </FormField>
                            <FormField
                                id="lead"
                                label="Lead time (hours)"
                                required
                                :error="form.errors.lead_time_hours"
                            >
                                <Input
                                    id="lead"
                                    v-model="form.lead_time_hours"
                                    type="number"
                                    min="0"
                                    max="2160"
                                />
                            </FormField>
                            <FormField
                                id="languages"
                                label="Languages"
                                class="sm:col-span-2"
                                :error="form.errors.languages"
                            >
                                <template #default="{ describedBy, invalid }">
                                    <TagInput
                                        id="languages"
                                        v-model="form.languages"
                                        :described-by="describedBy"
                                        :invalid="invalid"
                                        :suggestions="[
                                            'Telugu',
                                            'English',
                                            'Hindi',
                                            'Tamil',
                                            'Kannada',
                                            'Sanskrit',
                                        ]"
                                    />
                                </template>
                            </FormField>
                            <FormField
                                id="assignment"
                                label="Assignment model"
                                required
                                :error="form.errors.assignment_model"
                            >
                                <NativeSelect
                                    id="assignment"
                                    v-model="form.assignment_model"
                                    :options="[
                                        {
                                            value: 'assigned',
                                            label: 'Assigned by operations',
                                        },
                                        {
                                            value: 'named',
                                            label: 'User may request a provider',
                                        },
                                    ]"
                                />
                            </FormField>
                            <FormField
                                id="tradition"
                                label="Tradition"
                                :error="form.errors.tradition"
                            >
                                <Input
                                    id="tradition"
                                    v-model="form.tradition"
                                />
                            </FormField>
                            <FormField
                                v-if="form.domain === 'vastu'"
                                id="property_type"
                                label="Property type"
                                :error="form.errors.property_type"
                            >
                                <NativeSelect
                                    id="property_type"
                                    v-model="form.property_type"
                                    :options="[
                                        {
                                            value: 'residential',
                                            label: 'Residential',
                                        },
                                        {
                                            value: 'commercial',
                                            label: 'Commercial',
                                        },
                                        { value: 'plot', label: 'Plot' },
                                    ]"
                                    placeholder="Any"
                                />
                            </FormField>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <label
                                class="flex items-start gap-2 rounded-xl border border-border p-3 text-sm"
                            >
                                <input
                                    v-model="form.accepts_attachments"
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-[var(--primary)]"
                                />
                                <span
                                    >Accepts attachments<span
                                        class="block text-xs text-muted-foreground"
                                        >Scanned floor plans
                                        (PDF/JPG/PNG).</span
                                    ></span
                                >
                            </label>
                            <label
                                class="flex items-start gap-2 rounded-xl border border-border p-3 text-sm"
                            >
                                <input
                                    v-model="form.requires_birth_details"
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-[var(--primary)]"
                                />
                                <span
                                    >Requires birth details<span
                                        class="block text-xs text-muted-foreground"
                                        >Unknown birth time stays allowed.</span
                                    ></span
                                >
                            </label>
                            <label
                                class="flex items-start gap-2 rounded-xl border border-border p-3 text-sm"
                            >
                                <input
                                    v-model="form.is_featured"
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-[var(--primary)]"
                                />
                                <span
                                    >Featured<span
                                        class="block text-xs text-muted-foreground"
                                        >Highlighted on landing pages.</span
                                    ></span
                                >
                            </label>
                        </div>
                    </div>
                </Panel>

                <Panel
                    id="pricing"
                    title="Pricing and policy"
                    description="Fixed packages show an exact price; quote services are priced per request by an operator."
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <fieldset class="grid gap-2 sm:col-span-2">
                            <legend class="mb-1 text-sm font-medium">
                                Pricing type
                            </legend>
                            <div class="flex flex-wrap gap-2">
                                <label
                                    v-for="option in [
                                        {
                                            value: 'fixed',
                                            label: 'Fixed package price',
                                        },
                                        {
                                            value: 'quote',
                                            label: 'Quote after review',
                                        },
                                    ]"
                                    :key="option.value"
                                    class="inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-full border px-3 text-sm has-[:checked]:border-primary/50 has-[:checked]:bg-primary/15 has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                                >
                                    <input
                                        v-model="form.pricing_type"
                                        type="radio"
                                        name="pricing_type"
                                        :value="option.value"
                                        class="accent-[var(--primary)]"
                                    />
                                    {{ option.label }}
                                </label>
                            </div>
                        </fieldset>
                        <FormField
                            v-if="form.pricing_type === 'fixed'"
                            id="price"
                            label="Price (₹, incl. listed inclusions)"
                            required
                            :error="form.errors.price_rupees"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="price"
                                    v-model="form.price_rupees"
                                    type="number"
                                    min="1"
                                    step="0.01"
                                    inputmode="decimal"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="price_note"
                            label="Price note"
                            hint="e.g. “Materials quoted separately”"
                            :error="form.errors.price_note"
                        >
                            <Input id="price_note" v-model="form.price_note" />
                        </FormField>
                        <FormField
                            id="platform_fee"
                            label="Platform fee (₹)"
                            hint="Pre-filled on each offer. 0 for none."
                            :error="form.errors.platform_fee_rupees"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="platform_fee"
                                    v-model="form.platform_fee_rupees"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="materials_fee"
                            label="Materials / samagri (₹)"
                            hint="Typical materials charge; leave blank if included."
                            :error="form.errors.materials_fee_rupees"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="materials_fee"
                                    v-model="form.materials_fee_rupees"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="tax_percent"
                            label="Tax rate (%)"
                            hint="Applied to the offer subtotal as a suggestion; operators can adjust."
                            :error="form.errors.tax_percent"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="tax_percent"
                                    v-model="form.tax_percent"
                                    type="number"
                                    min="0"
                                    max="40"
                                    step="0.01"
                                    inputmode="decimal"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="policy"
                            label="Cancellation policy"
                            class="sm:col-span-2"
                            hint="Required before publishing. Bookings store the accepted policy version."
                            :error="form.errors.policy_version_id"
                        >
                            <NativeSelect
                                id="policy"
                                v-model="form.policy_version_id"
                                :options="options.policies"
                                placeholder="Not selected"
                            />
                        </FormField>
                    </div>
                </Panel>

                <Panel
                    id="intake-questions"
                    title="Intake questions"
                    description="Extra questions the booking wizard asks for this service. Required answers are checked on submit."
                >
                    <IntakeQuestionsEditor
                        v-model="form.intake_questions"
                        :errors="formErrors"
                    />
                </Panel>

                <Panel
                    id="eligibility"
                    title="Eligibility"
                    description="Shown to devotees before they enter details. Participant limits are enforced for poojas."
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="min_participants"
                            label="Minimum participants"
                            :error="formErrors['eligibility.min_participants']"
                        >
                            <Input
                                id="min_participants"
                                v-model="form.eligibility.min_participants"
                                type="number"
                                min="1"
                                max="50"
                                inputmode="numeric"
                            />
                        </FormField>
                        <FormField
                            id="max_participants"
                            label="Maximum participants"
                            :error="formErrors['eligibility.max_participants']"
                        >
                            <Input
                                id="max_participants"
                                v-model="form.eligibility.max_participants"
                                type="number"
                                min="1"
                                max="50"
                                inputmode="numeric"
                            />
                        </FormField>
                        <label
                            class="inline-flex min-h-9 items-center gap-2 text-sm sm:col-span-2"
                        >
                            <input
                                v-model="form.eligibility.adults_only"
                                type="checkbox"
                                class="size-4 accent-[var(--primary)]"
                            />
                            Adults only (participants must be 18 or older)
                        </label>
                        <FormField
                            id="eligibility_notes"
                            label="Eligibility notes"
                            class="sm:col-span-2"
                            :error="formErrors['eligibility.notes']"
                        >
                            <TextArea
                                id="eligibility_notes"
                                v-model="form.eligibility.notes"
                                :rows="2"
                            />
                        </FormField>
                    </div>
                </Panel>

                <Panel
                    id="telugu"
                    title="Telugu content"
                    description="Shown on Telugu pages once saved (approved on save, recorded in the change history). Blank fields fall back to English."
                >
                    <div class="grid gap-4">
                        <FormField
                            id="translation_te_title"
                            label="Title (Telugu)"
                            :error="formErrors['translation_te.title']"
                        >
                            <Input
                                id="translation_te_title"
                                v-model="form.translation_te.title"
                                lang="te"
                            />
                        </FormField>
                        <FormField
                            id="translation_te_summary"
                            label="Summary (Telugu)"
                            :error="formErrors['translation_te.summary']"
                        >
                            <TextArea
                                id="translation_te_summary"
                                v-model="form.translation_te.summary"
                                lang="te"
                                :rows="2"
                            />
                        </FormField>
                        <FormField
                            id="translation_te_description"
                            label="Description (Telugu)"
                            :error="formErrors['translation_te.description']"
                        >
                            <TextArea
                                id="translation_te_description"
                                v-model="form.translation_te.description"
                                lang="te"
                                :rows="5"
                            />
                        </FormField>
                        <ListEditor
                            id="translation_te_preparation"
                            v-model="form.translation_te.preparation"
                            legend="Preparation (Telugu)"
                            item-label="Step"
                            :error="formErrors['translation_te.preparation']"
                        />
                    </div>
                </Panel>

                <Panel id="presentation" title="Presentation">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="accent"
                            label="Accent colour"
                            hint="Hex, e.g. #FFC53D"
                            :error="form.errors.accent"
                        >
                            <div class="flex gap-2">
                                <Input
                                    id="accent"
                                    v-model="form.accent"
                                    placeholder="#FFC53D"
                                />
                                <span
                                    class="size-9 shrink-0 rounded-md border border-border"
                                    :style="{
                                        background: /^#[0-9a-f]{6}$/i.test(
                                            form.accent,
                                        )
                                            ? form.accent
                                            : 'transparent',
                                    }"
                                    aria-hidden="true"
                                />
                            </div>
                        </FormField>
                        <MediaPicker
                            id="image_path"
                            v-model="form.image_path"
                            class="sm:col-span-2"
                            label="Service image"
                            help="Rights-cleared photo from the media library. It illustrates the kind of service; never imply it shows a specific temple or priest. Leave empty to use the default artwork."
                            :error="form.errors.image_path"
                        />
                    </div>
                </Panel>

                <Panel
                    id="providers"
                    title="Linked providers"
                    description="Only providers whose type serves this domain can be linked."
                >
                    <CheckboxGroup
                        v-model="form.provider_ids"
                        legend="Providers"
                        name="provider_ids"
                        :options="providers"
                        :error="form.errors.provider_ids"
                        empty-text="No providers in this domain yet."
                    />
                </Panel>

                <Panel
                    id="related"
                    title="Related content"
                    description="Festivals this suits, temples and library articles shown as “Related” sections on the public page (and on those pages in return). Only published records appear."
                >
                    <div class="grid gap-5">
                        <RelatedPicker
                            id="related_festival_ids"
                            v-model="form.related_festival_ids"
                            legend="Festivals this suits"
                            :options="options.related.festivals"
                            :error="formErrors.related_festival_ids"
                        />
                        <RelatedPicker
                            id="related_temple_ids"
                            v-model="form.related_temple_ids"
                            legend="Related temples"
                            :options="options.related.temples"
                            :error="formErrors.related_temple_ids"
                        />
                        <RelatedPicker
                            id="related_article_ids"
                            v-model="form.related_article_ids"
                            legend="Library articles explaining it"
                            :options="options.related.articles"
                            :error="formErrors.related_article_ids"
                        />
                    </div>
                </Panel>

                <div
                    class="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center justify-end gap-3 border-t border-border bg-background/90 px-4 py-3 backdrop-blur md:-mx-6 md:px-6"
                >
                    <p
                        v-if="form.hasErrors"
                        class="mr-auto text-sm text-vermilion"
                        role="alert"
                    >
                        Please fix the highlighted fields.
                    </p>
                    <p
                        v-else-if="form.isDirty"
                        class="mr-auto text-sm text-muted-foreground"
                    >
                        Unsaved changes<template v-if="service">
                            · price, duration, lead time, inclusions, modes or
                            policy changes create version
                            {{ service.current_version + 1 }}</template
                        >
                    </p>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{ service ? 'Save service' : 'Create draft' }}
                    </Button>
                </div>
            </form>

            <aside v-if="service" class="flex min-w-0 flex-col gap-6">
                <Panel
                    id="status"
                    title="Publication"
                    description="A reason is recorded for every status change."
                >
                    <div class="grid gap-3 text-sm">
                        <p>
                            Currently <strong>{{ service.status }}</strong
                            >.
                            <span class="text-muted-foreground"
                                >{{ activeBookings }} active booking(s) use this
                                service.</span
                            >
                        </p>
                        <p
                            v-if="!service.policy_version_id"
                            class="flex items-start gap-1.5 text-vermilion"
                        >
                            <Info
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Select a cancellation policy before publishing.
                        </p>
                        <p
                            v-if="!service.providers.length"
                            class="flex items-start gap-1.5 text-warning"
                        >
                            <Info
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            No providers linked — requests cannot be fulfilled.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="service.status !== 'published'"
                                @click="openStatus('published')"
                                >Publish</Button
                            >
                            <Button
                                v-if="service.status === 'published'"
                                variant="outline"
                                @click="openStatus('paused')"
                                >Pause new requests</Button
                            >
                            <Button
                                v-if="service.status !== 'draft'"
                                variant="ghost"
                                @click="openStatus('draft')"
                                >Move to draft</Button
                            >
                        </div>
                    </div>
                </Panel>

                <Panel id="linked" title="Provider readiness" flush>
                    <ul
                        v-if="service.providers.length"
                        class="divide-y divide-border"
                    >
                        <li
                            v-for="provider in service.providers"
                            :key="provider.id"
                            class="flex items-center justify-between gap-3 px-5 py-3 text-sm"
                        >
                            <Link
                                :href="`/admin/providers/${provider.id}`"
                                class="font-medium hover:underline"
                                >{{ provider.name }}</Link
                            >
                            <StatusBadge
                                :tone="
                                    provider.bookable ? 'success' : 'warning'
                                "
                                :label="
                                    provider.bookable
                                        ? 'Bookable'
                                        : provider.verification_label
                                "
                            />
                        </li>
                    </ul>
                    <p v-else class="px-5 py-4 text-sm text-muted-foreground">
                        No providers linked.
                    </p>
                </Panel>

                <Panel id="versions" title="Pricing versions" flush>
                    <ol class="divide-y divide-border">
                        <li
                            v-for="version in versions"
                            :key="version.id"
                            class="flex items-start gap-3 px-5 py-3 text-sm"
                        >
                            <GitCommitVertical
                                class="mt-0.5 size-4 shrink-0 text-gold"
                                aria-hidden="true"
                            />
                            <div class="min-w-0">
                                <p class="font-medium">
                                    v{{ version.version }} ·
                                    {{ version.price_label }}
                                    <span
                                        v-if="
                                            version.version ===
                                            service.current_version
                                        "
                                        class="ml-1 rounded bg-success/15 px-1.5 text-[10px] font-semibold text-success uppercase"
                                        >Current</span
                                    >
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ version.duration_minutes }} min ·
                                    {{ version.author ?? 'System' }} ·
                                    <TimeStamp
                                        :value="version.created_at"
                                        :relative="false"
                                    />
                                </p>
                            </div>
                        </li>
                        <li
                            v-if="!versions.length"
                            class="px-5 py-4 text-sm text-muted-foreground"
                        >
                            No version snapshots recorded.
                        </li>
                    </ol>
                </Panel>

                <Panel id="history" title="Change history" flush>
                    <ol v-if="history.length" class="divide-y divide-border">
                        <li
                            v-for="entry in history"
                            :key="entry.id"
                            class="px-5 py-3 text-sm"
                        >
                            <p class="font-medium">
                                {{
                                    entry.action
                                        .replace('service.', '')
                                        .replace(/_/g, ' ')
                                }}
                            </p>
                            <p
                                v-if="entry.reason"
                                class="text-muted-foreground"
                            >
                                {{ entry.reason }}
                            </p>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ entry.actor ?? 'System' }} ·
                                <TimeStamp
                                    :value="entry.created_at"
                                    :relative="false"
                                />
                            </p>
                        </li>
                    </ol>
                    <p v-else class="px-5 py-4 text-sm text-muted-foreground">
                        No recorded changes yet.
                    </p>
                </Panel>
            </aside>
        </div>

        <ActionDialog
            v-if="service && statusForm.status"
            v-model:open="statusOpen"
            :title="statusCopy[statusForm.status].title"
            :description="statusCopy[statusForm.status].text"
            :submit-label="statusCopy[statusForm.status].submit"
            :destructive="statusForm.status !== 'published'"
            :processing="statusForm.processing"
            @submit="saveStatus"
        >
            <p v-if="domainError" class="text-sm text-vermilion" role="alert">
                {{ domainError }}
            </p>
            <FormField
                id="status_reason"
                label="Reason"
                required
                :error="statusForm.errors.reason"
            >
                <TextArea id="status_reason" v-model="statusForm.reason" />
            </FormField>
        </ActionDialog>
    </div>
</template>
