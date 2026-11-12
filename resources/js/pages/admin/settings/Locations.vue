<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { MapPin, Pencil, Plus, SearchX } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import DataTable from '@/components/admin/DataTable.vue';
import FormField from '@/components/admin/editorial/FormField.vue';
import ListToolbar from '@/components/admin/list/ListToolbar.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import { useQueryFilters } from '@/components/admin/ops/useQueryFilters';
import SettingsNav from '@/components/admin/editorial/SettingsNav.vue';
import ToggleSwitch from '@/components/admin/editorial/ToggleSwitch.vue';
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
import { index, store, update } from '@/routes/admin/settings/locations';
import type { CityRow } from '@/types/admin-editorial';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: '/admin/settings' },
            { title: 'Locations', href: '/admin/settings/locations' },
        ],
    },
});

type LocationFilters = {
    search: string | null;
    zone: string | null;
    panchangam: string | null;
    sort: string;
};

const props = defineProps<{
    cities: CityRow[];
    filters: LocationFilters;
    totalCities: number;
}>();

const {
    filters,
    apply,
    applyDebounced,
    clear,
    remove,
    chips,
    sortBy,
    processing,
} = useQueryFilters<LocationFilters>(index.url(), {
    search: props.filters.search ?? '',
    zone: props.filters.zone ?? '',
    panchangam: props.filters.panchangam ?? '',
    sort: props.filters.sort,
});

const zoneOptions = [
    { value: 'yes', label: 'Service zone' },
    { value: 'no', label: 'Not a service zone' },
];
const panchangamOptions = [
    { value: 'yes', label: 'Panchangam supported' },
    { value: 'no', label: 'No Panchangam' },
];
const activeChips = computed(() =>
    chips({
        search: { label: 'Search' },
        zone: { label: 'Services', options: zoneOptions },
        panchangam: { label: 'Panchangam', options: panchangamOptions },
    }),
);

const closeForm = (value: boolean) => {
    if (
        !value &&
        form.isDirty &&
        !window.confirm('Discard your unsaved changes to this city?')
    ) {
        return;
    }

    open.value = value;
};

const editing = ref<CityRow | null>(null);
const open = ref(false);
const form = useForm({
    name: '',
    name_te: '',
    slug: '',
    state: '',
    aliases: '',
    latitude: '' as string | number,
    longitude: '' as string | number,
    timezone: 'Asia/Kolkata',
    postcode_prefixes: '',
    is_service_zone: false,
    is_panchangam_supported: false,
});
const errors = computed(() => form.errors as Record<string, string>);

const openForm = (city: CityRow | null) => {
    editing.value = city;
    form.defaults({
        name: city?.name ?? '',
        name_te: city?.name_te ?? '',
        slug: city?.slug ?? '',
        state: city?.state ?? '',
        aliases: (city?.aliases ?? []).join(', '),
        latitude: city?.latitude ?? '',
        longitude: city?.longitude ?? '',
        timezone: city?.timezone ?? 'Asia/Kolkata',
        postcode_prefixes: (city?.postcode_prefixes ?? []).join(', '),
        is_service_zone: city?.is_service_zone ?? false,
        is_panchangam_supported: city?.is_panchangam_supported ?? false,
    });
    form.reset();
    form.clearErrors();
    open.value = true;
};

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value) {
        form.put(update.url(editing.value.id), options);
    } else {
        form.post(store.url(), options);
    }
};

const firstError = (prefix: string) =>
    Object.entries(errors.value).find(([k]) => k.startsWith(prefix))?.[1];

const columns = [
    { key: 'name', label: 'City', sortable: 'name' },
    { key: 'coverage', label: 'Coverage' },
    {
        key: 'temples',
        label: 'Temples',
        sortable: 'temples',
        class: 'text-right',
    },
    {
        key: 'postcodes',
        label: 'Postcode prefixes',
        class: 'hidden lg:table-cell',
        hideOnMobile: true,
    },
    {
        key: 'timezone',
        label: 'Timezone',
        class: 'hidden xl:table-cell',
        hideOnMobile: true,
    },
    { key: 'actions', label: '', class: 'w-12 text-right' },
];
</script>

