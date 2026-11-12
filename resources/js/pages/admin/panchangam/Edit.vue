<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, Plus, Send, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    destroy,
    publish,
    returnToAuthor,
    store,
    update,
} from '@/actions/App/Http/Controllers/Admin/Editorial/PanchangamController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DiffView from '@/components/admin/editorial/DiffView.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { useUnsavedChanges } from '@/components/admin/ops/useUnsavedChanges';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import type { DiffRow } from '@/types/admin-editorial';

type Limb = { name: string; ends_at: string; next: string };
type Window = {
    kind: string;
    name: string;
    starts: string;
    ends: string;
    note: string;
};
type Values = {
    city_id: number;
    date: string;
    convention: string;
    timezone: string;
    weekday: string;
    sunrise: string;
    sunset: string;
    moonrise: string;
    samvatsara: string;
    ayana: string;
    ritu: string;
    masa: string;
    paksha: string;
    tithi: Limb;
    nakshatra: Limb;
    yoga: Limb;
    karana: Limb;
    windows: Window[];
    notes: string;
    source: string;
    source_rights: string;
};

const props = defineProps<{
    draft: {
        id: number;
        city: string | null;
        date: string;
        convention: string;
        version: number;
        status: string;
        status_label: string;
        author: string | null;
        is_mine: boolean;
        is_update: boolean;
        review_note: string | null;
        reviewer: string | null;
        reviewed_at: string | null;
        submitted_at: string | null;
    } | null;
    values: Values;
    live: {
        id: number;
        status: string;
        version: number;
        source: string;
        reviewed_at: string | null;
        public_url: string | null;
    } | null;
    diff: DiffRow[];
    cities: { value: number; label: string; timezone: string }[];
    conventions: { value: string; label: string }[];
    can: { edit: boolean; review: boolean; is_author: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Panchangam', href: '/admin/panchangam' },
            { title: 'Day' },
        ],
    },
});

const { date } = useFormat();

const limbs = [
    { key: 'tithi', label: 'Tithi' },
    { key: 'nakshatra', label: 'Nakshatra' },
    { key: 'yoga', label: 'Yoga' },
    { key: 'karana', label: 'Karana' },
] as const;

const form = useForm({
    ...(JSON.parse(JSON.stringify(props.values)) as Values),
    change_summary: '',
    submit_for_review: false,
});

const errors = computed(() => form.errors as Record<string, string>);

useUnsavedChanges(() => props.can.edit && form.isDirty && !form.processing);

const cityName = computed(
    () =>
        props.cities.find((c) => c.value === Number(form.city_id))?.label ??
        props.draft?.city ??
        '',
);

watch(
    () => form.city_id,
    (id) => {
        const city = props.cities.find((c) => c.value === Number(id));

        if (city) {
            form.timezone = city.timezone;
        }
    },
);

watch(
    () => form.date,
    (value) => {
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            form.weekday = new Intl.DateTimeFormat('en-US', {
                weekday: 'long',
                timeZone: 'UTC',
            }).format(new Date(`${value}T00:00:00Z`));
        }
    },
);

const addWindow = () =>
    form.windows.push({
        kind: 'inauspicious',
        name: '',
        starts: '',
        ends: '',
        note: '',
    });
const removeWindow = (i: number) => form.windows.splice(i, 1);

const save = (submitForReview: boolean) => {
    form.submit_for_review = submitForReview;
    form.transform((data) => ({
        ...data,
        city_id: Number(data.city_id),
    }));

    if (props.draft) {
        form.put(update.url(props.draft.id), { preserveScroll: true });
    } else {
        form.post(store.url());
    }
};

const returnOpen = ref(false);
const returnForm = useForm({ note: '' });
const runReturn = () =>
    returnForm.post(returnToAuthor.url(props.draft!.id), {
        preserveScroll: true,
        onSuccess: () => (returnOpen.value = false),
    });

