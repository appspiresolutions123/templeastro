<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarClock,
    CheckCircle2,
    Circle,
    Lock,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Admin/Operations/ProviderController';
import {
    approve,
    publish,
    reinstate,
    submit,
    suspend,
    unpublish,
} from '@/actions/App/Http/Controllers/Admin/Operations/ProviderLifecycleController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import MediaPicker from '@/components/admin/MediaPicker.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import KeyValueList from '@/components/admin/ops/KeyValueList.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import PartnerAccessPanel from '@/components/admin/ops/providers/PartnerAccessPanel.vue';
import TagInput from '@/components/admin/ops/providers/TagInput.vue';
import type {
    AuditEntry,
    BookingRow,
    PartnerAccess,
    ProviderDetail,
    ProviderFormOptions,
} from '@/components/admin/ops/providers/types';
import TextArea from '@/components/admin/ops/TextArea.vue';
import TimeStamp from '@/components/admin/ops/TimeStamp.vue';
import { useUnsavedChanges } from '@/components/admin/ops/useUnsavedChanges';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';

const props = defineProps<{
    provider: ProviderDetail | null;
    upcomingBookings: BookingRow[];
    history: AuditEntry[];
    options: ProviderFormOptions;
    canApprove: boolean;
    isOwnSubmission: boolean;
    partnerAccess: PartnerAccess | null;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Providers', href: '/admin/providers' }] },
});

const { date, appointment } = useFormat();
const isNew = computed(() => props.provider === null);
const p = props.provider;

const form = useForm({
    type: p?.type ?? 'priest',
    name: p?.name ?? '',
    slug: p?.slug ?? '',
    headline: p?.headline ?? '',
    bio: p?.bio ?? '',
    languages: p?.languages ?? (['Telugu'] as string[]),
    specializations: p?.specializations ?? ([] as string[]),
    traditions: p?.traditions ?? ([] as string[]),
    credentials: (p?.credentials ?? []).map((c) => ({
        title: c.title,
        issuer: c.issuer ?? '',
        year: c.year ?? '',
    })) as { title: string; issuer: string; year: string | number }[],
    experience_years: (p?.experience_years ?? '') as number | string,
    city_id: (p?.city_id ?? '') as number | string,
    service_city_ids: p?.service_city_ids ?? ([] as number[]),
    delivery_modes: p?.delivery_modes ?? (['home'] as string[]),
    timezone: p?.timezone ?? 'Asia/Kolkata',
    accent: p?.accent ?? '',
    photo_path: (p?.photo_path ?? null) as string | null,
    contact_email: p?.contact_email ?? '',
    contact_phone: p?.contact_phone ?? '',
    consent_recorded: p ? p.consent_recorded_at !== null : false,
    evidence_notes: p?.evidence_notes ?? '',
    private_notes: p?.private_notes ?? '',
    service_ids: p?.service_ids ?? ([] as number[]),
    translation_te: {
        name: p?.translation_te?.name ?? '',
        headline: p?.translation_te?.headline ?? '',
        bio: p?.translation_te?.bio ?? '',
    },
});

const domainForType = computed(
    () =>
        props.options.types.find((t) => t.value === form.type)?.domain ??
        'pooja',
);
const serviceOptions = computed(() =>
    props.options.services
        .filter((s) => s.domain === domainForType.value)
        .map((s) => ({
            value: s.value,
            label: s.label,
            hint: s.status !== 'published' ? `(${s.status})` : undefined,
        })),
);
const serviceCityOptions = computed(() =>
    props.options.cities.map((c) => ({
        value: c.value,
        label: c.label,
        hint: c.service_zone ? undefined : '(not a zone)',
    })),
);

watch(
    () => form.type,
    () => {
        const allowed = new Set(serviceOptions.value.map((s) => s.value));
        form.service_ids = form.service_ids.filter((id) => allowed.has(id));
    },
);

useUnsavedChanges(() => form.isDirty && !form.processing);

