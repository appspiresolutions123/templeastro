<script setup lang="ts">
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Columns3,
    Download,
    FileWarning,
    RefreshCcw,
    Send,
    ShieldCheck,
    Trash2,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import StatTile from '@/components/admin/StatTile.vue';
import ReasonDialog from '@/components/admin/editorial/ReasonDialog.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useFormat } from '@/composables/useFormat';
import {
    destroy,
    errors as errorsRoute,
    index,
    map as mapRoute,
    publish,
    reject,
    show,
    submit,
} from '@/routes/admin/imports';
import type { ImportRow, ImportSummary } from '@/types/admin-editorial';

type MappingStep = {
    headers: string[];
    fields: { field: string; required: boolean; header: string | null }[];
    samples: Record<string, string[]>;
    mode: 'suggested' | 'confirmed';
};

const props = defineProps<{
    import: ImportSummary;
    columns: string[];
    rows: ImportRow[];
    rowFilter: 'all' | 'errors';
    history: {
        action: string;
        actor: string | null;
        reason: string | null;
        meta: Record<string, unknown> | null;
        at: string | null;
    }[];
    mapping: MappingStep | null;
    can: {
        submit: boolean;
        map: boolean;
        publish: boolean;
        is_creator: boolean;
    };
}>();

const { dateTime } = useFormat();
const record = props.import;

const rejectOpen = ref(false);
const publishOpen = ref(false);
const confirmed = ref(false);
const publishError = ref<string | null>(null);

const doSubmit = () =>
    router.post(submit.url(record.id), {}, { preserveScroll: true });
setLayoutProps({
    breadcrumbs: [
        { title: 'Imports', href: index.url() },
        { title: `Import #${record.id}`, href: `/admin/imports/${record.id}` },
    ],
});

const discardOpen = ref(false);
const discarding = ref(false);
const discard = () =>
    router.delete(destroy.url(record.id), {
        onStart: () => (discarding.value = true),
        onFinish: () => (discarding.value = false),
        onSuccess: () => (discardOpen.value = false),
    });
const doPublish = () =>
    router.post(
        publish.url(record.id),
        { confirm_source: confirmed.value ? 1 : 0 },
        {
            preserveScroll: true,
            onSuccess: () => (publishOpen.value = false),
            onError: (e) =>
                (publishError.value =
                    e.confirm_source ?? e.domain ?? 'Could not publish.'),
        },
    );

const isMapping = computed(() => record.status === 'mapping');
const editingMapping = ref(false);
const showMapping = computed(
    () => props.can.map && (isMapping.value || editingMapping.value),
);

const moreActions = computed<ActionMenuItem[]>(() => [
    ...(record.invalid_count
        ? [
              {
                  label: 'Download error report',
                  icon: Download,
                  href: errorsRoute.url(record.id),
                  external: true,
              },
          ]
        : []),
    ...(props.can.map && !isMapping.value && !editingMapping.value
        ? [
              {
                  label: 'Edit column mapping',
                  icon: Columns3,
                  onSelect: () => (editingMapping.value = true),
              },
          ]
        : []),
    ...(record.status === 'staged' || isMapping.value
        ? [
              {
                  label: 'Discard import…',
                  icon: Trash2,
                  destructive: true,
                  separated: true,
                  onSelect: () => (discardOpen.value = true),
              },
          ]
        : []),
]);

const mappingForm = useForm({
    columns: Object.fromEntries(
        (props.mapping?.fields ?? []).map((f) => [f.field, f.header ?? '']),
    ) as Record<string, string>,
});

const unmappedRequired = computed(
    () =>
        (props.mapping?.fields ?? []).filter(
            (f) => f.required && !mappingForm.columns[f.field],
        ).length,
);

const chosenCount = (header: string) =>
    Object.values(mappingForm.columns).filter((value) => value === header)
        .length;

const mappingError = (field: string) =>
    (mappingForm.errors as Record<string, string | undefined>)[
        `columns.${field}`
    ] ??
    (mappingForm.columns[field] && chosenCount(mappingForm.columns[field]) > 1
        ? 'This file column is also mapped to another field.'
        : undefined);

const samplesFor = (field: string) => {
    const header = mappingForm.columns[field];

    return header
        ? (props.mapping?.samples[header] ?? []).filter(Boolean).join(' · ')
        : '';
};

const unusedHeaders = computed(() =>
    (props.mapping?.headers ?? []).filter(
        (header) =>
            header !== '' &&
            !Object.values(mappingForm.columns).includes(header),
    ),
);

