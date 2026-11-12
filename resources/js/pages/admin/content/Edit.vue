<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    EyeOff,
    Eye,
    GitCompare,
    History,
    Languages,
    ListChecks,
    Save,
    Send,
    Undo2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import { useUnsavedChanges } from '@/components/admin/ops/useUnsavedChanges';
import MediaPicker from '@/components/admin/MediaPicker.vue';
import BlockEditor from '@/components/admin/editorial/BlockEditor.vue';
import ContentPreview from '@/components/admin/editorial/ContentPreview.vue';
import DiffView from '@/components/admin/editorial/DiffView.vue';
import FormField from '@/components/admin/editorial/FormField.vue';
import NativeSelect from '@/components/admin/editorial/NativeSelect.vue';
import OccurrencesEditor from '@/components/admin/editorial/OccurrencesEditor.vue';
import ReasonDialog from '@/components/admin/editorial/ReasonDialog.vue';
import ReferencesEditor from '@/components/admin/editorial/ReferencesEditor.vue';
import RelatedPicker from '@/components/admin/editorial/RelatedPicker.vue';
import SourcesEditor from '@/components/admin/editorial/SourcesEditor.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import StringListEditor from '@/components/admin/editorial/StringListEditor.vue';
import TextArea from '@/components/admin/editorial/TextArea.vue';
import TierEditor from '@/components/admin/editorial/TierEditor.vue';
import ToggleSwitch from '@/components/admin/editorial/ToggleSwitch.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import {
    edit,
    index,
    submit as submitRoute,
    unpublish,
    update,
} from '@/routes/admin/content';
import { rollback, show as reviewShow } from '@/routes/admin/reviews';
import type {
    BodyBlock,
    ContentRecord,
    ContentType,
    DiffRow,
    HistoryEntry,
    Occurrence,
    Option,
    RelatedOption,
    VersionSummary,
} from '@/types/admin-editorial';

type Values = Record<string, any>;

const props = defineProps<{
    type: ContentType;
    typeLabel: string;
    translatable: string[];
    locale: 'en' | 'te';
    record: ContentRecord;
    values: Values;
    englishValues: Values | null;
    draft: VersionSummary | null;
    pending: VersionSummary[];
    otherDrafts: number;
    history: HistoryEntry[];
    readiness: string[];
    occurrences: Occurrence[] | null;
    options: {
        cities?: Option<number>[];
        categories?: Option<number>[];
        helpCategories?: Option[];
        supportActions?: Option[];
        hasTiers?: boolean;
        nextVersion?: number;
        acceptedBookings?: number;
        related?: Partial<
            Record<
                'temples' | 'festivals' | 'services' | 'articles',
                RelatedOption[]
            >
        >;
    };
    can: { review: boolean };
}>();

const { dateTime, relative } = useFormat();

setLayoutProps({
    breadcrumbs: [
        { title: 'Content', href: index.url() },
        {
            title: props.typeLabel,
            href: index.url({ query: { type: props.type } }),
        },
        {
            title: props.record.title,
            href: edit.url({ type: props.type, id: props.record.id }),
        },
    ],
});

const isEnglish = computed(() => props.locale === 'en');
const editable = (field: string) =>
    isEnglish.value || props.translatable.includes(field);

const initial = (): Values => {
    const v: Values = { ...props.values };

    if (props.type === 'article') {
        v.body = Array.isArray(v.body) ? v.body : [];

        if (isEnglish.value) {
            v.rights = {
                holder: '',
                license: '',
                attribution: '',
                ...v.rights,
            };
            v.references = v.references ?? [];
            v.tags = v.tags ?? [];
            v.type = v.type ?? 'article';
            v.content_nature = v.content_nature ?? 'editorial';
            v.reading_minutes = v.reading_minutes ?? 3;
        }
    }

    if (props.type === 'temple' && isEnglish.value) {
        v.sources = v.sources ?? [];
        v.aliases = v.aliases ?? [];
        v.official_url_verified = !!v.official_url_verified;
    }

    if (props.type === 'festival' && isEnglish.value) {
        v.observances = v.observances ?? [];
    }

    if (props.type === 'policy' && isEnglish.value) {
        v.rules = props.options.hasTiers
            ? { tiers: [], ...v.rules }
            : (v.rules ?? null);
    }

    if (!isEnglish.value) {
        for (const key of Object.keys(v)) {
            if (!props.translatable.includes(key)) {
                delete v[key];
            }
        }
    }

    return v;
};

