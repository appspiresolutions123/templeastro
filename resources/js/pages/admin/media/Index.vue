<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Copy,
    ImageOff,
    ImagePlus,
    LayoutGrid,
    Link2,
    List,
    Replace,
    SearchX,
    Trash2,
    Upload,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import FormField from '@/components/admin/editorial/FormField.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import ToggleSwitch from '@/components/admin/editorial/ToggleSwitch.vue';
import ListPagination from '@/components/admin/list/ListPagination.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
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
import { destroy, index, replace, store, update } from '@/routes/admin/media';
import type { MediaItem, PaginatedOf } from '@/types/admin-editorial';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Media', href: '/admin/media' }] },
});

type Filters = {
    search: string | null;
    scan: string | null;
    alt: string | null;
    view: string;
    sort: string;
};

const props = defineProps<{
    assets: PaginatedOf<MediaItem>;
    filters: Filters;
    limits: { max_mb: number; types: string[] };
}>();

const { fileSize, date } = useFormat();
const {
    filters,
    apply,
    applyDebounced,
    remove: removeFilter,
    chips,
    sortBy,
    processing,
    hrefWith,
} = useQueryFilters<Filters>(
    index.url(),
    Object.fromEntries(
        Object.entries(props.filters).map(([key, value]) => [key, value ?? '']),
    ) as Filters,
);

const hasFilters = computed(
    () => !!(props.filters.search || props.filters.scan || props.filters.alt),
);

/** Clearing filters keeps the chosen view and sort. */
const clearFilters = () => apply({ search: '', scan: '', alt: '' });

const scanOptions = [
    { value: 'clean', label: 'Clean' },
    { value: 'rejected', label: 'Rejected' },
    { value: 'pending', label: 'Scanning' },
];

const altOptions = [
    { value: 'missing', label: 'Alt text missing' },
    { value: 'decorative', label: 'Decorative' },
];

const sortOptions = [
    { value: '-uploaded', label: 'Newest first' },
    { value: 'uploaded', label: 'Oldest first' },
    { value: 'name', label: 'Name A–Z' },
    { value: '-size', label: 'Largest first' },
];

const presets = computed(() =>
    [
        { key: 'all', label: 'All images', query: { alt: null, scan: null } },
        {
            key: 'missing',
            label: 'Missing alt text',
            query: { alt: 'missing', scan: null },
        },
        {
            key: 'decorative',
            label: 'Decorative',
            query: { alt: 'decorative', scan: null },
        },
        {
            key: 'rejected',
            label: 'Rejected files',
            query: { scan: 'rejected', alt: null },
        },
    ].map((preset) => ({
        key: preset.key,
        label: preset.label,
        href: hrefWith({ ...preset.query, search: null }),
        active:
            !props.filters.search &&
            (props.filters.alt ?? null) === preset.query.alt &&
            (props.filters.scan ?? null) === preset.query.scan,
    })),
);

const activeChips = computed(() =>
    chips({
        search: { label: 'Search' },
        scan: { label: 'Scan', options: scanOptions },
        alt: { label: 'Alt text', options: altOptions },
    }),
);

const setView = (view: 'grid' | 'list') => apply({ view });

const uploadOpen = ref(false);
const upload = useForm({
    file: null as File | null,
    alt_text: '',
    is_decorative: false,
    rights_holder: '',
    license: '',
    credit: '',
});
const uploadErrors = computed(() => upload.errors as Record<string, string>);

const startUpload = () => {
    upload.reset();
    upload.clearErrors();
    uploadOpen.value = true;
};

const submitUpload = () => {
    upload.post(store.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => (uploadOpen.value = false),
    });
};

const selected = ref<MediaItem | null>(null);
const details = useForm({
    alt_text: '',
    is_decorative: false,
    rights_holder: '',
    license: '',
    credit: '',
});
const detailErrors = computed(() => details.errors as Record<string, string>);

const open = (asset: MediaItem) => {
    selected.value = asset;
    details.defaults({
        alt_text: asset.alt_text ?? '',
        is_decorative: asset.is_decorative,
        rights_holder: asset.rights_holder ?? '',
        license: asset.license ?? '',
        credit: asset.credit ?? '',
    });
    details.reset();
    details.clearErrors();
};

const saveDetails = () => {
    if (selected.value) {
        details.put(update.url(selected.value.id), {
            preserveScroll: true,
            onSuccess: () => (selected.value = null),
        });
    }
};

const replaceInput = ref<HTMLInputElement | null>(null);
const replaceFile = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (file && selected.value) {
        router.post(
            replace.url(selected.value.id),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => (selected.value = null),
            },
        );
    }
};