const sections = computed(() => [
    { id: 'profile', label: 'Profile' },
    { id: 'credentials', label: 'Credentials' },
    { id: 'telugu', label: 'Telugu' },
    { id: 'coverage', label: 'Coverage & services' },
    { id: 'private', label: 'Private data' },
    ...(props.provider
        ? [
              { id: 'lifecycle', label: 'Verification' },
              ...(props.partnerAccess
                  ? [{ id: 'partner-portal', label: 'Partner portal' }]
                  : []),
              { id: 'upcoming', label: 'Assignments' },
              { id: 'history', label: 'History' },
          ]
        : []),
]);

const addCredential = () =>
    form.credentials.push({ title: '', issuer: '', year: '' });
const removeCredential = (i: number) => form.credentials.splice(i, 1);

const save = () => {
    form.transform((data) => ({
        ...data,
        experience_years:
            data.experience_years === '' ? null : data.experience_years,
        city_id: data.city_id === '' ? null : data.city_id,
        photo_path: data.photo_path === '' ? null : data.photo_path,
        credentials: data.credentials.map((c) => ({
            ...c,
            year: c.year === '' ? null : c.year,
        })),
    }));

    if (props.provider) {
        form.put(update.url(props.provider.id), { preserveScroll: true });
    } else {
        form.post(store.url());
    }
};

/* Lifecycle dialogs */
const approveOpen = ref(false);
const suspendOpen = ref(false);
const reinstateOpen = ref(false);
const unpublishOpen = ref(false);

const approveForm = useForm({
    verification_method:
        p?.verification_method ?? 'Document review and reference call',
    verification_scope: p?.verification_scope ?? '',
    verification_expires_at: '',
    note: '',
});
const reasonForm = useForm({ reason: '' });

const runApprove = () =>
    approveForm.post(approve.url(p!.id), {
        preserveScroll: true,
        onSuccess: () => (approveOpen.value = false),
    });
const runReason = (action: 'suspend' | 'reinstate' | 'unpublish') => {
    const url = {
        suspend: suspend.url(p!.id),
        reinstate: reinstate.url(p!.id),
        unpublish: unpublish.url(p!.id),
    }[action];

    reasonForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            suspendOpen.value =
                reinstateOpen.value =
                unpublishOpen.value =
                    false;
            reasonForm.reset();
        },
    });
};

const busy = ref(false);
const simple = (url: string) =>
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );

/* Read the live prop (not the initial snapshot) so saving or submitting updates these at once. */
const status = computed(() => props.provider?.verification_status ?? 'draft');
const readyToSubmit = computed(
    () =>
        !!props.provider?.consent_recorded_at &&
        !!props.provider?.evidence_notes,
);

const verificationFacts = computed(() => {
    const current = props.provider;

    return current
        ? [
              {
                  key: 'submitted_by',
                  label: 'Submitted by',
                  value: current.submitted_by
                      ? `${current.submitted_by} · ${date(current.submitted_at)}`
                      : null,
              },
              {
                  key: 'method',
                  label: 'Method',
                  value: current.verification_method,
              },
              {
                  key: 'verifier',
                  label: 'Verified by',
                  value: current.verifier,
              },
              {
                  key: 'verified_at',
                  label: 'Verified on',
                  value: date(current.verified_at),
              },
              {
                  key: 'expires',
                  label: 'Evidence expires',
                  value: date(current.verification_expires_at),
              },
              {
                  key: 'consent',
                  label: 'Consent recorded',
                  value: current.consent_recorded_at
                      ? date(current.consent_recorded_at)
                      : 'Not recorded',
              },
          ]
        : [];
});

const actionLabel = (action: string) =>
    action.replace('provider.', '').replace(/_/g, ' ');
</script>

