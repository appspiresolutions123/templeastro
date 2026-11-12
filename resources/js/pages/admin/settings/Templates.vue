<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { History, Mail, Pencil, Plus, SearchX } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import FormField from '@/components/admin/editorial/FormField.vue';
import EditorialSelect from '@/components/admin/editorial/NativeSelect.vue';
import SettingsNav from '@/components/admin/editorial/SettingsNav.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import TextArea from '@/components/admin/editorial/TextArea.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useFormat } from '@/composables/useFormat';
import { index, update } from '@/routes/admin/settings/templates';
import type { Option, TemplateVersion } from '@/types/admin-editorial';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: '/admin/settings' },
            { title: 'Templates', href: '/admin/settings/templates' },
        ],
    },
});

type TemplateFilters = {
    search: string | null;
    channel: string | null;
    missing: string | null;
};

type TemplateGroup = { key: string; versions: TemplateVersion[] };

const props = defineProps<{
    groups: TemplateGroup[];
    sample: Record<string, string>;
    locales: Option[];
    channels: Option[];
    filters: TemplateFilters;
    totalTemplates: number;
}>();

const { relative, dateTime } = useFormat();
const { filters, apply, applyDebounced, clear, remove, chips, processing } =
    useQueryFilters<TemplateFilters>(index.url(), {
        search: props.filters.search ?? '',
        channel: props.filters.channel ?? '',
        missing: props.filters.missing ?? '',
    });

const missingOptions = computed(() =>
    props.locales
        .filter((locale) => locale.value !== 'en')
        .map((locale) => ({
            value: locale.value,
            label: `No ${locale.label} version`,
        })),
);

const activeChips = computed(() =>
    chips({
        search: { label: 'Search' },
        channel: { label: 'Channel', options: props.channels },
        missing: { label: 'Missing', options: missingOptions.value },
    }),
);

const channelLabel = (value: string) =>
    props.channels.find((c) => c.value === value)?.label ?? value;

const render = (text: string) =>
    text.replace(
        /\{(\w+)\}/g,
        (match, key: string) => props.sample[key] ?? match,
    );

const activeFor = (group: TemplateGroup, locale: string) =>
    group.versions.find((v) => v.locale === locale && v.is_active);

const columns = computed(() => [
    { key: 'key', label: 'Template' },
    ...props.locales.map((locale) => ({
        key: `locale_${locale.value}`,
        label: locale.label,
    })),
    { key: 'actions', label: '', class: 'w-24 text-right' },
]);

/* Editor */
const editingKey = ref<string | null>(null);
const editingFrom = ref<TemplateVersion | null>(null);
const open = ref(false);
const form = useForm({ locale: 'en', subject: '', body: '', reason: '' });
const errors = computed(() => form.errors as Record<string, string>);

const startEdit = (group: TemplateGroup, locale: string) => {
    const from = activeFor(group, locale) ?? activeFor(group, 'en');

    if (!from) {
        return;
    }

    editingKey.value = group.key;
    editingFrom.value = from;
    form.defaults({
        locale,
        subject: from.subject,
        body: from.body,
        reason: '',
    });
    form.reset();
    form.clearErrors();
    open.value = true;
};

const setOpen = (value: boolean) => {
    if (
        !value &&
        form.isDirty &&
        !window.confirm('Discard this unsaved template version?')
    ) {
        return;
    }

    open.value = value;
};

const save = () => {
    if (editingFrom.value) {
        form.put(update.url(editingFrom.value.id), {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });
    }
};

const placeholders = computed(() =>
    Object.keys(props.sample).map((k) => `{${k}}`),
);

const history = ref<TemplateGroup | null>(null);
</script>