const confirmDelete = ref(false);
const deleting = ref(false);

const remove = () => {
    if (!selected.value) {
        return;
    }

    router.delete(destroy.url(selected.value.id), {
        preserveScroll: true,
        onStart: () => (deleting.value = true),
        onFinish: () => (deleting.value = false),
        onSuccess: () => {
            confirmDelete.value = false;
            selected.value = null;
        },
    });
};

const copyPath = async (asset: MediaItem) => {
    await navigator.clipboard?.writeText(asset.url ?? asset.path);
    toast.success('Image URL copied.');
};

const columns = [
    { key: 'original_name', label: 'File', sortable: 'name' },
    { key: 'alt_text', label: 'Alt text' },
    { key: 'rights', label: 'Rights', class: 'hidden lg:table-cell' },
    { key: 'scan_status', label: 'Scan' },
    { key: 'usages', label: 'Used in' },
];
</script>

<template>
    <Head title="Media" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Media library"
            :description="`Rights-cleared ${limits.types.join(', ')} images up to ${limits.max_mb} MB; alt text is required unless an image is decorative.`"
        >
            <template #actions>
                <Button @click="startUpload"
                    ><Upload class="size-4" /> Upload image</Button
                >
            </template>
        </AdminPageHeader>

        <FilterChips :options="presets" label="Quick views" />

        <ListToolbar
            v-model:search="filters.search"
            search-placeholder="File name, alt text, rights holder"
            search-label="Search media"
            :total="assets.total"
            :noun="['image', 'images']"
            :chips="activeChips"
            :density="filters.view === 'list'"
            label="Media filters"
            @search="applyDebounced()"
            @remove="removeFilter"
            @clear="clearFilters"
        >
            <NativeSelect
                v-model="filters.scan"
                aria-label="Scan status"
                :options="scanOptions"
                placeholder="Any scan status"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.alt"
                aria-label="Alt text"
                :options="altOptions"
                placeholder="Any alt text"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.sort"
                aria-label="Sort"
                :options="sortOptions"
                placeholder="Newest first"
                @change="apply()"
            />
            <template #actions>
                <div
                    class="flex gap-1 rounded-lg border border-input p-0.5"
                    role="group"
                    aria-label="View"
                >
                    <button
                        type="button"
                        class="grid size-8 place-items-center rounded-md"
                        :class="
                            filters.view !== 'list'
                                ? 'bg-muted text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="filters.view !== 'list'"
                        aria-label="Grid view"
                        @click="setView('grid')"
                    >
                        <LayoutGrid class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="grid size-8 place-items-center rounded-md"
                        :class="
                            filters.view === 'list'
                                ? 'bg-muted text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="filters.view === 'list'"
                        aria-label="List view"
                        @click="setView('list')"
                    >
                        <List class="size-4" />
                    </button>
                </div>
            </template>
        </ListToolbar>

        <EmptyState
            v-if="!assets.data.length && !processing"
            :icon="hasFilters ? SearchX : ImageOff"
            :title="
                hasFilters ? 'No images match these filters' : 'No images yet'
            "
            :description="
                hasFilters
                    ? 'Clear the filters to see the whole library.'
                    : 'Upload rights-cleared images with alt text and a licence.'
            "
        >
            <Button
                v-if="hasFilters"
                variant="outline"
                size="sm"
                @click="clearFilters"
                >Clear filters</Button
            >
            <Button v-else @click="startUpload"
                ><ImagePlus class="size-4" /> Upload the first image</Button
            >
        </EmptyState>

        <ul
            v-else-if="filters.view !== 'list'"
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6"
        >
            <li v-for="asset in assets.data" :key="asset.id">
                <button
                    type="button"
                    class="group flex w-full card-hover flex-col overflow-hidden rounded-2xl border border-border bg-card text-left focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    @click="open(asset)"
                >
                    <span class="relative block aspect-[4/3] bg-muted">
                        <img
                            v-if="asset.url"
                            :src="asset.url"
                            :alt="
                                asset.is_decorative
                                    ? ''
                                    : (asset.alt_text ?? '')
                            "
                            class="size-full object-cover"
                            loading="lazy"
                        />
                        <span
                            v-else
                            class="grid size-full place-items-center text-muted-foreground"
                            ><ImageOff class="size-6"
                        /></span>
                        <span
                            v-if="asset.scan_status !== 'clean'"
                            class="absolute top-2 left-2"
                            ><StatusPill :status="asset.scan_status"
                        /></span>
                    </span>
                    <span class="flex flex-col gap-1 p-3">
                        <span class="truncate text-sm font-medium">{{
                            asset.original_name
                        }}</span>
                        <span class="text-xs text-muted-foreground"
                            >{{ fileSize(asset.size) }} ·
                            {{
                                asset.usages.length
                                    ? `used ${asset.usages.length}×`
                                    : 'unused'
                            }}</span
                        >
                        <span
                            v-if="!asset.is_decorative && !asset.alt_text"
                            class="text-xs font-medium text-warning"
                            >Alt text missing</span
                        >
                        <span
                            v-else-if="asset.is_decorative"
                            class="text-xs text-muted-foreground"
                            >Decorative</span
                        >
                    </span>
                </button>
            </li>
        </ul>

        <DataTable
            v-else
            :columns="columns"
            :rows="assets.data"
            row-key="id"
            :sort="filters.sort"
            :loading="processing"
            caption="Media"
            @sort="sortBy"
        >
            <template #cell-original_name="{ row }">
                <button
                    type="button"
                    class="flex items-center gap-3 text-left hover:underline"
                    @click="open(row)"
                >
                    <img
                        v-if="row.url"
                        :src="row.url"
                        alt=""
                        class="size-10 rounded-lg object-cover"
                    />
                    <span
                        ><span class="block font-medium">{{
                            row.original_name
                        }}</span
                        ><span class="text-xs text-muted-foreground"
                            >{{ fileSize(row.size) }} ·
                            {{ date(row.created_at) }}</span
                        ></span
                    >
                </button>
            </template>
            <template #cell-alt_text="{ row }">
                <span
                    v-if="row.is_decorative"
                    class="text-xs text-muted-foreground"
                    >Decorative</span
                >
                <span v-else-if="row.alt_text" class="line-clamp-2 text-xs">{{
                    row.alt_text
                }}</span>
                <span v-else class="text-xs font-medium text-warning"
                    >Missing</span
                >
            </template>
            <template #cell-rights="{ row }"
                ><span class="text-xs"
                    >{{ row.rights_holder ?? '—'
                    }}<span v-if="row.license" class="text-muted-foreground">
                        · {{ row.license }}</span
                    ></span
                ></template
            >
            <template #cell-scan_status="{ row }"
                ><StatusPill :status="row.scan_status"
            /></template>
            <template #cell-usages="{ row }"
                ><span class="text-xs">{{
                    row.usages.length || 'Unused'
                }}</span></template
            >
        </DataTable>

        <ListPagination v-if="assets.data.length" :paginator="assets" />

        <Dialog v-model:open="uploadOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form
                    class="flex flex-col gap-4"
                    @submit.prevent="submitUpload"
                >
                    <DialogHeader>
                        <DialogTitle>Upload image</DialogTitle>
                        <DialogDescription
                            >The file signature is checked on the server;
                            anything that is not a real image is
                            rejected.</DialogDescription
                        >
                    </DialogHeader>
                    <FormField
                        id="upload-file"
                        label="Image file"
                        :error="uploadErrors.file ?? uploadErrors.domain"
                        :hint="`${limits.types.join(', ')} · max ${limits.max_mb} MB`"
                        required
                    >
                        <template #default="{ id, describedby, invalid }">
                            <input
                                :id="id"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                :aria-describedby="describedby"
                                :aria-invalid="invalid || undefined"
                                class="block w-full rounded-md border border-dashed border-border p-3 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-primary-foreground"
                                @change="
                                    upload.file =
                                        ($event.target as HTMLInputElement)
                                            .files?.[0] ?? null
                                "
                            />
                        </template>
                    </FormField>
                    <progress
                        v-if="upload.progress"
                        :value="upload.progress.percentage"
                        max="100"
                        class="w-full"
                        aria-label="Upload progress"
                    >
                        {{ upload.progress.percentage }}%
                    </progress>
                    <ToggleSwitch
                        id="upload-decorative"
                        v-model="upload.is_decorative"
                        label="Decorative image"
                        description="Purely visual; screen readers skip it."
                    />
                    <FormField
                        v-if="!upload.is_decorative"
                        id="upload-alt"
                        label="Alt text"
                        :error="uploadErrors.alt_text"
                        hint="Describe what the image shows and why it matters on the page."
                        required
                    >
                        <template #default="{ id, describedby, invalid }"
                            ><Input
                                :id="id"
                                v-model="upload.alt_text"
                                :aria-describedby="describedby"
                                :aria-invalid="invalid || undefined"
                        /></template>
                    </FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField
                            id="upload-holder"
                            label="Rights holder"
                            :error="uploadErrors.rights_holder"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="upload.rights_holder"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="upload-license"
                            label="Licence / permission"
                            :error="uploadErrors.license"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="upload.license"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                    </div>
                    <FormField
                        id="upload-credit"
                        label="Credit line"
                        :error="uploadErrors.credit"
                    >
                        <template #default="{ id }"
                            ><Input :id="id" v-model="upload.credit"
                        /></template>
                    </FormField>
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="uploadOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="upload.processing || !upload.file"
                            >Upload</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Sheet :open="!!selected" @update:open="(v) => !v && (selected = null)">
            <SheetContent class="w-full overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle class="truncate">{{
                        selected?.original_name
                    }}</SheetTitle>
                    <SheetDescription>{{
                        selected
                            ? `${fileSize(selected.size)} · ${selected.mime} · uploaded by ${selected.uploader ?? 'unknown'}`
                            : ''
                    }}</SheetDescription>
                </SheetHeader>
                <div v-if="selected" class="flex flex-col gap-5 px-4 pb-6">
                    <img
                        v-if="selected.url"
                        :src="selected.url"
                        :alt="selected.alt_text ?? ''"
                        class="max-h-72 w-full rounded-xl bg-muted object-contain"
                    />
                    <div class="flex flex-wrap gap-2">
                        <StatusPill :status="selected.scan_status" />
                        <Button
                            v-if="selected.url"
                            size="sm"
                            variant="outline"
                            @click="copyPath(selected)"
                            ><Copy class="size-3.5" /> Copy URL</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            @click="replaceInput?.click()"
                            ><Replace class="size-3.5" /> Replace file</Button
                        >
                        <input
                            ref="replaceInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            aria-label="Replacement file"
                            @change="replaceFile"
                        />
                    </div>

                    <form
                        class="flex flex-col gap-3"
                        @submit.prevent="saveDetails"
                    >
                        <ToggleSwitch
                            id="detail-decorative"
                            v-model="details.is_decorative"
                            label="Decorative image"
                        />
                        <FormField
                            v-if="!details.is_decorative"
                            id="detail-alt"
                            label="Alt text"
                            :error="detailErrors.alt_text"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="details.alt_text"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="detail-holder"
                            label="Rights holder"
                            :error="detailErrors.rights_holder"
                            required
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="details.rights_holder"
                            /></template>
                        </FormField>
                        <FormField
                            id="detail-license"
                            label="Licence / permission"
                            :error="detailErrors.license"
                            required
                        >
                            <template #default="{ id }"
                                ><Input :id="id" v-model="details.license"
                            /></template>
                        </FormField>
                        <FormField
                            id="detail-credit"
                            label="Credit line"
                            :error="detailErrors.credit"
                        >
                            <template #default="{ id }"
                                ><Input :id="id" v-model="details.credit"
                            /></template>
                        </FormField>
                        <Button
                            type="submit"
                            :disabled="details.processing || !details.isDirty"
                            >Save details</Button
                        >
                    </form>

                    <section aria-labelledby="usage-title">
                        <h3
                            id="usage-title"
                            class="mb-2 flex items-center gap-1.5 text-sm font-semibold"
                        >
                            <Link2 class="size-4 text-gold" /> Usage references
                        </h3>
                        <p
                            v-if="!selected.usages.length"
                            class="text-sm text-muted-foreground"
                        >
                            Not referenced by any content. Safe to delete.
                        </p>
                        <ul v-else class="flex flex-col gap-1 text-sm">
                            <li
                                v-for="u in selected.usages"
                                :key="`${u.source}-${u.id}`"
                                class="rounded-lg bg-muted/50 px-3 py-2"
                            >
                                {{ u.label }} · {{ u.title }}
                                <span class="text-xs text-muted-foreground"
                                    >#{{ u.id }}</span
                                >
                            </li>
                        </ul>
                    </section>

                    <Button
                        variant="destructive"
                        :disabled="selected.usages.length > 0"
                        @click="confirmDelete = true"
                    >
                        <Trash2 class="size-4" />
                        {{
                            selected.usages.length
                                ? 'In use — cannot delete'
                                : 'Delete image'
                        }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>

        <ActionDialog
            v-model:open="confirmDelete"
            title="Delete image?"
            :description="`${selected?.original_name ?? 'This image'} is removed from the library and storage. This cannot be undone.`"
            submit-label="Delete image"
            destructive
            :processing="deleting"
            @submit="remove"
        />
    </div>
</template>