const busy = ref(false);
const runPublish = () =>
    router.post(
        publish.url(props.draft!.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
const discardOpen = ref(false);
const discarding = ref(false);
const runDiscard = () =>
    router.delete(destroy.url(props.draft!.id), {
        onStart: () => (discarding.value = true),
        onFinish: () => (discarding.value = false),
        onSuccess: () => (discardOpen.value = false),
    });

const title = computed(() =>
    props.draft
        ? `${cityName.value} · ${date(props.draft.date)}`
        : props.live
          ? `Correct ${cityName.value} · ${date(props.values.date)}`
          : 'New Panchangam day',
);
const statusTone = computed(() =>
    props.draft?.status === 'in_review'
        ? 'info'
        : props.draft?.status === 'returned'
          ? 'warning'
          : props.draft?.status === 'published'
            ? 'success'
            : 'muted',
);
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            :title="title"
            description="Times are local to the city; transitions after midnight carry the next day's date."
        >
            <template #badge>
                <StatusBadge
                    v-if="draft"
                    :tone="statusTone"
                    :label="`${draft.status_label} · v${draft.version}`"
                />
            </template>
            <template #meta>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{
                        live
                            ? `Live: ${live.status} v${live.version}`
                            : 'No live record yet'
                    }}<template v-if="draft?.author">
                        · draft by
                        {{ draft.is_mine ? 'you' : draft.author }}</template
                    >
                </p>
            </template>
            <template v-if="live?.public_url" #actions>
                <Button variant="outline" as-child>
                    <a :href="live.public_url" target="_blank" rel="noopener"
                        ><ExternalLink aria-hidden="true" /> Public page</a
                    >
                </Button>
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="draft?.status === 'returned' && draft.review_note"
            tone="warning"
            :title="`Returned by ${draft.reviewer ?? 'a reviewer'}`"
        >
            {{ draft.review_note }}
        </InfoCallout>
        <InfoCallout
            v-else-if="draft?.status === 'in_review' && can.is_author"
            tone="info"
            title="Waiting for review"
        >
            A different reviewer must publish this draft. The live record is
            unchanged until then.
        </InfoCallout>
        <InfoCallout
            v-else-if="draft?.status === 'published'"
            tone="success"
            title="Published"
        >
            Published by {{ draft.reviewer ?? 'a reviewer' }}.
        </InfoCallout>
        <InfoCallout
            v-else-if="!draft && live && can.edit"
            tone="info"
            :title="`Correcting the ${live.status} record (v${live.version})`"
        >
            Your changes are saved as a draft (v{{ live.version + 1 }}). The
            public page keeps showing v{{ live.version }} until a reviewer
            publishes yours.
        </InfoCallout>

        <Panel
            v-if="draft && (can.review || !can.edit)"
            id="review"
            title="Changes from the live record"
            :description="
                live
                    ? `Live v${live.version} on the left, this draft on the right.`
                    : 'There is no live record for this day yet.'
            "
        >
            <DiffView :rows="diff" after-label="This draft" />
            <div
                v-if="can.review"
                class="mt-5 flex flex-wrap gap-2 border-t border-border pt-4"
            >
                <Button :disabled="busy" @click="runPublish">
                    <Spinner v-if="busy" /> Publish v{{ draft.version }}
                </Button>
                <Button variant="outline" @click="returnOpen = true"
                    >Return to author</Button
                >
            </div>
            <p
                v-else-if="draft.status === 'in_review' && can.is_author"
                class="mt-4 text-sm text-muted-foreground"
            >
                You wrote this draft, so another reviewer must publish it.
            </p>
        </Panel>

        <form
            v-if="can.edit"
            class="flex flex-col gap-6"
            novalidate
            @submit.prevent="save(false)"
        >
            <Panel id="day" title="Day">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <FormField
                        id="city_id"
                        label="City"
                        required
                        :error="errors.city_id"
                    >
                        <NativeSelect
                            id="city_id"
                            v-model="form.city_id"
                            :options="cities"
                        />
                    </FormField>
                    <FormField
                        id="date"
                        label="Date"
                        required
                        :error="errors.date"
                    >
                        <Input id="date" v-model="form.date" type="date" />
                    </FormField>
                    <FormField
                        id="convention"
                        label="Month convention"
                        required
                        :error="errors.convention"
                    >
                        <NativeSelect
                            id="convention"
                            v-model="form.convention"
                            :options="conventions"
                        />
                    </FormField>
                    <FormField
                        id="weekday"
                        label="Weekday"
                        :error="errors.weekday"
                    >
                        <Input id="weekday" v-model="form.weekday" />
                    </FormField>
                    <FormField
                        id="timezone"
                        label="Timezone"
                        required
                        hint="Set from the city."
                        :error="errors.timezone"
                    >
                        <Input id="timezone" v-model="form.timezone" readonly />
                    </FormField>
                    <FormField
                        id="sunrise"
                        label="Sunrise"
                        :error="errors.sunrise"
                    >
                        <Input
                            id="sunrise"
                            v-model="form.sunrise"
                            type="time"
                        />
                    </FormField>
                    <FormField
                        id="sunset"
                        label="Sunset"
                        :error="errors.sunset"
                    >
                        <Input id="sunset" v-model="form.sunset" type="time" />
                    </FormField>
                    <FormField
                        id="moonrise"
                        label="Moonrise"
                        :error="errors.moonrise"
                    >
                        <Input
                            id="moonrise"
                            v-model="form.moonrise"
                            type="time"
                        />
                    </FormField>
                </div>
            </Panel>

            <Panel id="year" title="Year, season and month">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <FormField
                        v-for="field in [
                            { key: 'samvatsara', label: 'Samvatsara' },
                            { key: 'ayana', label: 'Ayana' },
                            { key: 'ritu', label: 'Ritu' },
                            { key: 'masa', label: 'Masa' },
                            { key: 'paksha', label: 'Paksha' },
                        ] as const"
                        :id="field.key"
                        :key="field.key"
                        :label="field.label"
                        :error="errors[field.key]"
                    >
                        <Input :id="field.key" v-model="form[field.key]" />
                    </FormField>
                </div>
            </Panel>

            <Panel
                id="limbs"
                title="Panchanga limbs"
                description="The element prevailing at sunrise, when it ends (with its full date) and what follows."
            >
                <div class="grid gap-5">
                    <fieldset
                        v-for="limb in limbs"
                        :key="limb.key"
                        class="grid gap-3 sm:grid-cols-3"
                    >
                        <legend class="mb-2 text-sm font-semibold">
                            {{ limb.label }}
                        </legend>
                        <FormField
                            :id="`${limb.key}_name`"
                            label="Name"
                            required
                            :error="errors[`${limb.key}.name`]"
                        >
                            <Input
                                :id="`${limb.key}_name`"
                                v-model="form[limb.key].name"
                            />
                        </FormField>
                        <FormField
                            :id="`${limb.key}_ends_at`"
                            label="Ends at"
                            :error="errors[`${limb.key}.ends_at`]"
                        >
                            <Input
                                :id="`${limb.key}_ends_at`"
                                v-model="form[limb.key].ends_at"
                                type="datetime-local"
                            />
                        </FormField>
                        <FormField
                            :id="`${limb.key}_next`"
                            label="Next"
                            :error="errors[`${limb.key}.next`]"
                        >
                            <Input
                                :id="`${limb.key}_next`"
                                v-model="form[limb.key].next"
                            />
                        </FormField>
                    </fieldset>
                </div>
            </Panel>

            <Panel
                id="windows"
                title="Daily windows"
                description="Inauspicious (Rahu kalam, Yamagandam, Gulika) and auspicious (Brahma, Abhijit) periods. Leave out windows the source does not verify."
            >
                <template #actions>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="addWindow"
                        ><Plus aria-hidden="true" /> Add window</Button
                    >
                </template>
                <p
                    v-if="!form.windows.length"
                    class="text-sm text-muted-foreground"
                >
                    No windows recorded.
                </p>
                <div class="grid gap-4">
                    <div
                        v-for="(win, i) in form.windows"
                        :key="i"
                        class="grid gap-3 rounded-xl border border-border p-3 sm:grid-cols-[9rem_1fr_7rem_7rem_auto] sm:items-end"
                    >
                        <FormField
                            :id="`window_${i}_kind`"
                            label="Kind"
                            :error="errors[`windows.${i}.kind`]"
                        >
                            <NativeSelect
                                :id="`window_${i}_kind`"
                                v-model="win.kind"
                                :options="[
                                    {
                                        value: 'inauspicious',
                                        label: 'Inauspicious',
                                    },
                                    {
                                        value: 'auspicious',
                                        label: 'Auspicious',
                                    },
                                ]"
                            />
                        </FormField>
                        <FormField
                            :id="`window_${i}_name`"
                            label="Name"
                            :error="errors[`windows.${i}.name`]"
                        >
                            <Input
                                :id="`window_${i}_name`"
                                v-model="win.name"
                            />
                        </FormField>
                        <FormField
                            :id="`window_${i}_starts`"
                            label="Starts"
                            :error="errors[`windows.${i}.starts`]"
                        >
                            <Input
                                :id="`window_${i}_starts`"
                                v-model="win.starts"
                                type="time"
                            />
                        </FormField>
                        <FormField
                            :id="`window_${i}_ends`"
                            label="Ends"
                            :error="errors[`windows.${i}.ends`]"
                        >
                            <Input
                                :id="`window_${i}_ends`"
                                v-model="win.ends"
                                type="time"
                            />
                        </FormField>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Remove ${win.name || 'window'}`"
                            @click="removeWindow(i)"
                            ><Trash2 aria-hidden="true"
                        /></Button>
                    </div>
                </div>
            </Panel>

            <Panel id="source" title="Notes and source">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        id="source_field"
                        label="Source"
                        required
                        hint="Publication or calculation the values come from."
                        :error="errors.source"
                    >
                        <Input id="source_field" v-model="form.source" />
                    </FormField>
                    <FormField
                        id="source_rights"
                        label="Rights / permission"
                        required
                        hint="How we may use the source (licence, permission or own calculation)."
                        :error="errors.source_rights"
                    >
                        <Input
                            id="source_rights"
                            v-model="form.source_rights"
                        />
                    </FormField>
                    <FormField
                        id="notes"
                        label="Notes shown on the public page"
                        class="sm:col-span-2"
                        :error="errors.notes"
                    >
                        <TextArea id="notes" v-model="form.notes" :rows="3" />
                    </FormField>
                    <FormField
                        id="change_summary"
                        label="What changed (for the reviewer)"
                        class="sm:col-span-2"
                        :error="errors.change_summary"
                    >
                        <Input
                            id="change_summary"
                            v-model="form.change_summary"
                        />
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
                    {{ errors.domain ?? 'Please fix the highlighted fields.' }}
                </p>
                <Button
                    v-if="draft"
                    type="button"
                    variant="ghost"
                    class="mr-auto text-vermilion hover:text-vermilion"
                    @click="discardOpen = true"
                    >Discard draft</Button
                >
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="form.processing"
                >
                    <Spinner
                        v-if="form.processing && !form.submit_for_review"
                    />
                    Save draft
                </Button>
                <Button
                    type="button"
                    :disabled="form.processing"
                    @click="save(true)"
                >
                    <Spinner v-if="form.processing && form.submit_for_review" />
                    <Send v-else aria-hidden="true" /> Save and submit for
                    review
                </Button>
            </div>
        </form>

        <ActionDialog
            v-if="draft"
            v-model:open="discardOpen"
            title="Discard this draft?"
            description="The draft stops being editable and stays in the history. The live record is unchanged."
            submit-label="Discard draft"
            destructive
            :processing="discarding"
            @submit="runDiscard"
        />

        <ActionDialog
            v-if="draft"
            v-model:open="returnOpen"
            title="Return to author"
            description="The author can correct the draft and submit it again. The live record is unchanged."
            submit-label="Return"
            :processing="returnForm.processing"
            @submit="runReturn"
        >
            <FormField
                id="return_note"
                label="What needs to change"
                required
                :error="returnForm.errors.note"
            >
                <TextArea id="return_note" v-model="returnForm.note" />
            </FormField>
        </ActionDialog>
    </div>
</template>