<template>
    <Head title="Notification templates" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Notification templates"
            description="Editing saves a new active version; earlier versions stay in history for sent-notice traceability."
        />
        <SettingsNav />

        <ListToolbar
            v-model:search="filters.search"
            search-placeholder="Template key or subject"
            search-label="Search templates"
            :total="groups.length"
            :noun="['template', 'templates']"
            :chips="activeChips"
            :density="false"
            label="Template filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-if="channels.length > 1"
                v-model="filters.channel"
                aria-label="Channel"
                :options="channels"
                placeholder="All channels"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.missing"
                aria-label="Translation coverage"
                :options="missingOptions"
                placeholder="Any coverage"
                @change="apply()"
            />
        </ListToolbar>

        <EmptyState
            v-if="!groups.length && !processing"
            :icon="totalTemplates ? SearchX : Mail"
            :title="
                totalTemplates
                    ? 'No templates match these filters'
                    : 'No templates yet'
            "
        >
            <Button
                v-if="totalTemplates"
                variant="outline"
                size="sm"
                @click="clear()"
                >Clear filters</Button
            >
        </EmptyState>

        <DataTable
            v-else
            :columns="columns"
            :rows="groups"
            row-key="key"
            :loading="processing"
            caption="Notification templates"
        >
            <template #cell-key="{ row }">
                <button
                    type="button"
                    class="block text-left"
                    @click="startEdit(row, 'en')"
                >
                    <span
                        class="block font-mono text-sm font-semibold hover:text-gold"
                        >{{ row.key }}</span
                    >
                    <span class="line-clamp-1 text-xs text-muted-foreground">{{
                        activeFor(row, 'en')
                            ? render(activeFor(row, 'en')!.subject)
                            : '—'
                    }}</span>
                    <span
                        v-if="row.versions[0] && channels.length > 1"
                        class="text-[11px] text-muted-foreground"
                        >{{ channelLabel(row.versions[0].channel) }}</span
                    >
                </button>
            </template>
            <template
                v-for="locale in locales"
                :key="locale.value"
                #[`cell-locale_${locale.value}`]="{ row }"
            >
                <template v-if="activeFor(row, String(locale.value))">
                    <button
                        type="button"
                        class="text-left text-sm hover:text-gold"
                        @click="startEdit(row, String(locale.value))"
                    >
                        v{{ activeFor(row, String(locale.value))!.version }}
                        <span class="block text-xs text-muted-foreground">{{
                            relative(
                                activeFor(row, String(locale.value))!
                                    .updated_at,
                            )
                        }}</span>
                    </button>
                </template>
                <button
                    v-else-if="activeFor(row, 'en')"
                    type="button"
                    class="inline-flex items-center gap-1 text-xs font-medium text-warning hover:underline"
                    @click="startEdit(row, String(locale.value))"
                >
                    <Plus class="size-3.5" aria-hidden="true" /> Add (falls back
                    to English)
                </button>
                <span v-else class="text-muted-foreground">—</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <Button
                        size="icon-sm"
                        variant="ghost"
                        :aria-label="`Version history for ${row.key}`"
                        title="Version history"
                        @click="history = row"
                        ><History class="size-4"
                    /></Button>
                    <Button
                        size="icon-sm"
                        variant="ghost"
                        :aria-label="`New version of ${row.key}`"
                        title="New version"
                        @click="startEdit(row, 'en')"
                        ><Pencil class="size-4"
                    /></Button>
                </div>
            </template>
        </DataTable>

        <Sheet :open="!!history" @update:open="(v) => !v && (history = null)">
            <SheetContent class="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle class="font-mono">{{
                        history?.key
                    }}</SheetTitle>
                    <SheetDescription
                        >All versions, newest first per
                        locale.</SheetDescription
                    >
                </SheetHeader>
                <ul v-if="history" class="flex flex-col gap-2 px-4 pb-6">
                    <li
                        v-for="v in history.versions"
                        :key="v.id"
                        class="rounded-lg border border-border p-3 text-sm"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium"
                                >{{ v.locale.toUpperCase() }} v{{
                                    v.version
                                }}</span
                            >
                            <StatusPill
                                :status="v.is_active ? 'active' : 'superseded'"
                            />
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ v.subject }}
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            {{ dateTime(v.updated_at) }} IST
                        </p>
                    </li>
                </ul>
            </SheetContent>
        </Sheet>

        <Dialog :open="open" @update:open="setOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <form class="flex flex-col gap-4" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle
                            >New version ·
                            <span class="font-mono">{{
                                editingKey
                            }}</span></DialogTitle
                        >
                        <DialogDescription
                            >The current active version is deactivated, not
                            deleted.</DialogDescription
                        >
                    </DialogHeader>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="flex flex-col gap-3">
                            <FormField
                                id="tpl-locale"
                                label="Locale"
                                :error="errors.locale"
                            >
                                <template #default="{ id }"
                                    ><EditorialSelect
                                        :id="id"
                                        v-model="form.locale"
                                        :options="locales"
                                /></template>
                            </FormField>
                            <FormField
                                id="tpl-subject"
                                label="Subject"
                                :error="errors.subject"
                                required
                            >
                                <template #default="{ id, invalid }"
                                    ><Input
                                        :id="id"
                                        v-model="form.subject"
                                        :lang="form.locale"
                                        :aria-invalid="invalid || undefined"
                                /></template>
                            </FormField>
                            <FormField
                                id="tpl-body"
                                label="Body"
                                :error="errors.body"
                                hint="Must include {link} to the secure account page."
                                required
                            >
                                <template
                                    #default="{ id, describedby, invalid }"
                                    ><TextArea
                                        :id="id"
                                        v-model="form.body"
                                        :lang="form.locale"
                                        :rows="9"
                                        :describedby="describedby"
                                        :invalid="invalid"
                                /></template>
                            </FormField>
                            <p class="text-xs text-muted-foreground">
                                Placeholders:
                                <code
                                    v-for="p in placeholders"
                                    :key="p"
                                    class="mr-1 rounded bg-muted px-1.5 py-0.5"
                                    >{{ p }}</code
                                >
                            </p>
                            <FormField
                                id="tpl-reason"
                                label="Reason for change"
                                :error="errors.reason"
                                required
                            >
                                <template #default="{ id, invalid }"
                                    ><Input
                                        :id="id"
                                        v-model="form.reason"
                                        :aria-invalid="invalid || undefined"
                                /></template>
                            </FormField>
                        </div>
                        <div class="flex flex-col gap-2">
                            <p class="text-sm font-medium">
                                Preview with sample data
                            </p>
                            <div
                                class="rounded-xl border border-border bg-background p-4 text-sm"
                                :lang="form.locale"
                            >
                                <p
                                    class="border-b border-border pb-2 font-semibold"
                                >
                                    {{ render(form.subject) }}
                                </p>
                                <p class="mt-2 whitespace-pre-line">
                                    {{ render(form.body) }}
                                </p>
                            </div>
                        </div>
                    </div>
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="setOpen(false)"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing"
                            >Save new version</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
