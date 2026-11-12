<script setup lang="ts">
/*
 * Annual regional occurrences of a festival. Every year is entered explicitly from
 * the approved source (no rollover); a different reviewer publishes each occurrence.
 */
import { router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, CalendarPlus, Pencil, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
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
import { Input } from '@/components/ui/input';
import { destroy, publish, store, update } from '@/routes/admin/occurrences';
import FormField from './FormField.vue';
import SourcesEditor from './SourcesEditor.vue';
import StatusPill from './StatusPill.vue';
import ToggleSwitch from './ToggleSwitch.vue';
import type { Occurrence, SourceRef } from '@/types/admin-editorial';

const props = defineProps<{
    festivalId: number;
    occurrences: Occurrence[];
    canReview: boolean;
}>();

const page = usePage();
const viewerId = () => page.props.auth?.user?.id;

const editing = ref<Occurrence | null>(null);
const formOpen = ref(false);
const form = useForm({
    year: new Date().getFullYear() + 1,
    region: '',
    convention: '',
    starts_on: '',
    ends_on: '',
    timing_note: '',
    is_primary: true,
    sources: [] as SourceRef[],
});

const openForm = (occurrence: Occurrence | null) => {
    editing.value = occurrence;
    form.clearErrors();

    if (occurrence) {
        form.defaults({
            year: occurrence.year,
            region: occurrence.region,
            convention: occurrence.convention ?? '',
            starts_on: occurrence.starts_on,
            ends_on: occurrence.ends_on ?? '',
            timing_note: occurrence.timing_note ?? '',
            is_primary: occurrence.is_primary,
            sources: occurrence.sources.map((s) => ({ ...s })),
        });
    } else {
        form.defaults({
            year: new Date().getFullYear() + 1,
            region: '',
            convention: '',
            starts_on: '',
            ends_on: '',
            timing_note: '',
            is_primary: true,
            sources: [],
        });
    }

    form.reset();
    formOpen.value = true;
};

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (formOpen.value = false),
    };

    if (editing.value) {
        form.put(update.url(editing.value.id), options);
    } else {
        form.post(store.url(props.festivalId), options);
    }
};

const publishing = ref<Occurrence | null>(null);
const confirmed = ref(false);
const publishError = ref<string | null>(null);

const startPublish = (occurrence: Occurrence) => {
    publishing.value = occurrence;
    confirmed.value = false;
    publishError.value = null;
};

const confirmPublish = () => {
    if (!publishing.value) {
        return;
    }

    router.post(
        publish.url(publishing.value.id),
        { confirm_source: confirmed.value ? 1 : 0 },
        {
            preserveScroll: true,
            onSuccess: () => (publishing.value = null),
            onError: (errors) =>
                (publishError.value =
                    errors.confirm_source ??
                    errors.domain ??
                    'Could not publish.'),
        },
    );
};

const remove = (occurrence: Occurrence) => {
    if (
        window.confirm(
            `Delete the draft ${occurrence.year} ${occurrence.region} occurrence?`,
        )
    ) {
        router.delete(destroy.url(occurrence.id), { preserveScroll: true });
    }
};
</script>

