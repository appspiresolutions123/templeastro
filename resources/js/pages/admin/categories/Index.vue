<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    FolderTree,
    Lock,
    Pencil,
    Plus,
    SearchX,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { index } from '@/actions/App/Http/Controllers/Admin/Operations/CategoryController';
import {
    destroy as destroyLibrary,
    reorder as reorderLibrary,
    store as storeLibrary,
    update as updateLibrary,
} from '@/actions/App/Http/Controllers/Admin/Operations/LibraryCategoryController';
import {
    destroy as destroyService,
    reorder as reorderService,
    store as storeService,
    update as updateService,
} from '@/actions/App/Http/Controllers/Admin/Operations/ServiceCategoryController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import CategoryIcon from '@/components/admin/ops/categories/CategoryIcon.vue';
import type {
    CategoryPageProps,
    LibraryCategoryRow,
    ServiceCategoryGroup,
    ServiceCategoryRow,
} from '@/components/admin/ops/categories/types';
import FilterChips from '@/components/admin/ops/FilterChips.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Categories', href: '/admin/categories' }],
    },
});

type CategoryFilters = {
    tab: string;
    q: string;
    domain: string;
    telugu: string;
};

const props = defineProps<
    CategoryPageProps & {
        filters: CategoryFilters;
    }
>();

const { filters, apply, applyDebounced, remove, chips } =
    useQueryFilters<CategoryFilters>(index.url(), { ...props.filters });

const teluguOptions = [{ value: 'missing', label: 'Missing Telugu name' }];

const isFiltered = computed(
    () => !!(props.filters.q || props.filters.domain || props.filters.telugu),
);

const clearFilters = () => apply({ q: '', domain: '', telugu: '' });

const activeChips = computed(() =>
    chips({
        q: { label: 'Search' },
        domain: { label: 'Domain', options: props.domains },
        telugu: { label: 'Telugu', options: teluguOptions },
    }),
);

const visibleGroups = computed(() =>
    isFiltered.value
        ? props.serviceGroups.filter((group) => group.categories.length)
        : props.serviceGroups,
);

const visibleCount = computed(() =>
    props.tab === 'services'
        ? props.serviceGroups.reduce(
              (sum, group) => sum + group.categories.length,
              0,
          )
        : props.libraryCategories.length,
);

type Kind = 'services' | 'library';
type AnyCategory = ServiceCategoryRow | LibraryCategoryRow;

const tabOptions = computed(() =>
    props.tabs.map((tab) => ({
        key: tab.key,
        label: tab.label,
        count: tab.count,
        href: index.url({ query: { tab: tab.key } }),
        active: props.tab === tab.key,
    })),
);

const canManage = computed(() =>
    props.tab === 'services' ? props.canManageServices : props.canManageLibrary,
);

/* Create / edit */
const editorOpen = ref(false);
const editorKind = ref<Kind>('services');
const editing = ref<AnyCategory | null>(null);

const form = useForm({
    domain: 'pooja' as string,
    name: '',
    slug: '',
    description: '',
    icon: '' as string,
    sort: '' as number | string,
    accent: '',
    name_te: '',
    description_te: '',
});

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const accentOf = (category: AnyCategory | null): string =>
    category && 'accent' in category ? (category.accent ?? '') : '';

const openEditor = (
    kind: Kind,
    category: AnyCategory | null,
    domain?: string,
) => {
    editorKind.value = kind;
    editing.value = category;
    form.defaults({
        domain:
            category && 'domain' in category
                ? category.domain
                : (domain ?? 'pooja'),
        name: category?.name ?? '',
        slug: category?.slug ?? '',
        description: category?.description ?? '',
        icon: category?.icon ?? '',
        sort: category?.sort ?? '',
        accent: accentOf(category),
        name_te: category?.name_te ?? '',
        description_te: category?.description_te ?? '',
    });
    form.reset();
    form.clearErrors();
    editorOpen.value = true;
};

const blankToNull = (value: unknown) => (value === '' ? null : value);

const save = () => {
    form.transform((data) => ({
        ...data,
        icon: blankToNull(data.icon),
        sort: blankToNull(data.sort),
        accent: blankToNull(data.accent),
    }));

    const options = {
        preserveScroll: true,
        onSuccess: () => (editorOpen.value = false),
    };
    const id = editing.value?.id;

    if (editorKind.value === 'services') {
        if (id) {
            form.put(updateService.url(id), options);
        } else {
            form.post(storeService.url(), options);
        }

        return;
    }

    if (id) {
        form.put(updateLibrary.url(id), options);
    } else {
        form.post(storeLibrary.url(), options);
    }
};