<template>
    <Head title="Locations" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Locations"
            description="Cities, service zones and Panchangam coverage. Bookings accept only service-zone postcodes."
        >
            <template #actions
                ><Button @click="openForm(null)"
                    ><Plus class="size-4" /> Add city</Button
                ></template
            >
        </AdminPageHeader>
        <SettingsNav />

        <ListToolbar
            v-model:search="filters.search"
            search-placeholder="City, state or alias"
            search-label="Search cities"
            :total="cities.length"
            :noun="['city', 'cities']"
            :chips="activeChips"
            label="City filters"
            @search="applyDebounced()"
            @remove="remove"
            @clear="clear()"
        >
            <NativeSelect
                v-model="filters.zone"
                aria-label="Service zone"
                :options="zoneOptions"
                placeholder="Any service coverage"
                @change="apply()"
            />
            <NativeSelect
                v-model="filters.panchangam"
                aria-label="Panchangam coverage"
                :options="panchangamOptions"
                placeholder="Any Panchangam coverage"
                @change="apply()"
            />
        </ListToolbar>

        <EmptyState
            v-if="!cities.length && !processing"
            :icon="totalCities ? SearchX : MapPin"
            :title="
                totalCities ? 'No cities match these filters' : 'No cities yet'
            "
        >
            <Button
                v-if="totalCities"
                variant="outline"
                size="sm"
                @click="clear()"
                >Clear filters</Button
            >
            <Button v-else size="sm" @click="openForm(null)"
                ><Plus class="size-4" /> Add city</Button
            >
        </EmptyState>

        <DataTable
            v-else
            :columns="columns"
            :rows="cities"
            row-key="id"
            :sort="filters.sort"
            :loading="processing"
            caption="Cities"
            @sort="sortBy"
        >
            <template #cell-name="{ row }">
                <button
                    type="button"
                    class="block text-left"
                    @click="openForm(row)"
                >
                    <span class="block font-medium hover:text-gold"
                        >{{ row.name }}
                        <span
                            v-if="row.name_te"
                            class="font-normal text-muted-foreground"
                            lang="te"
                            >· {{ row.name_te }}</span
                        ></span
                    >
                    <span class="text-xs text-muted-foreground"
                        >{{ row.state }} · /{{ row.slug }}</span
                    >
                    <span
                        v-if="row.aliases.length"
                        class="block text-xs text-muted-foreground"
                        >Also: {{ row.aliases.join(', ') }}</span
                    >
                </button>
            </template>
            <template #cell-timezone="{ row }"
                ><span class="font-mono text-xs">{{
                    row.timezone
                }}</span></template
            >
            <template #cell-coverage="{ row }">
                <div class="flex flex-wrap justify-end gap-1 md:justify-start">
                    <span
                        v-if="row.is_service_zone"
                        class="rounded-full bg-success/12 px-2 py-0.5 text-[11px] text-success"
                        >Services</span
                    >
                    <span
                        v-if="row.is_panchangam_supported"
                        class="rounded-full bg-primary/12 px-2 py-0.5 text-[11px] text-info"
                        >Panchangam</span
                    >
                    <span
                        v-if="
                            !row.is_service_zone && !row.is_panchangam_supported
                        "
                        class="text-xs text-muted-foreground"
                        >Listing only</span
                    >
                </div>
            </template>
            <template #cell-temples="{ row }"
                ><span class="tabular-nums">{{
                    row.temples_count
                }}</span></template
            >
            <template #cell-postcodes="{ row }"
                ><span class="text-xs">{{
                    row.postcode_prefixes.join(', ') || '—'
                }}</span></template
            >
            <template #cell-actions="{ row }"
                ><Button
                    size="icon-sm"
                    variant="ghost"
                    :aria-label="`Edit ${row.name}`"
                    @click="openForm(row)"
                    ><Pencil class="size-4" /></Button
            ></template>
        </DataTable>

        <Dialog :open="open" @update:open="closeForm">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <form class="flex flex-col gap-4" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{
                            editing ? `Edit ${editing.name}` : 'Add city'
                        }}</DialogTitle>
                        <DialogDescription
                            >Changes to coverage flags take effect immediately
                            and are audited.</DialogDescription
                        >
                    </DialogHeader>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField
                            id="city-name"
                            label="Name"
                            :error="errors.name"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.name"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-te"
                            label="Telugu name"
                            :error="errors.name_te"
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="form.name_te"
                                    lang="te"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-state"
                            label="State"
                            :error="errors.state"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.state"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-slug"
                            label="URL slug"
                            :error="errors.slug"
                            hint="Generated from the name when empty."
                        >
                            <template #default="{ id, describedby }"
                                ><Input
                                    :id="id"
                                    v-model="form.slug"
                                    :aria-describedby="describedby"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-lat"
                            label="Latitude"
                            :error="errors.latitude"
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="form.latitude"
                                    inputmode="decimal"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-lng"
                            label="Longitude"
                            :error="errors.longitude"
                        >
                            <template #default="{ id }"
                                ><Input
                                    :id="id"
                                    v-model="form.longitude"
                                    inputmode="decimal"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-tz"
                            label="IANA timezone"
                            :error="errors.timezone"
                            required
                        >
                            <template #default="{ id, invalid }"
                                ><Input
                                    :id="id"
                                    v-model="form.timezone"
                                    :aria-invalid="invalid || undefined"
                            /></template>
                        </FormField>
                        <FormField
                            id="city-postcodes"
                            label="Postcode prefixes"
                            :error="firstError('postcode_prefixes')"
                            hint="Comma separated, e.g. 500, 501"
                        >
                            <template #default="{ id, describedby }"
                                ><Input
                                    :id="id"
                                    v-model="form.postcode_prefixes"
                                    :aria-describedby="describedby"
                            /></template>
                        </FormField>
                    </div>
                    <FormField
                        id="city-aliases"
                        label="Aliases"
                        :error="firstError('aliases')"
                        hint="Comma separated spellings, e.g. Vizag, Visakha"
                    >
                        <template #default="{ id, describedby }"
                            ><Input
                                :id="id"
                                v-model="form.aliases"
                                :aria-describedby="describedby"
                        /></template>
                    </FormField>
                    <ToggleSwitch
                        id="city-zone"
                        v-model="form.is_service_zone"
                        label="Service zone"
                        description="Home and on-site services can be booked here."
                    />
                    <ToggleSwitch
                        id="city-panchangam"
                        v-model="form.is_panchangam_supported"
                        label="Panchangam supported"
                        description="Reviewed daily data may be imported and shown for this city."
                    />
                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="closeForm(false)"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            editing ? 'Save changes' : 'Add city'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