const form = useForm({
    locale: props.locale as string,
    change_summary: (props.draft?.change_summary ?? '') as string,
    fields: initial(),
});
const errors = computed(() => form.errors as Record<string, string>);
const e = (field: string) => errors.value[`data.${field}`];

const cleanData = (data: Values): Values => {
    const out = { ...data };

    if (Array.isArray(out.body)) {
        out.body = (out.body as BodyBlock[]).map((block) =>
            block.type === 'list'
                ? {
                      ...block,
                      items: (block.items ?? [])
                          .map((i) => i.trim())
                          .filter(Boolean),
                  }
                : block,
        );
    }

    return out;
};

useUnsavedChanges(() => form.isDirty && !form.processing);

const routeArgs = computed(() => ({ type: props.type, id: props.record.id }));
const saveDraft = (then?: () => void) => {
    form.transform((d) => ({
        locale: d.locale,
        change_summary: d.change_summary,
        data: cleanData(d.fields),
    })).put(update.url(routeArgs.value), {
        preserveScroll: true,
        onSuccess: () => then?.(),
    });
};

const submitForReview = () => {
    const send = () =>
        router.post(
            submitRoute.url(routeArgs.value),
            { locale: props.locale },
            { preserveScroll: true },
        );

    if (form.isDirty || !props.draft) {
        saveDraft(send);
    } else {
        send();
    }
};

const panel = ref<'preview' | 'history'>('preview');
const unpublishOpen = ref(false);

const moreActions = computed<ActionMenuItem[]>(() => [
    ...(props.record.status === 'published'
        ? [
              {
                  label: 'View live page',
                  icon: Eye,
                  href: props.record.public_path,
                  external: true,
              },
          ]
        : []),
    ...(props.can.review && props.record.status === 'published'
        ? [
              {
                  label: 'Unpublish…',
                  icon: EyeOff,
                  destructive: true,
                  separated: true,
                  onSelect: () => (unpublishOpen.value = true),
              },
          ]
        : []),
]);
const rollbackTarget = ref<HistoryEntry | null>(null);
const rollbackOpen = ref(false);
const compare = ref<HistoryEntry | null>(null);

const titleField = computed(() =>
    props.type === 'temple' || props.type === 'festival' ? 'name' : 'title',
);
const englishRef = (field: string) => props.englishValues?.[field];
const localeHref = (locale: string) =>
    edit.url(routeArgs.value, locale === 'en' ? {} : { query: { locale } });

const compareRows = computed<DiffRow[]>(() => compare.value?.changes ?? []);

const hasImage = computed(
    () =>
        isEnglish.value &&
        ['temple', 'festival', 'article', 'page'].includes(props.type),
);
const imageHelp = computed(() => {
    switch (props.type) {
        case 'temple':
            return 'Use only a photo of this temple you have rights to, or leave empty.';
        case 'page':
            return 'Optional banner behind the page title. Choose a calm, decorative photo.';
        default:
            return 'Optional. Shown on cards and at the top of the public page.';
    }
});
const isMarkdownType = computed(() =>
    ['help', 'policy', 'page'].includes(props.type),
);
</script>