<template>
    <section
        class="flex flex-col gap-4 rounded-2xl border border-border bg-card p-4 sm:p-5"
        aria-labelledby="occurrences-title"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="occurrences-title" class="text-base font-semibold">
                    Occurrences
                </h2>
                <p class="text-sm text-muted-foreground">
                    One row per year, region and convention, each with its own
                    citation. No dates are copied forward from earlier years.
                </p>
            </div>
            <Button type="button" variant="outline" @click="openForm(null)"
                ><CalendarPlus class="size-4" /> Add occurrence</Button
            >
        </div>

        <p
            v-if="!occurrences.length"
            class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
        >
            No occurrences yet. Add the reviewed date for each year and region
            you cover.
        </p>

        <ul
            v-else
            class="flex flex-col divide-y divide-border rounded-xl border border-border"
        >
            <li
                v-for="occurrence in occurrences"
                :key="occurrence.id"
                class="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="min-w-0">
                    <p class="font-medium">
                        {{ occurrence.year }} · {{ occurrence.region }}
                        <span
                            v-if="occurrence.convention"
                            class="text-muted-foreground"
                            >({{ occurrence.convention }})</span
                        >
                        <span
                            v-if="!occurrence.is_primary"
                            class="ml-1 rounded bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground"
                            >variant</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ occurrence.starts_on
                        }}<span v-if="occurrence.ends_on">
                            – {{ occurrence.ends_on }}</span
                        >
                        · {{ occurrence.sources.length }} source{{
                            occurrence.sources.length === 1 ? '' : 's'
                        }}
                        <span v-if="occurrence.reviewer">
                            · reviewed by {{ occurrence.reviewer }}</span
                        >
                    </p>
                    <p
                        v-if="occurrence.timing_note"
                        class="text-xs text-muted-foreground"
                    >
                        {{ occurrence.timing_note }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <StatusPill :status="occurrence.status" />
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        :aria-label="`Edit ${occurrence.year} ${occurrence.region}`"
                        @click="openForm(occurrence)"
                        ><Pencil class="size-4"
                    /></Button>
                    <Button
                        v-if="occurrence.status !== 'published'"
                        type="button"
                        size="sm"
                        variant="ghost"
                        :aria-label="`Delete ${occurrence.year} ${occurrence.region}`"
                        @click="remove(occurrence)"
                        ><Trash2 class="size-4"
                    /></Button>
                    <Button
                        v-if="canReview && occurrence.status !== 'published'"
                        type="button"
                        size="sm"
                        :disabled="occurrence.created_by === viewerId()"
                        :title="
                            occurrence.created_by === viewerId()
                                ? 'You edited this occurrence; another reviewer must publish it.'
                                : undefined
                        "
                        @click="startPublish(occurrence)"
                    >
                        <BadgeCheck class="size-4" /> Publish
                    </Button>
                </div>
            </li>
        </ul>

        <Dialog v-model:open="formOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="flex flex-col gap-4" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{
                            editing ? 'Edit occurrence' : 'Add occurrence'
                        }}</DialogTitle>
                        <DialogDescription>
                            {{
                                editing?.status === 'published'
                                    ? 'Saving withdraws this date until a reviewer publishes it again.'
                                    : 'Saved as a draft. A reviewer checks it against the source before publishing.'
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <FormField
                            id="occ-year"
                            label="Year"
                            :error="form.errors.year"
                            required
                        >
                            <template #default="{ id, describedby, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.year"
                                    type="number"
                                    min="2000"
                                    max="2100"
                                    :aria-describedby="describedby"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="occ-region"
                            label="Region"
                            :error="form.errors.region"
                            required
                            class="sm:col-span-2"
                        >
                            <template #default="{ id, describedby, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.region"
                                    placeholder="e.g. Telangana"
                                    :aria-describedby="describedby"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="occ-convention"
                            label="Calendar convention"
                            :error="form.errors.convention"
                            hint="e.g. amanta, purnimanta, solar"
                        >
                            <template #default="{ id, describedby }"
                                ><Input
                                    :id="id"
                                    v-model="form.convention"
                                    :aria-describedby="describedby"
                            /></template>
                        </FormField>
                        <FormField
                            id="occ-start"
                            label="Starts on"
                            :error="form.errors.starts_on"
                            required
                        >
                            <template #default="{ id, describedby, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.starts_on"
                                    type="date"
                                    :aria-describedby="describedby"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="occ-end"
                            label="Ends on"
                            :error="form.errors.ends_on"
                        >
                            <template #default="{ id, describedby, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.ends_on"
                                    type="date"
                                    :aria-describedby="describedby"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                    </div>
                    <FormField
                        id="occ-note"
                        label="Timing note"
                        :error="form.errors.timing_note"
                        hint="Explain regional variants or tithi-based timing."
                    >
                        <template #default="{ id, describedby }"
                            ><Input
                                :id="id"
                                v-model="form.timing_note"
                                :aria-describedby="describedby"
                        /></template>
                    </FormField>
                    <ToggleSwitch
                        id="occ-primary"
                        v-model="form.is_primary"
                        label="Primary date for this region"
                        description="Turn off for a labelled variant observed by part of the community."
                    />
                    <SourcesEditor
                        v-model="form.sources"
                        :errors="form.errors as Record<string, string>"
                        prefix="sources"
                    />
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="formOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing"
                            >Save draft occurrence</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="!!publishing"
            @update:open="(v) => !v && (publishing = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Publish {{ publishing?.year }} ·
                        {{ publishing?.region }}</DialogTitle
                    >
                    <DialogDescription
                        >You become the recorded reviewer for this
                        date.</DialogDescription
                    >
                </DialogHeader>
                <ul class="rounded-xl border border-border p-3 text-sm">
                    <li v-for="(s, i) in publishing?.sources ?? []" :key="i">
                        {{ s.label }}
                        <span class="text-muted-foreground">· {{ s.url }}</span>
                    </li>
                </ul>
                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="confirmed"
                        type="checkbox"
                        class="mt-0.5 size-4 accent-[var(--primary)]"
                    />
                    I checked the date and convention against the cited source.
                </label>
                <InfoCallout v-if="publishError" tone="danger">{{
                    publishError
                }}</InfoCallout>
                <DialogFooter class="gap-2">
                    <Button variant="outline" @click="publishing = null"
                        >Cancel</Button
                    >
                    <Button :disabled="!confirmed" @click="confirmPublish"
                        >Publish occurrence</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>
