<script setup lang="ts">
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarClock,
    CornerUpLeft,
    ShieldAlert,
    Undo2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ContentPreview from '@/components/admin/editorial/ContentPreview.vue';
import DiffView from '@/components/admin/editorial/DiffView.vue';
import FormField from '@/components/admin/editorial/FormField.vue';
import ReasonDialog from '@/components/admin/editorial/ReasonDialog.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import TextArea from '@/components/admin/editorial/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';
import { edit } from '@/routes/admin/content';
import { approve, index, returnMethod, rollback } from '@/routes/admin/reviews';
import type {
    DiffRow,
    ReviewableType,
    ReviewRow,
} from '@/types/admin-editorial';

const props = defineProps<{
    version: ReviewRow & {
        data: Record<string, any>;
        review_note: string | null;
        reviewer: string | null;
        reviewed_at: string | null;
        published_at: string | null;
    };
    diff: DiffRow[];
    readiness: string[];
    englishValues: Record<string, any> | null;
    published: {
        id: number;
        version: number;
        status: string;
        status_label: string;
        published_at: string | null;
        reviewer: string | null;
        change_summary: string | null;
    }[];
    checklist: { key: string; label: string }[];
    record: {
        type: ReviewableType;
        id: number;
        status: string;
        title: string;
    };
}>();

const { dateTime, relative } = useFormat();

setLayoutProps({
    breadcrumbs: [
        { title: 'Review queue', href: index.url() },
        {
            title: props.version.title ?? 'Untitled',
            href: `/admin/reviews/${props.version.id}`,
        },
    ],
});

const form = useForm({
    checklist: Object.fromEntries(
        props.checklist.map((c) => [c.key, false]),
    ) as Record<string, boolean>,
    note: '',
    schedule_at: '',
});

const allTicked = computed(() => Object.values(form.checklist).every(Boolean));
const errors = computed(() => form.errors as Record<string, string>);
const canAct = computed(() => props.version.status === 'in_review');

const submit = () => {
    form.transform((data) => ({
        ...data,
        checklist: Object.fromEntries(
            Object.entries(data.checklist).map(([k, v]) => [k, v ? 1 : 0]),
        ),
        schedule_at: data.schedule_at
            ? new Date(data.schedule_at).toISOString()
            : null,
    })).post(approve.url(props.version.id), { preserveScroll: true });
};

const returnOpen = ref(false);
const rollbackOpen = ref(false);
const rollbackTarget = ref<(typeof props.published)[number] | null>(null);

const editorHref = computed(() =>
    props.record.type === 'placement'
        ? '/admin/homepage'
        : edit.url(
              { type: props.record.type, id: props.record.id },
              props.version.locale === 'en'
                  ? {}
                  : { query: { locale: props.version.locale } },
          ),
);

const previewValues = computed(() =>
    props.version.locale === 'en'
        ? props.version.data
        : { ...props.englishValues, ...props.version.data },
);
</script>