<template>
    <Head :title="provider ? provider.name : 'New provider'" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="provider ? provider.name : 'New provider'"
            :description="
                provider
                    ? undefined
                    : 'Create a private draft. It goes live only after verification, approval and publication.'
            "
        >
            <template v-if="provider" #badge>
                <StatusBadge
                    :tone="provider.verification_tone"
                    :label="provider.verification_label"
                />
                <StatusBadge
                    v-if="provider.is_published"
                    tone="success"
                    label="Published"
                />
                <StatusBadge
                    v-if="!provider.bookable"
                    tone="warning"
                    label="No new assignments"
                />
            </template>
            <template v-if="provider" #meta>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ provider.type_label
                    }}<template v-if="provider.city">
                        · {{ provider.city }}</template
                    >
                    · {{ provider.services.length }}
                    {{
                        provider.services.length === 1 ? 'service' : 'services'
                    }}
                    <template v-if="provider.has_portal_login">
                        ·
                        {{
                            provider.portal_enabled
                                ? 'Partner portal active'
                                : 'Partner portal off'
                        }}</template
                    >
                </p>
            </template>
            <template v-if="provider" #actions>
                <Button variant="outline" as-child>
                    <Link :href="`/admin/availability?provider=${provider.id}`"
                        ><CalendarClock aria-hidden="true" /> Availability</Link
                    >
                </Button>
            </template>
        </AdminPageHeader>

        <nav
            aria-label="Form sections"
            class="-mx-1 scrollbar-none flex gap-1 overflow-x-auto px-1 text-sm"
        >
            <a
                v-for="section in sections"
                :key="section.id"
                :href="`#${section.id}`"
                class="shrink-0 rounded-full border border-border px-3 py-1 text-muted-foreground transition hover:border-primary/40 hover:text-foreground"
                >{{ section.label }}</a
            >
        </nav>

        <InfoCallout
            v-if="provider?.evidence_flag === 'expired'"
            tone="danger"
            title="Verification evidence has expired"
        >
            This provider must not receive new assignments until evidence is
            re-checked. Submit the record for re-verification.
        </InfoCallout>
        <InfoCallout
            v-else-if="provider?.evidence_flag === 'expiring'"
            tone="warning"
            title="Evidence expires soon"
        >
            Evidence expires on {{ date(provider.verification_expires_at) }}.
            Start re-verification before then.
        </InfoCallout>

        <div class="grid gap-6 xl:grid-cols-3">
            <form
                class="flex min-w-0 flex-col gap-6 xl:col-span-2"
                novalidate
                @submit.prevent="save"
            >
                <Panel
                    id="profile"
                    title="Public profile"
                    description="Shown on the site only after approval and publication."
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="type"
                            label="Type"
                            required
                            :error="form.errors.type"
                        >
                            <template #default="{ describedBy, invalid }">
                                <NativeSelect
                                    id="type"
                                    v-model="form.type"
                                    :options="options.types"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="name"
                            label="Name"
                            required
                            :error="form.errors.name"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="name"
                                    v-model="form.name"
                                    autocomplete="off"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="slug"
                            label="URL slug"
                            hint="Leave blank to generate from the name."
                            :error="form.errors.slug"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="slug"
                                    v-model="form.slug"
                                    autocomplete="off"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="experience_years"
                            label="Years of experience"
                            :error="form.errors.experience_years"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="experience_years"
                                    v-model="form.experience_years"
                                    type="number"
                                    min="0"
                                    max="80"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="headline"
                            label="Headline"
                            class="sm:col-span-2"
                            :error="form.errors.headline"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="headline"
                                    v-model="form.headline"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="bio"
                            label="Biography"
                            class="sm:col-span-2"
                            :error="form.errors.bio"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TextArea
                                    id="bio"
                                    v-model="form.bio"
                                    :rows="5"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="languages"
                            label="Languages"
                            hint="Press Enter after each language."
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
                            id="specializations"
                            label="Specializations"
                            :error="form.errors.specializations"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TagInput
                                    id="specializations"
                                    v-model="form.specializations"
                                    :described-by="describedBy"
                                    :invalid="invalid"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="traditions"
                            label="Traditions"
                            :error="form.errors.traditions"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TagInput
                                    id="traditions"
                                    v-model="form.traditions"
                                    :described-by="describedBy"
                                    :invalid="invalid"
                                    :suggestions="[
                                        'Smarta',
                                        'Vaishnava',
                                        'Shaiva',
                                        'Vaikhanasa',
                                    ]"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="accent"
                            label="Accent colour"
                            hint="Hex, e.g. #FFC53D"
                            :error="form.errors.accent"
                        >
                            <template #default="{ describedBy, invalid }">
                                <div class="flex gap-2">
                                    <Input
                                        id="accent"
                                        v-model="form.accent"
                                        placeholder="#FFC53D"
                                        :aria-describedby="describedBy"
                                        :aria-invalid="invalid || undefined"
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
                            </template>
                        </FormField>
                        <MediaPicker
                            id="photo_path"
                            v-model="form.photo_path"
                            class="sm:col-span-2"
                            label="Profile photo"
                            aspect="aspect-square"
                            help="Use a photo the provider consented to. Without a photo the profile shows initials on the accent colour."
                            :error="form.errors.photo_path"
                        />
                    </div>
                </Panel>

                <Panel
                    id="credentials"
                    title="Credentials"
                    description="Training, lineage or certifications shown with the verification scope."
                >
                    <ul v-if="form.credentials.length" class="grid gap-3">
                        <li
                            v-for="(credential, i) in form.credentials"
                            :key="i"
                            class="grid gap-2 rounded-xl border border-border p-3 sm:grid-cols-[2fr_2fr_7rem_auto] sm:items-end"
                        >
                            <FormField
                                :id="`cred-title-${i}`"
                                label="Title"
                                :error="
                                    form.errors[
                                        `credentials.${i}.title` as keyof typeof form.errors
                                    ]
                                "
                            >
                                <Input
                                    :id="`cred-title-${i}`"
                                    v-model="credential.title"
                                />
                            </FormField>
                            <FormField :id="`cred-issuer-${i}`" label="Issuer">
                                <Input
                                    :id="`cred-issuer-${i}`"
                                    v-model="credential.issuer"
                                />
                            </FormField>
                            <FormField
                                :id="`cred-year-${i}`"
                                label="Year"
                                :error="
                                    form.errors[
                                        `credentials.${i}.year` as keyof typeof form.errors
                                    ]
                                "
                            >
                                <Input
                                    :id="`cred-year-${i}`"
                                    v-model="credential.year"
                                    type="number"
                                    inputmode="numeric"
                                />
                            </FormField>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove credential ${i + 1}`"
                                @click="removeCredential(i)"
                            >
                                <Trash2 aria-hidden="true" />
                            </Button>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No credentials recorded yet.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="mt-3"
                        @click="addCredential"
                        ><Plus aria-hidden="true" /> Add credential</Button
                    >
                </Panel>

                <Panel
                    id="telugu"
                    title="Telugu profile"
                    description="Shown on Telugu pages once saved. Leave a field blank to fall back to English."
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="translation_te_name"
                            label="Name (Telugu)"
                            :error="form.errors['translation_te.name']"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="translation_te_name"
                                    v-model="form.translation_te.name"
                                    lang="te"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="translation_te_headline"
                            label="Headline (Telugu)"
                            :error="form.errors['translation_te.headline']"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="translation_te_headline"
                                    v-model="form.translation_te.headline"
                                    lang="te"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="translation_te_bio"
                            label="Biography (Telugu)"
                            class="sm:col-span-2"
                            :error="form.errors['translation_te.bio']"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TextArea
                                    id="translation_te_bio"
                                    v-model="form.translation_te.bio"
                                    lang="te"
                                    :rows="4"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                    </div>
                </Panel>

                <Panel id="coverage" title="Coverage and services">
                    <div class="grid gap-5">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="city_id"
                                label="Base city"
                                :error="form.errors.city_id"
                            >
                                <NativeSelect
                                    id="city_id"
                                    v-model="form.city_id"
                                    :options="options.cities"
                                    placeholder="Not set"
                                />
                            </FormField>
                            <FormField
                                id="timezone"
                                label="Timezone"
                                required
                                hint="Availability is entered in this timezone."
                                :error="form.errors.timezone"
                            >
                                <NativeSelect
                                    id="timezone"
                                    v-model="form.timezone"
                                    :options="
                                        options.timezones.map((tz) => ({
                                            value: tz,
                                            label: tz,
                                        }))
                                    "
                                />
                            </FormField>
                        </div>
                        <CheckboxGroup
                            v-model="form.service_city_ids"
                            legend="Service cities"
                            name="service_city_ids"
                            :options="serviceCityOptions"
                            :error="form.errors.service_city_ids"
                        />
                        <CheckboxGroup
                            v-model="form.delivery_modes"
                            legend="Delivery modes"
                            name="delivery_modes"
                            :options="options.modes"
                            :error="form.errors.delivery_modes"
                        />
                        <CheckboxGroup
                            v-model="form.service_ids"
                            legend="Linked services"
                            name="service_ids"
                            :options="serviceOptions"
                            :error="form.errors.service_ids"
                            empty-text="No services exist in this provider's domain yet."
                        />
                    </div>
                </Panel>

                <Panel
                    id="private"
                    title="Private operations data"
                    description="Never shown publicly. Visible only to staff who manage providers."
                >
                    <template #actions>
                        <span
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                            ><Lock class="size-3.5" aria-hidden="true" />
                            Restricted</span
                        >
                    </template>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="contact_email"
                            label="Contact email"
                            :error="form.errors.contact_email"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="contact_email"
                                    v-model="form.contact_email"
                                    type="email"
                                    autocomplete="off"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="contact_phone"
                            label="Contact phone"
                            :error="form.errors.contact_phone"
                        >
                            <template #default="{ describedBy, invalid }">
                                <Input
                                    id="contact_phone"
                                    v-model="form.contact_phone"
                                    type="tel"
                                    autocomplete="off"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <label
                            class="flex items-start gap-3 rounded-xl border border-border p-3 text-sm sm:col-span-2"
                        >
                            <input
                                v-model="form.consent_recorded"
                                type="checkbox"
                                class="mt-0.5 size-4 accent-[var(--primary)]"
                            />
                            <span>
                                <span class="font-medium"
                                    >Data-sharing consent recorded</span
                                >
                                <span class="block text-muted-foreground">
                                    The provider agreed to their profile,
                                    credentials and contact details being
                                    processed for bookings.
                                    <template
                                        v-if="provider?.consent_recorded_at"
                                    >
                                        Recorded
                                        {{
                                            date(provider.consent_recorded_at)
                                        }}.</template
                                    >
                                </span>
                            </span>
                        </label>
                        <FormField
                            id="evidence_notes"
                            label="Evidence notes"
                            class="sm:col-span-2"
                            hint="Identity and credential evidence reviewed (documents, reference calls). Required before verification."
                            :error="form.errors.evidence_notes"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TextArea
                                    id="evidence_notes"
                                    v-model="form.evidence_notes"
                                    :rows="4"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
                        <FormField
                            id="private_notes"
                            label="Operational notes"
                            class="sm:col-span-2"
                            :error="form.errors.private_notes"
                        >
                            <template #default="{ describedBy, invalid }">
                                <TextArea
                                    id="private_notes"
                                    v-model="form.private_notes"
                                    :rows="3"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid || undefined"
                                />
                            </template>
                        </FormField>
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
                        Unsaved changes
                    </p>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{ isNew ? 'Create draft' : 'Save provider' }}
                    </Button>
                </div>
            </form>

            <aside v-if="provider" class="flex min-w-0 flex-col gap-6">
                <Panel
                    id="lifecycle"
                    title="Verification lifecycle"
                    description="Draft → in review → approved → published."
                >
                    <div class="grid gap-4">
                        <ol class="grid gap-2 text-sm">
                            <li
                                v-for="step in [
                                    {
                                        key: 'draft',
                                        label: 'Draft with evidence and consent',
                                        done:
                                            status !== 'draft' || readyToSubmit,
                                    },
                                    {
                                        key: 'in_review',
                                        label: 'Submitted for verification',
                                        done: [
                                            'in_review',
                                            'approved',
                                            'suspended',
                                        ].includes(status),
                                    },
                                    {
                                        key: 'approved',
                                        label: 'Approved with scope and expiry',
                                        done:
                                            ['approved', 'suspended'].includes(
                                                status,
                                            ) && !!provider.verified_at,
                                    },
                                    {
                                        key: 'published',
                                        label: 'Profile published',
                                        done: provider.is_published,
                                    },
                                ]"
                                :key="step.key"
                                class="flex items-center gap-2"
                            >
                                <CheckCircle2
                                    v-if="step.done"
                                    class="size-4 text-success"
                                    aria-hidden="true"
                                />
                                <Circle
                                    v-else
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span
                                    :class="
                                        step.done ? '' : 'text-muted-foreground'
                                    "
                                    >{{ step.label }}</span
                                >
                                <span class="sr-only">{{
                                    step.done ? '(done)' : '(pending)'
                                }}</span>
                            </li>
                        </ol>

                        <KeyValueList :items="verificationFacts" />
                        <div v-if="provider.verification_scope" class="text-sm">
                            <p
                                class="text-xs tracking-wide text-muted-foreground uppercase"
                            >
                                Verification scope
                            </p>
                            <p class="mt-0.5">
                                {{ provider.verification_scope }}
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="['draft', 'expired'].includes(status)"
                                :disabled="busy || !readyToSubmit"
                                @click="simple(submit.url(provider.id))"
                                >Submit for verification</Button
                            >
                            <Button
                                v-if="
                                    canApprove &&
                                    ['in_review', 'expired'].includes(status)
                                "
                                :disabled="isOwnSubmission"
                                :aria-describedby="
                                    isOwnSubmission
                                        ? 'self-approval-note'
                                        : undefined
                                "
                                @click="approveOpen = true"
                                >Approve verification</Button
                            >
                            <Button
                                v-if="
                                    status === 'approved' &&
                                    !provider.is_published
                                "
                                :disabled="busy"
                                @click="simple(publish.url(provider.id))"
                                >Publish profile</Button
                            >
                            <Button
                                v-if="provider.is_published"
                                variant="outline"
                                @click="unpublishOpen = true"
                                >Unpublish</Button
                            >
                            <Button
                                v-if="status !== 'suspended'"
                                variant="destructive"
                                @click="suspendOpen = true"
                                >Suspend</Button
                            >
                            <Button
                                v-else
                                variant="outline"
                                @click="reinstateOpen = true"
                                >Reinstate</Button
                            >
                        </div>
                        <p
                            v-if="
                                ['draft', 'expired'].includes(status) &&
                                !readyToSubmit
                            "
                            class="text-xs text-muted-foreground"
                        >
                            Save consent and evidence notes before submitting
                            for verification.
                        </p>
                        <p
                            v-if="
                                canApprove &&
                                isOwnSubmission &&
                                ['in_review', 'expired'].includes(status)
                            "
                            id="self-approval-note"
                            class="text-xs text-warning"
                        >
                            You submitted this record, so another authorized
                            reviewer must approve it (maker/checker).
                        </p>
                        <p
                            v-if="status === 'in_review' && !canApprove"
                            class="text-xs text-muted-foreground"
                        >
                            Waiting for a staff member with provider-approval
                            permission.
                        </p>
                    </div>
                </Panel>

                <PartnerAccessPanel
                    v-if="partnerAccess"
                    :provider-id="provider.id"
                    :provider-name="provider.name"
                    :access="partnerAccess"
                />

                <Panel
                    id="upcoming"
                    title="Upcoming assignments"
                    :description="
                        provider.bookable
                            ? 'Open offers and confirmed bookings with this provider.'
                            : 'These bookings need reassignment because the provider cannot take work.'
                    "
                    flush
                >
                    <ul
                        v-if="upcomingBookings.length"
                        class="divide-y divide-border"
                    >
                        <li
                            v-for="booking in upcomingBookings"
                            :key="booking.id"
                            class="flex items-start justify-between gap-3 px-5 py-3 text-sm"
                        >
                            <div class="min-w-0">
                                <Link
                                    :href="`/admin/bookings/${booking.id}`"
                                    class="font-medium hover:underline"
                                    >{{ booking.reference }}</Link
                                >
                                <p class="truncate text-muted-foreground">
                                    {{ booking.service }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        booking.scheduled_start
                                            ? appointment(
                                                  booking.scheduled_start,
                                                  booking.timezone,
                                              )
                                            : 'Time not yet confirmed'
                                    }}
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <StatusBadge
                                    :tone="booking.tone"
                                    :label="booking.status_label"
                                />
                                <span
                                    v-if="!provider.bookable"
                                    class="inline-flex items-center gap-1 text-xs font-medium text-vermilion"
                                    ><AlertTriangle
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                    Reassign</span
                                >
                            </div>
                        </li>
                    </ul>
                    <p v-else class="px-5 py-4 text-sm text-muted-foreground">
                        No upcoming offers or bookings for this provider.
                    </p>
                </Panel>

                <Panel id="history" title="History" flush>
                    <ol v-if="history.length" class="divide-y divide-border">
                        <li
                            v-for="entry in history"
                            :key="entry.id"
                            class="px-5 py-3 text-sm"
                        >
                            <p class="font-medium capitalize">
                                {{ actionLabel(entry.action) }}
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

        <template v-if="provider">
            <ActionDialog
                v-model:open="approveOpen"
                title="Approve verification"
                description="Record how the evidence was checked, what the approval covers and when it expires."
                submit-label="Approve"
                :processing="approveForm.processing"
                @submit="runApprove"
            >
                <FormField
                    id="verification_method"
                    label="Verification method"
                    required
                    :error="approveForm.errors.verification_method"
                >
                    <Input
                        id="verification_method"
                        v-model="approveForm.verification_method"
                    />
                </FormField>
                <FormField
                    id="verification_scope"
                    label="Scope (services and geography approved)"
                    required
                    :error="approveForm.errors.verification_scope"
                >
                    <TextArea
                        id="verification_scope"
                        v-model="approveForm.verification_scope"
                        :rows="3"
                    />
                </FormField>
                <FormField
                    id="verification_expires_at"
                    label="Evidence expires on"
                    required
                    :error="approveForm.errors.verification_expires_at"
                >
                    <Input
                        id="verification_expires_at"
                        v-model="approveForm.verification_expires_at"
                        type="date"
                    />
                </FormField>
                <FormField
                    id="approve_note"
                    label="Note (optional)"
                    :error="approveForm.errors.note"
                >
                    <Input id="approve_note" v-model="approveForm.note" />
                </FormField>
            </ActionDialog>

            <ActionDialog
                v-model:open="suspendOpen"
                title="Suspend provider"
                :description="`Suspension unpublishes the profile and blocks new assignments. ${upcomingBookings.length} upcoming booking(s) will need reassignment.`"
                submit-label="Suspend"
                destructive
                :processing="reasonForm.processing"
                @submit="runReason('suspend')"
            >
                <FormField
                    id="suspend_reason"
                    label="Reason"
                    required
                    :error="reasonForm.errors.reason"
                >
                    <TextArea id="suspend_reason" v-model="reasonForm.reason" />
                </FormField>
            </ActionDialog>

            <ActionDialog
                v-model:open="reinstateOpen"
                title="Reinstate provider"
                description="The profile stays unpublished until you publish it again. Expired evidence returns the record to re-verification."
                submit-label="Reinstate"
                :processing="reasonForm.processing"
                @submit="runReason('reinstate')"
            >
                <FormField
                    id="reinstate_reason"
                    label="Reason"
                    required
                    :error="reasonForm.errors.reason"
                >
                    <TextArea
                        id="reinstate_reason"
                        v-model="reasonForm.reason"
                    />
                </FormField>
            </ActionDialog>

            <ActionDialog
                v-model:open="unpublishOpen"
                title="Unpublish profile"
                description="The provider disappears from the public site and cannot receive new assignments. Existing bookings are unchanged."
                submit-label="Unpublish"
                :processing="reasonForm.processing"
                @submit="runReason('unpublish')"
            >
                <FormField
                    id="unpublish_reason"
                    label="Reason (optional)"
                    :error="reasonForm.errors.reason"
                >
                    <TextArea
                        id="unpublish_reason"
                        v-model="reasonForm.reason"
                    />
                </FormField>
            </ActionDialog>
        </template>
    </div>
</template>