const editorTitle = computed(() => {
    const noun =
        editorKind.value === 'services'
            ? 'service category'
            : 'library category';

    return editing.value ? `Edit ${editing.value.name}` : `New ${noun}`;
});

const accentValid = computed(() => /^#[0-9a-f]{6}$/i.test(form.accent));

/* Reorder */
const reordering = ref(false);

const move = (
    kind: Kind,
    ids: number[],
    from: number,
    to: number,
    domain?: string,
) => {
    if (to < 0 || to >= ids.length) {
        return;
    }

    const next = [...ids];
    const [moved] = next.splice(from, 1);
    next.splice(to, 0, moved);

    router.post(
        kind === 'services' ? reorderService.url() : reorderLibrary.url(),
        kind === 'services' ? { domain, ids: next } : { ids: next },
        {
            preserveScroll: true,
            onStart: () => (reordering.value = true),
            onFinish: () => (reordering.value = false),
        },
    );
};

const moveService = (
    group: ServiceCategoryGroup,
    position: number,
    offset: number,
) =>
    move(
        'services',
        group.categories.map((c) => c.id),
        position,
        position + offset,
        group.domain,
    );

const libraryIds = computed(() => props.libraryCategories.map((c) => c.id));
const libraryPosition = (row: LibraryCategoryRow) =>
    libraryIds.value.indexOf(row.id);
const moveLibrary = (row: LibraryCategoryRow, offset: number) => {
    const position = libraryPosition(row);
    move('library', libraryIds.value, position, position + offset);
};

const servicePosition = (
    group: ServiceCategoryGroup,
    row: ServiceCategoryRow,
) => group.categories.findIndex((c) => c.id === row.id);

/* Delete */
const deleteOpen = ref(false);
const deleteKind = ref<Kind>('services');
const deleting = ref<AnyCategory | null>(null);
const deleteForm = useForm({});

const usageCount = (category: AnyCategory | null): number => {
    if (!category) {
        return 0;
    }

    return 'services_count' in category
        ? category.services_count
        : category.articles_count;
};

const deleteBlocked = computed(() => usageCount(deleting.value) > 0);

const deleteMessage = computed(() => {
    const category = deleting.value;

    if (!category) {
        return '';
    }

    const count = usageCount(category);

    if (count === 0) {
        return 'This cannot be undone. The deletion is recorded in the audit log.';
    }

    const noun =
        deleteKind.value === 'services'
            ? count === 1
                ? 'service'
                : 'services'
            : count === 1
              ? 'article'
              : 'articles';

    return `${category.name} is used by ${count} ${noun}. Move ${count === 1 ? 'it' : 'them'} to another category first, then delete this one.`;
});

const openDelete = (kind: Kind, category: AnyCategory) => {
    deleteKind.value = kind;
    deleting.value = category;
    deleteForm.clearErrors();
    deleteOpen.value = true;
};

const runDelete = () => {
    const id = deleting.value?.id;

    if (!id || deleteBlocked.value) {
        return;
    }

    deleteForm.delete(
        deleteKind.value === 'services'
            ? destroyService.url(id)
            : destroyLibrary.url(id),
        {
            preserveScroll: true,
            onSuccess: () => (deleteOpen.value = false),
        },
    );
};

const deleteError = computed(
    () => (deleteForm.errors as Record<string, string | undefined>).domain,
);

const serviceColumns = computed(() => [
    { key: 'name', label: 'Category' },
    { key: 'services_count', label: 'Services' },
    ...(props.canManageServices && !isFiltered.value
        ? [
              {
                  key: 'order',
                  label: 'Order',
                  class: 'w-24',
                  hideOnMobile: true,
              },
          ]
        : []),
    ...(props.canManageServices
        ? [{ key: 'actions', label: '', class: 'text-right' }]
        : []),
]);

const libraryColumns = computed(() => [
    { key: 'name', label: 'Category' },
    {
        key: 'accent',
        label: 'Accent',
        class: 'hidden lg:table-cell',
        hideOnMobile: true,
    },
    { key: 'articles_count', label: 'Articles' },
    ...(props.canManageLibrary && !isFiltered.value
        ? [
              {
                  key: 'order',
                  label: 'Order',
                  class: 'w-24',
                  hideOnMobile: true,
              },
          ]
        : []),
    ...(props.canManageLibrary
        ? [{ key: 'actions', label: '', class: 'text-right' }]
        : []),
]);
</script>

<template>
    <Head title="Categories" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            title="Categories"
            description="Service categories per domain and Dharma Library categories. Order, names and icons go live on the public site immediately."
        >
            <template #actions>
                <Button
                    v-if="tab === 'library' && canManageLibrary"
                    @click="openEditor('library', null)"
                >
                    <Plus aria-hidden="true" /> New library category
                </Button>
                <Button
                    v-else-if="tab === 'services' && canManageServices"
                    @click="
                        openEditor('services', null, filters.domain || 'pooja')
                    "
                >
                    <Plus aria-hidden="true" /> New service category
                </Button>
            </template>
        </AdminPageHeader>

        <FilterChips
            v-if="tabs.length > 1"
            :options="tabOptions"
            label="Category type"
        />

        <ListToolbar
            v-model:search="filters.q"
            search-placeholder="Name or slug"
            search-label="Search categories by name or slug"
            :total="visibleCount"
            :noun="['category', 'categories']"
            :chips="activeChips"
            :density="true"
            label="Category filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clearFilters"
        >
            <NativeSelect
                v-if="tab === 'services'"
                v-model="filters.domain"
                aria-label="Domain"
                :options="domains"
                placeholder="All domains"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.telugu"
                aria-label="Telugu name"
                :options="teluguOptions"
                placeholder="Any translation"
                @change="apply()"
            />
        </ListToolbar>

        <p
            v-if="isFiltered && (canManageServices || canManageLibrary)"
            class="-mt-2 text-xs text-muted-foreground"
        >
            Clear the filters to reorder categories.
        </p>

        <EmptyState
            v-if="isFiltered && visibleCount === 0"
            :icon="SearchX"
            title="No categories match these filters"
            description="Try another search or clear the filters."
        >
            <Button variant="outline" size="sm" @click="clearFilters"
                >Clear filters</Button
            >
        </EmptyState>

        <!-- Service categories -->
        <template v-else-if="tab === 'services'">
            <section
                v-for="group in visibleGroups"
                :id="`domain-${group.domain}`"
                :key="group.domain"
                class="flex flex-col gap-3"
                :aria-labelledby="`domain-${group.domain}-title`"
            >
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2
                            :id="`domain-${group.domain}-title`"
                            class="text-base font-semibold"
                        >
                            {{ group.label }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ group.categories.length }}
                            {{
                                group.categories.length === 1
                                    ? 'category'
                                    : 'categories'
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="canManageServices"
                        size="sm"
                        variant="ghost"
                        @click="openEditor('services', null, group.domain)"
                    >
                        <Plus aria-hidden="true" /> Add
                    </Button>
                </div>

                <DataTable
                    :columns="serviceColumns"
                    :rows="group.categories"
                    row-key="id"
                    :empty="`No categories in ${group.label} yet.`"
                >
                    <template #cell-order="{ row }">
                        <div class="inline-flex gap-1">
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :disabled="
                                    reordering ||
                                    servicePosition(group, row) === 0
                                "
                                :aria-label="`Move ${row.name} up`"
                                @click="
                                    moveService(
                                        group,
                                        servicePosition(group, row),
                                        -1,
                                    )
                                "
                            >
                                <ArrowUp class="size-4" />
                            </Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :disabled="
                                    reordering ||
                                    servicePosition(group, row) ===
                                        group.categories.length - 1
                                "
                                :aria-label="`Move ${row.name} down`"
                                @click="
                                    moveService(
                                        group,
                                        servicePosition(group, row),
                                        1,
                                    )
                                "
                            >
                                <ArrowDown class="size-4" />
                            </Button>
                        </div>
                    </template>
                    <template #cell-name="{ row }">
                        <div class="flex items-start gap-3 text-left">
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-xl bg-gold/12 text-gold"
                            >
                                <CategoryIcon :name="row.icon" />
                            </span>
                            <span class="min-w-0">
                                <span class="block font-medium"
                                    >{{ row.name }}
                                    <span
                                        v-if="row.name_te"
                                        class="font-normal text-muted-foreground"
                                        lang="te"
                                        >· {{ row.name_te }}</span
                                    ></span
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >/{{ row.slug
                                    }}{{
                                        row.name_te ? '' : ' · No Telugu name'
                                    }}</span
                                >
                                <span
                                    v-if="row.description"
                                    class="mt-0.5 block max-w-prose text-xs text-muted-foreground"
                                    >{{ row.description }}</span
                                >
                            </span>
                        </div>
                    </template>
                    <template #cell-services_count="{ row }">
                        <span class="tabular-nums">{{
                            row.services_count
                        }}</span>
                        <span class="block text-xs text-muted-foreground"
                            >{{ row.published_services_count }} published</span
                        >
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="inline-flex gap-1">
                            <Button
                                size="sm"
                                variant="ghost"
                                :aria-label="`Edit ${row.name}`"
                                @click="openEditor('services', row)"
                            >
                                <Pencil class="size-4" />
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                :aria-label="`Delete ${row.name}`"
                                @click="openDelete('services', row)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </section>
        </template>

        <!-- Library categories -->
        <template v-else-if="tab === 'library'">
            <InfoCallout v-if="!canManageLibrary" tone="info" title="View only">
                <span class="inline-flex items-center gap-1.5"
                    ><Lock class="size-3.5" aria-hidden="true" /> Adding,
                    editing, reordering or deleting library categories needs a
                    content reviewer.</span
                >
            </InfoCallout>

            <EmptyState
                v-if="!libraryCategories.length && !isFiltered"
                :icon="FolderTree"
                title="No library categories yet"
                description="Create the first category to organise Dharma Library articles."
            />

            <DataTable
                v-else-if="libraryCategories.length"
                :columns="libraryColumns"
                :rows="libraryCategories"
                row-key="id"
            >
                <template #cell-order="{ row }">
                    <div class="inline-flex gap-1">
                        <Button
                            size="icon-sm"
                            variant="ghost"
                            :disabled="reordering || libraryPosition(row) === 0"
                            :aria-label="`Move ${row.name} up`"
                            @click="moveLibrary(row, -1)"
                        >
                            <ArrowUp class="size-4" />
                        </Button>
                        <Button
                            size="icon-sm"
                            variant="ghost"
                            :disabled="
                                reordering ||
                                libraryPosition(row) ===
                                    libraryCategories.length - 1
                            "
                            :aria-label="`Move ${row.name} down`"
                            @click="moveLibrary(row, 1)"
                        >
                            <ArrowDown class="size-4" />
                        </Button>
                    </div>
                </template>
                <template #cell-name="{ row }">
                    <div class="flex items-start gap-3 text-left">
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-xl bg-gold/12 text-gold"
                        >
                            <CategoryIcon :name="row.icon" />
                        </span>
                        <span class="min-w-0">
                            <span class="block font-medium"
                                >{{ row.name }}
                                <span
                                    v-if="row.name_te"
                                    class="font-normal text-muted-foreground"
                                    lang="te"
                                    >· {{ row.name_te }}</span
                                ></span
                            >
                            <span class="block text-xs text-muted-foreground"
                                >/{{ row.slug
                                }}{{
                                    row.name_te ? '' : ' · No Telugu name'
                                }}</span
                            >
                            <span
                                v-if="row.description"
                                class="mt-0.5 block max-w-prose text-xs text-muted-foreground"
                                >{{ row.description }}</span
                            >
                        </span>
                    </div>
                </template>
                <template #cell-accent="{ row }">
                    <span class="inline-flex items-center gap-2">
                        <span
                            class="size-4 rounded border border-border"
                            :style="{ background: row.accent ?? 'transparent' }"
                            aria-hidden="true"
                        />
                        <span class="font-mono text-xs">{{
                            row.accent ?? '—'
                        }}</span>
                    </span>
                </template>
                <template #cell-articles_count="{ row }">
                    <span class="tabular-nums">{{ row.articles_count }}</span>
                    <span class="block text-xs text-muted-foreground"
                        >{{ row.published_articles_count }} published</span
                    >
                </template>
                <template #cell-actions="{ row }">
                    <div class="inline-flex gap-1">
                        <Button
                            size="sm"
                            variant="ghost"
                            :aria-label="`Edit ${row.name}`"
                            @click="openEditor('library', row)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            :aria-label="`Delete ${row.name}`"
                            @click="openDelete('library', row)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </template>
            </DataTable>
        </template>

        <!-- Editor -->
        <ActionDialog
            v-if="canManage"
            v-model:open="editorOpen"
            :title="editorTitle"
            description="Changes are audited and show on the public site straight away."
            :submit-label="editing ? 'Save changes' : 'Create category'"
            :processing="form.processing"
            wide
            @submit="save"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    v-if="editorKind === 'services'"
                    id="category-domain"
                    label="Domain"
                    required
                    :hint="
                        editing
                            ? 'The domain is fixed once a category exists.'
                            : ''
                    "
                    :error="errors.domain"
                >
                    <NativeSelect
                        id="category-domain"
                        v-model="form.domain"
                        :options="domains"
                        :disabled="!!editing"
                    />
                </FormField>
                <FormField
                    id="category-name"
                    label="Name"
                    required
                    :error="errors.name"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="category-name"
                            v-model="form.name"
                            autocomplete="off"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid || undefined"
                        />
                    </template>
                </FormField>
                <FormField
                    id="category-slug"
                    label="URL slug"
                    :hint="
                        editorKind === 'services'
                            ? 'Unique within the domain. Generated from the name when empty.'
                            : 'Generated from the name when empty.'
                    "
                    :error="errors.slug"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="category-slug"
                            v-model="form.slug"
                            autocomplete="off"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid || undefined"
                        />
                    </template>
                </FormField>
                <FormField id="category-icon" label="Icon" :error="errors.icon">
                    <div class="flex items-center gap-2">
                        <NativeSelect
                            id="category-icon"
                            v-model="form.icon"
                            :options="icons"
                            placeholder="Default (tag)"
                        />
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-md border border-border text-gold"
                        >
                            <CategoryIcon :name="form.icon" />
                        </span>
                    </div>
                </FormField>
                <FormField
                    id="category-sort"
                    label="Sort position"
                    hint="Lower numbers come first. Leave blank to add at the end."
                    :error="errors.sort"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="category-sort"
                            v-model="form.sort"
                            type="number"
                            min="0"
                            max="999"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid || undefined"
                        />
                    </template>
                </FormField>
                <FormField
                    v-if="editorKind === 'library'"
                    id="category-accent"
                    label="Accent colour"
                    hint="Hex, e.g. #3D6DFF"
                    :error="errors.accent"
                >
                    <template #default="{ describedBy, invalid }">
                        <div class="flex gap-2">
                            <Input
                                id="category-accent"
                                v-model="form.accent"
                                placeholder="#3D6DFF"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid || undefined"
                            />
                            <span
                                class="size-9 shrink-0 rounded-md border border-border"
                                :style="{
                                    background: accentValid
                                        ? form.accent
                                        : 'transparent',
                                }"
                                aria-hidden="true"
                            />
                        </div>
                    </template>
                </FormField>
                <FormField
                    id="category-description"
                    label="Description"
                    class="sm:col-span-2"
                    :error="errors.description"
                >
                    <TextArea
                        id="category-description"
                        v-model="form.description"
                        :rows="2"
                    />
                </FormField>
                <FormField
                    id="category-name-te"
                    label="Telugu name"
                    hint="Shown on Telugu pages. Leave blank to fall back to English."
                    :error="errors.name_te"
                >
                    <template #default="{ describedBy, invalid }">
                        <Input
                            id="category-name-te"
                            v-model="form.name_te"
                            lang="te"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid || undefined"
                        />
                    </template>
                </FormField>
                <FormField
                    id="category-description-te"
                    label="Telugu description"
                    class="sm:col-span-2"
                    :error="errors.description_te"
                >
                    <TextArea
                        id="category-description-te"
                        v-model="form.description_te"
                        lang="te"
                        :rows="2"
                    />
                </FormField>
            </div>
        </ActionDialog>

        <!-- Delete -->
        <ActionDialog
            v-if="canManage && deleting"
            v-model:open="deleteOpen"
            :title="
                deleteBlocked
                    ? `${deleting.name} is in use`
                    : `Delete ${deleting.name}?`
            "
            :description="deleteMessage"
            :submit-label="deleteBlocked ? 'Cannot delete' : 'Delete category'"
            :processing="deleteForm.processing"
            :disabled="deleteBlocked"
            destructive
            @submit="runDelete"
        >
            <p v-if="deleteError" class="text-sm text-vermilion" role="alert">
                {{ deleteError }}
            </p>
        </ActionDialog>
    </div>
</template>