const applyMapping = () =>
    mappingForm
        .transform((data) => ({
            columns: Object.fromEntries(
                Object.entries(data.columns).map(([field, header]) => [
                    field,
                    header === '' ? null : header,
                ]),
            ),
        }))
        .post(mapRoute.url(record.id), {
            preserveScroll: true,
            onSuccess: () => (editingMapping.value = false),
        });

const errorFor = (row: ImportRow, column: string) =>
    row.errors.find((e) => e.column === column)?.message;
const filterHref = (filter: string) =>
    show.url(
        record.id,
        filter === 'errors' ? { query: { rows: 'errors' } } : {},
    );
</script>

<template>
    <Head :title="`Import #${record.id}`" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            :title="`Import #${record.id} · ${record.original_name}`"
        >
            <template #badge>
                <StatusPill :status="record.status" />
            </template>
            <template #meta>
                <div
                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                >
                    <span>{{ record.type_label }} ·</span>
                    <span
                        >Uploaded by {{ record.creator ?? 'unknown' }} ·
                        {{ dateTime(record.created_at) }}</span
                    >
                    <span v-if="record.reviewer"
                        >· reviewed by {{ record.reviewer }}</span
                    >
                </div>
            </template>
            <template #actions>
                <Button
                    v-if="can.submit"
                    class="min-h-11 sm:min-h-9"
                    @click="doSubmit"
                    ><Send class="size-4" /> Submit for review</Button
                >
                <template v-if="record.status === 'in_review'">
                    <Button
                        v-if="can.publish"
                        variant="outline"
                        @click="rejectOpen = true"
                        ><XCircle class="size-4" /> Reject</Button
                    >
                    <Button
                        v-if="can.publish"
                        class="min-h-11 sm:min-h-9"
                        @click="
                            publishOpen = true;
                            confirmed = false;
                            publishError = null;
                        "
                        ><ShieldCheck class="size-4" /> Publish valid
                        rows</Button
                    >
                </template>
                <ActionMenu :items="moreActions" />
            </template>
        </AdminPageHeader>

        <section
            v-if="showMapping && mapping"
            class="flex flex-col gap-4 rounded-2xl border border-gold/40 bg-card p-4 sm:p-5"
            aria-labelledby="mapping-title"
        >
            <div class="flex flex-col gap-1">
                <h2 id="mapping-title" class="text-base font-semibold">
                    Map file columns to template fields
                </h2>
                <p class="text-sm text-muted-foreground">
                    This file's headers differ from the template. We matched
                    columns by name where we could — check each field, choose
                    the column that holds it, then validate. Rows are only
                    checked after you apply the mapping.
                </p>
            </div>

            <InfoCallout
                v-if="mappingForm.errors.columns"
                tone="danger"
                title="Mapping not saved"
                >{{ mappingForm.errors.columns }}</InfoCallout
            >

            <ul
                class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3"
                role="list"
            >
                <li
                    v-for="field in mapping.fields"
                    :key="field.field"
                    class="flex flex-col gap-1.5 rounded-xl border p-3"
                    :class="
                        mappingError(field.field)
                            ? 'border-vermilion/60 bg-vermilion/5'
                            : 'border-border'
                    "
                >
                    <label
                        :for="`map-${field.field}`"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="font-mono font-medium">{{
                            field.field
                        }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                            :class="
                                field.required
                                    ? 'bg-gold/15 text-gold'
                                    : 'bg-muted text-muted-foreground'
                            "
                            >{{
                                field.required ? 'Required' : 'Optional'
                            }}</span
                        >
                    </label>
                    <select
                        :id="`map-${field.field}`"
                        v-model="mappingForm.columns[field.field]"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        :aria-invalid="
                            mappingError(field.field) ? true : undefined
                        "
                        :aria-describedby="`map-${field.field}-hint`"
                    >
                        <option value="">
                            {{
                                field.required
                                    ? 'Choose a column…'
                                    : 'Not in this file'
                            }}
                        </option>
                        <option
                            v-for="header in mapping.headers.filter(Boolean)"
                            :key="header"
                            :value="header"
                        >
                            {{ header }}
                        </option>
                    </select>
                    <p
                        :id="`map-${field.field}-hint`"
                        class="truncate text-xs"
                        :class="
                            mappingError(field.field)
                                ? 'text-vermilion'
                                : 'text-muted-foreground'
                        "
                    >
                        {{
                            mappingError(field.field) ??
                            (samplesFor(field.field)
                                ? `e.g. ${samplesFor(field.field)}`
                                : field.required
                                  ? 'Required on every row.'
                                  : 'Left blank on every row.')
                        }}
                    </p>
                </li>
            </ul>

            <p
                v-if="unusedHeaders.length"
                class="text-xs text-muted-foreground"
            >
                Ignored file columns:
                <span class="font-mono">{{ unusedHeaders.join(', ') }}</span>
            </p>

            <div
                class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4"
            >
                <p
                    v-if="unmappedRequired"
                    class="mr-auto text-sm text-warning"
                    role="status"
                >
                    {{ unmappedRequired }} required field{{
                        unmappedRequired === 1 ? '' : 's'
                    }}
                    still unmapped.
                </p>
                <Button
                    v-if="!isMapping"
                    variant="ghost"
                    @click="editingMapping = false"
                    >Cancel</Button
                >
                <Button
                    class="min-h-11 sm:min-h-9"
                    :disabled="mappingForm.processing || unmappedRequired > 0"
                    @click="applyMapping"
                    ><CheckCircle2 class="size-4" /> Apply mapping and
                    validate</Button
                >
            </div>
        </section>

        <div v-if="!isMapping" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <StatTile
                label="Rows"
                :value="record.row_count"
                :icon="FileWarning"
            />
            <StatTile
                label="Valid"
                :value="record.valid_count"
                tone="green"
                :icon="CheckCircle2"
            />
            <StatTile
                label="Invalid (blocked)"
                :value="record.invalid_count"
                tone="red"
                :icon="XCircle"
            />
            <StatTile
                label="New versions"
                :value="record.replacements"
                tone="gold"
                :icon="RefreshCcw"
                hint="Existing days replaced after approval"
            />
        </div>

        <InfoCallout
            v-if="record.status === 'staged' && !record.valid_count"
            tone="danger"
            title="No valid rows"
            >Fix the errors in your file and upload it again. Download the error
            report for every problem by line.</InfoCallout
        >
        <InfoCallout v-else-if="record.status === 'staged'" tone="info"
            >Review the preview. Submitting sends only valid rows to a reviewer;
            invalid rows are never published.</InfoCallout
        >
        <InfoCallout
            v-if="record.status === 'in_review' && can.is_creator"
            tone="gold"
            title="Waiting for another reviewer"
            >You uploaded this import, so a different reviewer must publish
            it.</InfoCallout
        >
        <InfoCallout
            v-if="record.status === 'published'"
            tone="success"
            :title="`Published ${dateTime(record.published_at)}`"
            >{{ record.valid_count }} rows are live;
            {{ record.invalid_count }} invalid rows were skipped.</InfoCallout
        >

        <section
            v-if="!isMapping"
            class="flex flex-col gap-3"
            aria-labelledby="preview-title"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="preview-title" class="text-base font-semibold">
                    Row preview
                </h2>
                <nav
                    class="flex gap-1 rounded-lg border border-border p-1 text-sm"
                    aria-label="Rows"
                >
                    <Link
                        :href="filterHref('all')"
                        preserve-scroll
                        class="rounded-md px-3 py-1"
                        :class="
                            rowFilter === 'all'
                                ? 'bg-muted font-semibold'
                                : 'text-muted-foreground'
                        "
                        :aria-current="rowFilter === 'all' ? 'page' : undefined"
                        >All rows</Link
                    >
                    <Link
                        :href="filterHref('errors')"
                        preserve-scroll
                        class="rounded-md px-3 py-1"
                        :class="
                            rowFilter === 'errors'
                                ? 'bg-muted font-semibold'
                                : 'text-muted-foreground'
                        "
                        :aria-current="
                            rowFilter === 'errors' ? 'page' : undefined
                        "
                        >Errors only</Link
                    >
                </nav>
            </div>
            <p
                v-if="!rows.length"
                class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
            >
                No rows to show.
            </p>
            <div
                v-else
                class="overflow-x-auto rounded-2xl border border-border bg-card"
                tabindex="0"
                role="region"
                aria-label="Import rows (scrolls horizontally)"
            >
                <table class="w-full min-w-max text-xs">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th
                                scope="col"
                                class="sticky left-0 bg-muted px-3 py-2 font-medium"
                            >
                                Line
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Result
                            </th>
                            <th
                                v-for="column in columns"
                                :key="column"
                                scope="col"
                                class="px-3 py-2 font-mono font-medium"
                            >
                                {{ column }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="row in rows"
                            :key="row.line"
                            :class="row.errors.length ? 'bg-vermilion/5' : ''"
                        >
                            <th
                                scope="row"
                                class="sticky left-0 bg-card px-3 py-2 text-left font-mono"
                            >
                                {{ row.line }}
                            </th>
                            <td class="max-w-xs px-3 py-2">
                                <span
                                    v-if="row.errors.length"
                                    class="inline-flex items-center gap-1 font-semibold text-vermilion"
                                    ><XCircle class="size-3.5" />
                                    {{ row.errors.length }} error{{
                                        row.errors.length === 1 ? '' : 's'
                                    }}</span
                                >
                                <span
                                    v-else-if="row.action === 'new_version'"
                                    class="inline-flex items-center gap-1 font-semibold text-gold"
                                    ><RefreshCcw class="size-3.5" /> New
                                    version</span
                                >
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 font-semibold text-success"
                                    ><CheckCircle2 class="size-3.5" />
                                    Valid</span
                                >
                                <ul
                                    v-if="row.errors.length"
                                    class="mt-1 list-disc pl-4 text-vermilion"
                                >
                                    <li
                                        v-for="(error, i) in row.errors"
                                        :key="i"
                                    >
                                        <span class="font-mono">{{
                                            error.column
                                        }}</span
                                        >: {{ error.message }}
                                    </li>
                                </ul>
                                <p
                                    v-for="(w, i) in row.warnings"
                                    :key="`w${i}`"
                                    class="mt-1 flex items-start gap-1 text-warning"
                                >
                                    <AlertTriangle
                                        class="mt-0.5 size-3 shrink-0"
                                    />{{ w }}
                                </p>
                            </td>
                            <td
                                v-for="column in columns"
                                :key="column"
                                class="px-3 py-2 whitespace-nowrap"
                                :class="
                                    errorFor(row, column)
                                        ? 'font-semibold text-vermilion underline decoration-dotted'
                                        : ''
                                "
                                :title="errorFor(row, column)"
                            >
                                {{ row.data[column] || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="rows.length >= 500" class="text-xs text-muted-foreground">
                Showing the first 500 rows. Download the error report for the
                full list of problems.
            </p>
        </section>

        <section
            class="rounded-2xl border border-border bg-card p-4"
            aria-labelledby="history-title"
        >
            <h2 id="history-title" class="mb-3 text-base font-semibold">
                History
            </h2>
            <ol class="flex flex-col gap-2 text-sm">
                <li
                    v-for="(event, i) in history"
                    :key="i"
                    class="flex flex-wrap gap-x-2 border-l-2 border-primary/40 pl-3"
                >
                    <span class="font-medium">{{
                        event.action.replace('import.', '').replace('_', ' ')
                    }}</span>
                    <span class="text-muted-foreground"
                        >by {{ event.actor ?? 'system' }} ·
                        {{ dateTime(event.at) }}</span
                    >
                    <span v-if="event.reason" class="w-full text-xs"
                        >“{{ event.reason }}”</span
                    >
                </li>
            </ol>
        </section>

        <ReasonDialog
            v-model:open="rejectOpen"
            title="Reject this import"
            description="Nothing is published. The uploader sees your reason in the history."
            :url="reject.url(record.id)"
            confirm-label="Reject import"
            destructive
        />

        <Dialog v-model:open="publishOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Publish {{ record.valid_count }} valid
                        rows</DialogTitle
                    >
                    <DialogDescription
                        >{{ record.invalid_count }} invalid rows stay blocked.
                        {{ record.replacements }} existing records become new
                        versions.</DialogDescription
                    >
                </DialogHeader>
                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="confirmed"
                        type="checkbox"
                        class="mt-0.5 size-4 accent-[var(--primary)]"
                    />
                    I confirmed the source permission and compared sample
                    records against the approved source.
                </label>
                <p
                    v-if="publishError"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ publishError }}
                </p>
                <DialogFooter class="gap-2">
                    <Button variant="outline" @click="publishOpen = false"
                        >Cancel</Button
                    >
                    <Button :disabled="!confirmed" @click="doPublish"
                        >Publish</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ActionDialog
            v-model:open="discardOpen"
            title="Discard this import?"
            description="The staged rows are deleted. Nothing has been published."
            submit-label="Discard import"
            destructive
            :processing="discarding"
            @submit="discard"
        />
    </div>
</template>