<template>
    <Head :title="`Edit ${record.title}`" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader :title="record.title">
            <template #badge>
                <StatusPill :status="record.status" />
            </template>
            <template #meta>
                <p
                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                >
                    <span>{{ typeLabel }}</span>
                    <span v-if="record.version"
                        >· Policy v{{ record.version }}</span
                    >
                    <span>· /{{ record.slug }}</span>
                    <span v-if="record.updated_at"
                        >· updated {{ relative(record.updated_at) }}</span
                    >
                    <span v-if="draft && draft.status !== 'returned'"
                        >· your draft v{{ draft.version }} saved
                        {{ relative(draft.updated_at) }}</span
                    >
                </p>
            </template>
            <template #actions>
                <Button
                    variant="outline"
                    :disabled="form.processing"
                    @click="saveDraft()"
                    ><Save class="size-4" /> Save draft</Button
                >
                <Button :disabled="form.processing" @click="submitForReview"
                    ><Send class="size-4" /> Submit for review</Button
                >
                <ActionMenu :items="moreActions" />
            </template>
        </AdminPageHeader>

        <nav
            class="flex w-fit gap-1 rounded-xl border border-border bg-card p-1"
            aria-label="Locale"
        >
            <Link
                v-for="option in [
                    { code: 'en', label: 'English' },
                    { code: 'te', label: 'తెలుగు · Telugu' },
                ]"
                :key="option.code"
                :href="localeHref(option.code)"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-3 text-sm transition"
                :class="
                    locale === option.code
                        ? 'bg-primary text-primary-foreground'
                        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                "
                :aria-current="locale === option.code ? 'page' : undefined"
            >
                <Languages
                    v-if="option.code === 'te'"
                    class="size-4"
                    aria-hidden="true"
                />
                {{ option.label }}
                <span
                    v-if="option.code === 'te' && record.telugu_approved"
                    class="rounded-full bg-success/20 px-1.5 text-[10px] text-success"
                    >approved</span
                >
            </Link>
        </nav>

        <div class="flex flex-col gap-2">
            <InfoCallout
                v-if="draft?.status === 'returned'"
                tone="warning"
                title="Returned by the reviewer"
            >
                {{ draft.review_note }}
            </InfoCallout>
            <InfoCallout
                v-for="p in pending"
                :key="p.id"
                tone="gold"
                :title="`v${p.version} is ${p.status_label.toLowerCase()}`"
            >
                Submitted by {{ p.author ?? 'unknown' }}
                {{ relative(p.submitted_at)
                }}<span v-if="p.scheduled_for">
                    · publishes {{ dateTime(p.scheduled_for) }} IST</span
                >.
                <Link
                    v-if="can.review"
                    :href="reviewShow.url(p.id)"
                    class="ml-1 font-semibold underline"
                    >Open review</Link
                >
            </InfoCallout>
            <InfoCallout v-if="otherDrafts" tone="info"
                >{{ otherDrafts }} other editor{{
                    otherDrafts === 1 ? ' has' : 's have'
                }}
                an open draft for this locale.</InfoCallout
            >
            <InfoCallout
                v-if="type === 'policy'"
                tone="warning"
                title="Policies are versioned"
            >
                Publishing creates v{{ options.nextVersion }} and supersedes the
                current version. {{ options.acceptedBookings }} booking{{
                    options.acceptedBookings === 1 ? '' : 's'
                }}
                accepted on this version keep it unchanged.
            </InfoCallout>
            <InfoCallout v-if="!isEnglish" tone="info">
                Telugu edits translatable fields only; structured data comes
                from English and is reviewed separately.
            </InfoCallout>
        </div>

        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,28rem)]">
            <form
                class="flex min-w-0 flex-col gap-5"
                @submit.prevent="saveDraft()"
            >
                <section
                    v-if="readiness.length"
                    class="rounded-2xl border border-warning/40 bg-warning/5 p-4"
                    aria-labelledby="readiness-title"
                >
                    <h2
                        id="readiness-title"
                        class="mb-2 flex items-center gap-2 text-sm font-semibold"
                    >
                        <ListChecks class="size-4 text-warning" /> Before
                        submitting for review
                    </h2>
                    <ul class="list-disc pl-5 text-sm text-muted-foreground">
                        <li v-for="issue in readiness" :key="issue">
                            {{ issue }}
                        </li>
                    </ul>
                </section>
                <p
                    v-if="errors.domain"
                    class="rounded-xl bg-vermilion/10 p-3 text-sm text-vermilion"
                    role="alert"
                >
                    {{ errors.domain }}
                </p>

                <section
                    class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="basics-title"
                >
                    <h2 id="basics-title" class="text-base font-semibold">
                        Basics
                    </h2>

                    <FormField
                        id="f-title"
                        :label="titleField === 'name' ? 'Name' : 'Title'"
                        :error="e(titleField)"
                        :hint="
                            englishRef(titleField)
                                ? `English: ${englishRef(titleField)}`
                                : undefined
                        "
                        required
                    >
                        <template #default="{ id, describedby, invalid }">
                            <Input
                                :id="id"
                                v-model="form.fields[titleField]"
                                :lang="locale"
                                :aria-describedby="describedby"
                                :aria-invalid="invalid || undefined"
                            />
                        </template>
                    </FormField>

                    <template v-if="type === 'temple' && isEnglish">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="f-local-name"
                                label="Local name"
                                :error="e('local_name')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.local_name"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-deity"
                                label="Presiding deity"
                                :error="e('deity')"
                                required
                            >
                                <template #default="{ id, invalid }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.deity"
                                        :aria-invalid="invalid || undefined"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-tradition"
                                label="Tradition"
                                :error="e('tradition')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.tradition"
                                        placeholder="e.g. Vaishnava"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-category"
                                label="Category"
                                :error="e('category')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.category"
                                        placeholder="e.g. Hill shrine"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-city"
                                label="City"
                                :error="e('city_id')"
                                required
                            >
                                <template #default="{ id, invalid }"
                                    ><NativeSelect
                                        :id="id"
                                        v-model="form.fields.city_id"
                                        :options="options.cities ?? []"
                                        placeholder="Choose a city"
                                        :invalid="invalid"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-address"
                                label="Address"
                                :error="e('address')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.address"
                                /></template>
                            </FormField>
                        </div>
                        <StringListEditor
                            id="f-aliases"
                            v-model="form.fields.aliases"
                            label="Aliases and spellings"
                            placeholder="e.g. Balaji temple"
                            hint="Used for search; never create duplicate listings."
                            :error="e('aliases')"
                        />
                    </template>

                    <template v-if="type === 'festival'">
                        <FormField
                            v-if="isEnglish"
                            id="f-deity"
                            label="Deity"
                            :error="e('deity')"
                        >
                            <template #default="{ id }"
                                ><Input :id="id" v-model="form.fields.deity"
                            /></template>
                        </FormField>
                        <FormField
                            id="f-summary"
                            label="Summary"
                            :error="e('summary')"
                            :hint="
                                englishRef('summary')
                                    ? `English: ${englishRef('summary')}`
                                    : 'One or two sentences, max 500 characters.'
                            "
                        >
                            <template #default="{ id, describedby }"
                                ><TextArea
                                    :id="id"
                                    v-model="form.fields.summary"
                                    :lang="locale"
                                    :rows="2"
                                    :describedby="describedby"
                            /></template>
                        </FormField>
                        <FormField
                            id="f-significance"
                            label="Significance"
                            :error="e('significance')"
                        >
                            <template #default="{ id }"
                                ><TextArea
                                    :id="id"
                                    v-model="form.fields.significance"
                                    :lang="locale"
                                    :rows="5"
                            /></template>
                        </FormField>
                        <StringListEditor
                            v-if="isEnglish"
                            id="f-observances"
                            v-model="form.fields.observances"
                            label="Customary observances"
                            placeholder="Add an observance"
                            multiline
                            :error="e('observances')"
                        />
                    </template>

                    <template v-if="type === 'article'">
                        <div v-if="isEnglish" class="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="f-cat"
                                label="Library category"
                                :error="e('library_category_id')"
                                required
                            >
                                <template #default="{ id, invalid }"
                                    ><NativeSelect
                                        :id="id"
                                        v-model="
                                            form.fields.library_category_id
                                        "
                                        :options="options.categories ?? []"
                                        :invalid="invalid"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-format"
                                label="Format"
                                :error="e('type')"
                            >
                                <template #default="{ id }"
                                    ><NativeSelect
                                        :id="id"
                                        v-model="form.fields.type"
                                        :options="[
                                            {
                                                value: 'article',
                                                label: 'Article',
                                            },
                                            {
                                                value: 'verse',
                                                label: 'Verse / sloka selection',
                                            },
                                        ]"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-nature"
                                label="Content nature"
                                :error="e('content_nature')"
                                hint="Tell readers whether this is a quotation, a translation or editorial interpretation."
                            >
                                <template #default="{ id, describedby }">
                                    <NativeSelect
                                        :id="id"
                                        v-model="form.fields.content_nature"
                                        :describedby="describedby"
                                        :options="[
                                            {
                                                value: 'quotation',
                                                label: 'Quotation',
                                            },
                                            {
                                                value: 'translation',
                                                label: 'Translation',
                                            },
                                            {
                                                value: 'editorial',
                                                label: 'Editorial interpretation',
                                            },
                                        ]"
                                    />
                                </template>
                            </FormField>
                            <FormField
                                id="f-minutes"
                                label="Reading minutes"
                                :error="e('reading_minutes')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.reading_minutes"
                                        type="number"
                                        min="1"
                                        max="120"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-tradition"
                                label="Tradition"
                                :error="e('tradition')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.tradition"
                                /></template>
                            </FormField>
                            <FormField
                                id="f-author"
                                label="Author"
                                :error="e('author_name')"
                            >
                                <template #default="{ id }"
                                    ><Input
                                        :id="id"
                                        v-model="form.fields.author_name"
                                /></template>
                            </FormField>
                        </div>
                        <FormField
                            id="f-summary"
                            label="Summary"
                            :error="e('summary')"
                            :hint="
                                englishRef('summary')
                                    ? `English: ${englishRef('summary')}`
                                    : undefined
                            "
                        >
                            <template #default="{ id, describedby }"
                                ><TextArea
                                    :id="id"
                                    v-model="form.fields.summary"
                                    :lang="locale"
                                    :rows="2"
                                    :describedby="describedby"
                            /></template>
                        </FormField>
                        <StringListEditor
                            v-if="isEnglish"
                            id="f-tags"
                            v-model="form.fields.tags"
                            label="Topic tags"
                            placeholder="e.g. ekadashi"
                            :error="e('tags')"
                        />
                    </template>

                    <FormField
                        v-if="type === 'page'"
                        id="f-slug"
                        label="Address"
                        hint="Set when the page was created and cannot be changed."
                    >
                        <template #default="{ id, describedby }"
                            ><Input
                                :id="id"
                                :model-value="record.public_path"
                                readonly
                                class="bg-muted/40 font-mono text-xs"
                                :aria-describedby="describedby"
                        /></template>
                    </FormField>

                    <template v-if="isMarkdownType">
                        <FormField
                            v-if="type === 'help' && isEnglish"
                            id="f-help-cat"
                            label="Help category"
                            :error="e('category')"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><NativeSelect
                                    :id="id"
                                    v-model="form.fields.category"
                                    :options="options.helpCategories ?? []"
                                    :invalid="invalid"
                            /></template>
                        </FormField>
                        <FormField
                            id="f-summary"
                            label="Summary"
                            :error="e('summary')"
                            :hint="
                                englishRef('summary')
                                    ? `English: ${englishRef('summary')}`
                                    : undefined
                            "
                        >
                            <template #default="{ id, describedby }"
                                ><TextArea
                                    :id="id"
                                    v-model="form.fields.summary"
                                    :lang="locale"
                                    :rows="2"
                                    :describedby="describedby"
                            /></template>
                        </FormField>
                        <FormField
                            v-if="type === 'help' && isEnglish"
                            id="f-action"
                            label="Support action"
                            :error="e('support_action')"
                            hint="Optional next step shown under the article."
                        >
                            <template #default="{ id, describedby }"
                                ><NativeSelect
                                    :id="id"
                                    v-model="form.fields.support_action"
                                    :options="options.supportActions ?? []"
                                    placeholder="None"
                                    :describedby="describedby"
                            /></template>
                        </FormField>
                    </template>
                </section>

                <section
                    v-if="type === 'temple'"
                    class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="visit-title"
                >
                    <h2 id="visit-title" class="text-base font-semibold">
                        Visitor information
                    </h2>
                    <FormField
                        v-for="field in [
                            {
                                key: 'introduction',
                                label: 'Introduction',
                                rows: 4,
                            },
                            {
                                key: 'opening_notes',
                                label: 'Opening notes',
                                rows: 3,
                            },
                            { key: 'etiquette', label: 'Etiquette', rows: 3 },
                            {
                                key: 'accessibility_info',
                                label: 'Accessibility',
                                rows: 3,
                            },
                        ]"
                        :id="`f-${field.key}`"
                        :key="field.key"
                        :label="field.label"
                        :error="e(field.key)"
                        :hint="
                            !isEnglish && englishRef(field.key)
                                ? `English: ${englishRef(field.key)}`
                                : field.key === 'opening_notes'
                                  ? 'Unknown logistics stay unknown — do not guess timings.'
                                  : undefined
                        "
                    >
                        <template #default="{ id, describedby }"
                            ><TextArea
                                :id="id"
                                v-model="form.fields[field.key]"
                                :lang="locale"
                                :rows="field.rows"
                                :describedby="describedby"
                        /></template>
                    </FormField>
                    <div v-if="isEnglish" class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="f-phone"
                            label="Contact phone"
                            :error="e('contact_phone')"
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="form.fields.contact_phone"
                                    type="tel"
                            /></template>
                        </FormField>
                        <FormField
                            id="f-url"
                            label="Official website"
                            :error="e('official_url')"
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.fields.official_url"
                                    type="url"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                    </div>
                    <ToggleSwitch
                        v-if="isEnglish"
                        id="f-url-verified"
                        v-model="form.fields.official_url_verified"
                        label="Official URL verified"
                        description="Only verified URLs are labelled as the temple’s official site."
                    />
                </section>

                <section
                    v-if="type === 'temple' && isEnglish"
                    class="rounded-2xl border border-border bg-card p-4 sm:p-5"
                >
                    <SourcesEditor
                        v-model="form.fields.sources"
                        :errors="errors"
                        prefix="data.sources"
                    />
                </section>

                <section
                    v-if="type === 'article'"
                    class="rounded-2xl border border-border bg-card p-4 sm:p-5"
                >
                    <BlockEditor
                        v-model="form.fields.body"
                        :errors="errors"
                        :lang="locale"
                    />
                </section>

                <section
                    v-if="type === 'article' && isEnglish"
                    class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="rights-title"
                >
                    <h2 id="rights-title" class="text-base font-semibold">
                        Rights and references
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Ancient texts do not make modern translations,
                        recordings or illustrations free to reuse. Record who
                        holds the rights to this edition.
                    </p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="f-rights-holder"
                            label="Rights holder"
                            :error="e('rights.holder')"
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="form.fields.rights.holder"
                            /></template>
                        </FormField>
                        <FormField
                            id="f-rights-license"
                            label="Licence or permission"
                            :error="e('rights.license')"
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="form.fields.rights.license"
                                    placeholder="e.g. Public domain, CC BY 4.0, written permission"
                            /></template>
                        </FormField>
                    </div>
                    <FormField
                        id="f-rights-attribution"
                        label="Attribution line"
                        :error="e('rights.attribution')"
                    >
                        <template #default="{ id }"
                            ><Input
                                :id="id"
                                v-model="form.fields.rights.attribution"
                        /></template>
                    </FormField>
                    <ReferencesEditor
                        v-model="form.fields.references"
                        :errors="errors"
                    />
                </section>

                <section
                    v-if="isMarkdownType"
                    class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-4 sm:p-5"
                >
                    <FormField
                        id="f-body"
                        label="Body (Markdown)"
                        :error="e('body')"
                        hint="Supports ## headings, - lists, **bold**, *italics* and [links](https://…)."
                    >
                        <template #default="{ id, describedby }"
                            ><TextArea
                                :id="id"
                                v-model="form.fields.body"
                                :lang="locale"
                                :rows="16"
                                mono
                                :describedby="describedby"
                        /></template>
                    </FormField>
                    <FormField
                        v-if="type === 'page'"
                        id="f-seo"
                        label="Search description"
                        :error="e('seo_description')"
                        :hint="
                            englishRef('seo_description')
                                ? `English: ${englishRef('seo_description')}`
                                : 'Optional, up to 255 characters. Search engines show it under the title; the summary is used when empty.'
                        "
                    >
                        <template #default="{ id, describedby }"
                            ><TextArea
                                :id="id"
                                v-model="form.fields.seo_description"
                                :lang="locale"
                                :rows="2"
                                :describedby="describedby"
                        /></template>
                    </FormField>
                    <TierEditor
                        v-if="
                            type === 'policy' && isEnglish && options.hasTiers
                        "
                        v-model="form.fields.rules.tiers"
                        :errors="errors"
                    />
                </section>

                <section
                    v-if="hasImage"
                    class="rounded-2xl border border-border bg-card p-4 sm:p-5"
                >
                    <MediaPicker
                        id="f-image"
                        v-model="form.fields.image_path"
                        :label="type === 'page' ? 'Banner image' : 'Image'"
                        :help="imageHelp"
                        :error="e('image_path')"
                    />
                </section>

                <section
                    v-if="isEnglish && options.related"
                    class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="related-title"
                >
                    <div>
                        <h2 id="related-title" class="text-base font-semibold">
                            Related content
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Curated links shown as “Related” sections on the
                            public page, and on each linked page in return. They
                            go live with this version after review. Only
                            published records are ever shown.
                        </p>
                    </div>
                    <RelatedPicker
                        v-if="options.related.festivals"
                        id="f-related-festivals"
                        v-model="form.fields.related_festival_ids"
                        :legend="
                            type === 'temple'
                                ? 'Festivals celebrated here'
                                : 'Related festivals'
                        "
                        :options="options.related.festivals"
                        :error="e('related_festival_ids')"
                    />
                    <RelatedPicker
                        v-if="options.related.services"
                        id="f-related-services"
                        v-model="form.fields.related_service_ids"
                        :legend="
                            type === 'festival'
                                ? 'Recommended poojas and services'
                                : 'Related poojas and services'
                        "
                        :options="options.related.services"
                        :error="e('related_service_ids')"
                    />
                    <RelatedPicker
                        v-if="options.related.temples"
                        id="f-related-temples"
                        v-model="form.fields.related_temple_ids"
                        legend="Related temples"
                        :options="options.related.temples"
                        :error="e('related_temple_ids')"
                    />
                    <RelatedPicker
                        v-if="options.related.articles"
                        id="f-related-articles"
                        v-model="form.fields.related_article_ids"
                        legend="Library articles"
                        :options="options.related.articles"
                        :error="e('related_article_ids')"
                    />
                </section>

                <OccurrencesEditor
                    v-if="type === 'festival' && isEnglish && occurrences"
                    :festival-id="record.id"
                    :occurrences="occurrences"
                    :can-review="can.review"
                />

                <section
                    class="sticky bottom-0 z-10 -mx-1 flex flex-col gap-3 rounded-2xl border border-border bg-card/95 p-4 shadow-[0_-8px_24px_-12px_rgb(0_0_0/0.6)] backdrop-blur sm:p-5"
                    aria-label="Save"
                >
                    <FormField
                        id="f-change"
                        label="Change summary"
                        :error="errors.change_summary"
                        hint="Tell the reviewer what changed and which source you used."
                    >
                        <template #default="{ id, describedby }"
                            ><Input
                                :id="id"
                                v-model="form.change_summary"
                                :aria-describedby="describedby"
                        /></template>
                    </FormField>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <p
                            class="mr-auto text-xs"
                            :class="
                                form.isDirty
                                    ? 'text-warning'
                                    : 'text-muted-foreground'
                            "
                            aria-live="polite"
                        >
                            {{
                                form.isDirty
                                    ? 'Unsaved changes'
                                    : 'No unsaved changes'
                            }}
                        </p>
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="form.processing || !form.isDirty"
                            ><Save class="size-4" /> Save draft</Button
                        >
                        <Button
                            type="button"
                            :disabled="form.processing"
                            @click="submitForReview"
                            ><Send class="size-4" /> Submit for review</Button
                        >
                    </div>
                </section>
            </form>

            <aside
                class="min-w-0 xl:sticky xl:top-4 xl:self-start"
                aria-label="Preview and history"
            >
                <div
                    class="mb-3 flex gap-1 rounded-xl border border-border bg-card p-1"
                    role="tablist"
                >
                    <button
                        v-for="tab in [
                            { key: 'preview', label: 'Preview', icon: Eye },
                            {
                                key: 'history',
                                label: `History (${history.length})`,
                                icon: History,
                            },
                        ]"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="panel === tab.key"
                        class="inline-flex min-h-9 flex-1 items-center justify-center gap-1.5 rounded-lg text-sm transition"
                        :class="
                            panel === tab.key
                                ? 'bg-muted font-semibold'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="panel = tab.key as 'preview' | 'history'"
                    >
                        <component :is="tab.icon" class="size-4" />
                        {{ tab.label }}
                    </button>
                </div>

                <div
                    v-show="panel === 'preview'"
                    role="tabpanel"
                    class="xl:max-h-[calc(100vh-8rem)] xl:overflow-y-auto"
                >
                    <ContentPreview
                        :type="type"
                        :values="
                            isEnglish
                                ? form.fields
                                : {
                                      ...(englishValues ?? {}),
                                      ...Object.fromEntries(
                                          Object.entries(form.fields).filter(
                                              ([, v]) =>
                                                  v !== null &&
                                                  v !== '' &&
                                                  !(
                                                      Array.isArray(v) &&
                                                      !v.length
                                                  ),
                                          ),
                                      ),
                                  }
                        "
                        :locale="locale"
                        :cities="options.cities"
                        :categories="options.categories"
                        :occurrences="occurrences"
                        compact
                    />
                </div>

                <div
                    v-show="panel === 'history'"
                    role="tabpanel"
                    class="flex flex-col gap-2 xl:max-h-[calc(100vh-8rem)] xl:overflow-y-auto"
                >
                    <p
                        v-if="!history.length"
                        class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
                    >
                        No versions yet. Saving a draft creates v1.
                    </p>
                    <article
                        v-for="entry in history"
                        :key="entry.id"
                        class="rounded-xl border border-border bg-card p-3 text-sm"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="font-semibold">
                                v{{ entry.version }}
                                <span
                                    class="text-xs font-normal text-muted-foreground"
                                    >{{ entry.locale.toUpperCase() }}</span
                                >
                            </p>
                            <StatusPill
                                :status="entry.status"
                                :label="entry.status_label"
                            />
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ entry.author ?? 'Unknown' }} ·
                            {{ relative(entry.updated_at) }}
                            <span v-if="entry.reviewer">
                                · reviewed by {{ entry.reviewer }}</span
                            >
                            <span v-if="entry.published_at">
                                · published
                                {{ dateTime(entry.published_at) }}</span
                            >
                        </p>
                        <p v-if="entry.change_summary" class="mt-1 text-xs">
                            {{ entry.change_summary }}
                        </p>
                        <p
                            v-if="entry.review_note"
                            class="mt-1 text-xs text-warning"
                        >
                            Reviewer: {{ entry.review_note }}
                        </p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="compare = entry"
                                ><GitCompare class="size-3.5" />
                                {{ entry.changes.length }} change{{
                                    entry.changes.length === 1 ? '' : 's'
                                }}
                                vs live</Button
                            >
                            <Button
                                v-if="
                                    can.review &&
                                    entry.published_at &&
                                    entry.status !== 'published'
                                "
                                type="button"
                                size="sm"
                                variant="ghost"
                                @click="
                                    rollbackTarget = entry;
                                    rollbackOpen = true;
                                "
                            >
                                <Undo2 class="size-3.5" /> Restore
                            </Button>
                            <Button
                                v-if="
                                    can.review && entry.status === 'in_review'
                                "
                                as-child
                                size="sm"
                                variant="ghost"
                                ><Link :href="reviewShow.url(entry.id)"
                                    >Review</Link
                                ></Button
                            >
                        </div>
                    </article>
                </div>
            </aside>
        </div>

        <ReasonDialog
            v-model:open="unpublishOpen"
            title="Unpublish this record"
            description="The public page is withdrawn immediately. History and versions are kept."
            :url="unpublish.url(routeArgs)"
            confirm-label="Unpublish"
            destructive
        />
        <ReasonDialog
            v-if="rollbackTarget"
            v-model:open="rollbackOpen"
            :title="`Restore v${rollbackTarget.version}`"
            description="Creates a new published version with this content. The current version stays in history."
            :url="rollback.url(rollbackTarget.id)"
            confirm-label="Restore version"
        />

        <Dialog :open="!!compare" @update:open="(v) => !v && (compare = null)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle
                        >v{{ compare?.version }} compared with the live
                        record</DialogTitle
                    >
                    <DialogDescription
                        >{{ compare?.status_label }} ·
                        {{ compare?.locale.toUpperCase() }}</DialogDescription
                    >
                </DialogHeader>
                <DiffView :rows="compareRows" />
            </DialogContent>
        </Dialog>
    </div>
</template>