<template>
    <Head :title="`Review ${version.title ?? ''}`" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader :title="version.title ?? 'Untitled'">
            <template #badge>
                <StatusPill
                    :status="version.status"
                    :label="version.status_label"
                />
            </template>
            <template #meta>
                <div
                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                >
                    <span
                        >{{ version.type_label }} · v{{ version.version }} ·
                        {{ version.locale.toUpperCase() }}</span
                    >
                    <span>· by {{ version.author ?? 'unknown' }}</span>
                    <span v-if="version.submitted_at"
                        >· submitted {{ relative(version.submitted_at) }}</span
                    >
                    <span
                        >· live record is
                        <strong>{{ record.status }}</strong></span
                    >
                    <Link
                        :href="editorHref"
                        class="underline-offset-4 hover:text-foreground hover:underline"
                        >Open in editor</Link
                    >
                </div>
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="version.change_summary"
            tone="info"
            title="Author’s change summary"
            >{{ version.change_summary }}</InfoCallout
        >
        <InfoCallout
            v-if="version.is_own && canAct"
            tone="danger"
            title="You wrote this version"
        >
            Authors cannot approve their own changes. Ask another reviewer to
            approve it.
        </InfoCallout>
        <InfoCallout
            v-if="readiness.length"
            tone="warning"
            title="Publication checklist gaps"
        >
            <ul class="list-disc pl-5">
                <li v-for="issue in readiness" :key="issue">{{ issue }}</li>
            </ul>
        </InfoCallout>

        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,24rem)]">
            <div class="flex min-w-0 flex-col gap-5">
                <section
                    class="rounded-2xl border border-border bg-card p-4 sm:p-5"
                    aria-labelledby="diff-title"
                >
                    <h2 id="diff-title" class="mb-3 text-base font-semibold">
                        Change comparison
                    </h2>
                    <DiffView
                        :rows="diff"
                        before-label="Live record"
                        :after-label="`v${version.version}`"
                    />
                </section>
                <section aria-labelledby="preview-title">
                    <h2 id="preview-title" class="mb-3 text-base font-semibold">
                        Preview
                    </h2>
                    <ContentPreview
                        :type="record.type"
                        :values="previewValues"
                        :locale="version.locale"
                    />
                </section>
            </div>

            <aside
                class="flex min-w-0 flex-col gap-4 xl:sticky xl:top-4 xl:self-start"
            >
                <form
                    v-if="canAct"
                    class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-4"
                    @submit.prevent="submit"
                >
                    <h2 class="text-base font-semibold">Reviewer checklist</h2>
                    <fieldset class="flex flex-col gap-2">
                        <legend class="sr-only">Confirm each item</legend>
                        <label
                            v-for="item in checklist"
                            :key="item.key"
                            class="flex items-start gap-2.5 rounded-xl border p-3 text-sm transition"
                            :class="
                                form.checklist[item.key]
                                    ? 'border-success/40 bg-success/5'
                                    : 'border-border'
                            "
                        >
                            <input
                                v-model="form.checklist[item.key]"
                                type="checkbox"
                                class="mt-0.5 size-4 accent-[var(--primary)]"
                                :aria-describedby="
                                    errors[`checklist.${item.key}`]
                                        ? `cl-${item.key}-error`
                                        : undefined
                                "
                            />
                            <span>
                                {{ item.label }}
                                <span
                                    v-if="errors[`checklist.${item.key}`]"
                                    :id="`cl-${item.key}-error`"
                                    class="block text-xs text-vermilion"
                                    >{{ errors[`checklist.${item.key}`] }}</span
                                >
                            </span>
                        </label>
                    </fieldset>
                    <FormField
                        id="approve-note"
                        label="Note for the record"
                        :error="errors.note"
                    >
                        <template #default="{ id }"
                            ><TextArea :id="id" v-model="form.note" :rows="2"
                        /></template>
                    </FormField>
                    <FormField
                        id="approve-schedule"
                        label="Schedule (optional, IST)"
                        :error="errors.schedule_at"
                        hint="Leave empty to publish immediately."
                    >
                        <template #default="{ id, describedby }"
                            ><Input
                                :id="id"
                                v-model="form.schedule_at"
                                type="datetime-local"
                                :aria-describedby="describedby"
                        /></template>
                    </FormField>
                    <p
                        v-if="errors.domain"
                        class="rounded-lg bg-vermilion/10 p-2.5 text-sm text-vermilion"
                        role="alert"
                    >
                        <ShieldAlert class="mr-1 inline size-4" />{{
                            errors.domain
                        }}
                    </p>
                    <Button
                        type="submit"
                        class="min-h-11"
                        :disabled="
                            form.processing || !allTicked || version.is_own
                        "
                    >
                        <component
                            :is="form.schedule_at ? CalendarClock : BadgeCheck"
                            class="size-4"
                        />
                        {{
                            form.schedule_at
                                ? 'Approve and schedule'
                                : 'Approve and publish'
                        }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11"
                        @click="returnOpen = true"
                        ><CornerUpLeft class="size-4" /> Return to
                        author</Button
                    >
                </form>
                <InfoCallout v-else tone="info" :title="version.status_label">
                    <span v-if="version.reviewer"
                        >Reviewed by {{ version.reviewer }}
                        {{ relative(version.reviewed_at) }}.</span
                    >
                    <span v-if="version.review_note">
                        “{{ version.review_note }}”</span
                    >
                    <span v-if="version.scheduled_for">
                        Publishes
                        {{ dateTime(version.scheduled_for) }} IST.</span
                    >
                </InfoCallout>

                <section
                    class="rounded-2xl border border-border bg-card p-4"
                    aria-labelledby="published-title"
                >
                    <h2 id="published-title" class="mb-2 text-sm font-semibold">
                        Published versions
                    </h2>
                    <p
                        v-if="!published.length"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing published yet for this locale.
                    </p>
                    <ul class="flex flex-col gap-2">
                        <li
                            v-for="p in published"
                            :key="p.id"
                            class="flex items-start justify-between gap-2 rounded-xl border border-border p-2.5 text-xs"
                        >
                            <div class="min-w-0">
                                <p class="font-semibold">
                                    v{{ p.version }}
                                    <StatusPill
                                        class="ml-1"
                                        :status="p.status"
                                        :label="p.status_label"
                                    />
                                </p>
                                <p class="text-muted-foreground">
                                    {{ dateTime(p.published_at)
                                    }}<span v-if="p.reviewer">
                                        · {{ p.reviewer }}</span
                                    >
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                :aria-label="`Restore v${p.version}`"
                                @click="
                                    rollbackTarget = p;
                                    rollbackOpen = true;
                                "
                                ><Undo2 class="size-4"
                            /></Button>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>

        <ReasonDialog
            v-model:open="returnOpen"
            title="Return to the author"
            description="The author sees your reason in the editor and can revise and resubmit."
            :url="returnMethod.url(version.id)"
            confirm-label="Return version"
        />
        <ReasonDialog
            v-if="rollbackTarget"
            v-model:open="rollbackOpen"
            :title="`Restore v${rollbackTarget.version}`"
            description="Creates a new published version with this content. Nothing is erased."
            :url="rollback.url(rollbackTarget.id)"
            confirm-label="Restore version"
        />
    </div>
</template>
