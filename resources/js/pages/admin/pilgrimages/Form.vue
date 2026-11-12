<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Archive,
    CalendarPlus,
    ExternalLink,
    Pause,
    Pencil,
    Rocket,
    Save,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    store as storeDeparture,
    update as updateDeparture,
} from '@/actions/App/Http/Controllers/Admin/Pilgrimage/DepartureController';
import {
    status as statusRoute,
    store,
    update,
} from '@/actions/App/Http/Controllers/Admin/Pilgrimage/PackageController';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import type { ActionMenuItem } from '@/components/admin/list/ActionMenu.vue';
import MediaPicker from '@/components/admin/MediaPicker.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import { useUnsavedChanges } from '@/components/admin/ops/useUnsavedChanges';
import DepartureDialog from '@/components/pilgrimage/DepartureDialog.vue';
import PackageFormFields from '@/components/pilgrimage/PackageFormFields.vue';
import { usePackageForm } from '@/components/pilgrimage/usePackageForm';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import type {
    Compliance,
    ManagedDeparture,
    PackageFormOptions,
    PackageFormValues,
} from '@/types/pilgrimage';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Packages', href: '/admin/pilgrimages' },
            { title: 'Package' },
        ],
    },
});

const props = defineProps<{
    package:
        | (PackageFormValues & {
              visible: boolean;
              operator_ready: boolean;
              public_url: string;
          })
        | null;
    options: PackageFormOptions & {
        operators: { value: string; label: string }[];
    };
    departures: ManagedDeparture[];
    operator: {
        id: number;
        name: string;
        verification_label: string;
        bookable: boolean;
        compliance: Compliance;
    } | null;
    stats: { trips: number; pending_proposal: number | null } | null;
    presetOperator: number | null;
}>();

const { date } = useFormat();
const editing = computed(() => props.package !== null);
const form = usePackageForm(props.package);
const operatorId = ref(
    props.presetOperator ? String(props.presetOperator) : '',
);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
const depOpen = ref(false);
const depEditing = ref<ManagedDeparture | null>(null);
const statuses = [
    { value: 'open', label: 'Open' },
    { value: 'closed', label: 'Closed for requests' },
    { value: 'cancelled', label: 'Cancelled' },
];

const save = () => {
    form.transform((data) => ({
        ...data,
        group_size_min: data.group_size_min === '' ? null : data.group_size_min,
        group_size_max: data.group_size_max === '' ? null : data.group_size_max,
        price_child_rupees:
            data.price_child_rupees === '' ? null : data.price_child_rupees,
        ...(props.package ? {} : { provider_id: operatorId.value }),
    }));

    if (props.package?.id) {
        form.put(update.url(props.package.id), { preserveScroll: true });
    } else {
        form.post(store.url());
    }
};

const setStatus = (status: string) => {
    if (props.package?.id) {
        router.post(
            statusRoute.url(props.package.id),
            { status },
            { preserveScroll: true },
        );
    }
};

const addDeparture = () => {
    depEditing.value = null;
    depOpen.value = true;
};
const editDeparture = (departure: ManagedDeparture) => {
    depEditing.value = departure;
    depOpen.value = true;
};

const departureUpdateUrl = (id: number) => updateDeparture.url(id);

useUnsavedChanges(() => form.isDirty && !form.processing);

const statusLabel = computed(() => {
    const status = props.package?.status ?? '';

    return status ? status.charAt(0).toUpperCase() + status.slice(1) : '';
});

const statusDialogOpen = ref(false);
const pendingStatus = ref<'paused' | 'archived' | null>(null);

const confirmStatus = (status: 'paused' | 'archived') => {
    pendingStatus.value = status;
    statusDialogOpen.value = true;
};

const applyPendingStatus = () => {
    if (pendingStatus.value) {
        setStatus(pendingStatus.value);
    }

    statusDialogOpen.value = false;
};

const menuItems = computed<ActionMenuItem[]>(() => {
    if (!props.package) {
        return [];
    }

    const items: ActionMenuItem[] = [];

    if (props.package.visible) {
        items.push({
            label: 'View public page',
            icon: ExternalLink,
            href: props.package.public_url,
            external: true,
        });
    }

    if (props.operator) {
        items.push({
            label: 'Operator record',
            icon: ExternalLink,
            href: `/admin/providers/${props.operator.id}`,
        });
    }

    if (props.package.status !== 'archived') {
        items.push({
            label: 'Archive package',
            icon: Archive,
            destructive: true,
            separated: items.length > 0,
            onSelect: () => confirmStatus('archived'),
        });
    }

    return items;
});
</script>

<template>
    <Head :title="package?.title ?? 'New package'" />

    <div class="flex flex-col gap-6">
        <AdminPageHeader
            :title="package?.title ?? 'New package'"
            :description="
                editing
                    ? undefined
                    : 'Create a draft for a tour operator. Publish it once the operator is verified and departures are added.'
            "
        >
            <template v-if="package" #badge>
                <StatusBadge
                    :tone="
                        package.visible
                            ? 'success'
                            : package.status === 'published'
                              ? 'warning'
                              : 'info'
                    "
                    :label="package.visible ? 'Live' : statusLabel"
                />
            </template>
            <template v-if="package" #meta>
                <p class="mt-1 text-sm text-muted-foreground">
                    <template v-if="operator">{{ operator.name }} · </template
                    >{{ departures.length }}
                    {{ departures.length === 1 ? 'departure' : 'departures'
                    }}<template v-if="stats">
                        · {{ stats.trips }} trip
                        {{
                            stats.trips === 1 ? 'request' : 'requests'
                        }}</template
                    >
                    <template v-if="stats?.pending_proposal">
                        ·
                        <Link
                            :href="`/admin/partner-changes/${stats.pending_proposal}`"
                            class="font-medium text-gold hover:underline"
                            >Operator proposal waiting</Link
                        ></template
                    >
                </p>
            </template>
            <template v-if="package" #actions>
                <ActionMenu :items="menuItems" />
                <Button
                    v-if="package.status !== 'published'"
                    :disabled="!package.operator_ready"
                    :title="
                        package.operator_ready
                            ? undefined
                            : 'The operator must be verified first'
                    "
                    @click="setStatus('published')"
                    ><Rocket aria-hidden="true" /> Publish</Button
                >
                <Button
                    v-else
                    variant="outline"
                    @click="confirmStatus('paused')"
                    ><Pause aria-hidden="true" /> Pause</Button
                >
            </template>
        </AdminPageHeader>

        <InfoCallout
            v-if="operator && !package?.operator_ready"
            tone="warning"
            title="Operator not ready to publish"
        >
            {{ operator.name }} must be approved and published as a provider ({{
                operator.verification_label
            }}) and have verified licence, tax and insurance details ({{
                operator.compliance.verified ? 'verified' : 'not verified'
            }}).
            <Link href="/admin/pilgrimages/operators" class="underline"
                >Open operator verification</Link
            >
        </InfoCallout>

        <Panel
            v-if="package"
            title="Departures"
            description="Seats and fares apply immediately."
            flush
        >
            <template #actions>
                <Button size="sm" @click="addDeparture"
                    ><CalendarPlus aria-hidden="true" /> Add departure</Button
                >
            </template>
            <p
                v-if="!departures.length"
                class="px-5 py-6 text-sm text-muted-foreground"
            >
                No departures yet.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead
                        class="border-b border-border text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th scope="col" class="px-5 py-2 font-medium">
                                Date
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                From
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Seats
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Fares
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Status
                            </th>
                            <th scope="col" class="px-5 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="departure in departures" :key="departure.id">
                            <td class="px-5 py-2 whitespace-nowrap">
                                {{ date(departure.starts_on) }} ·
                                {{ departure.reporting_time }}
                            </td>
                            <td class="px-3 py-2">
                                {{ departure.departure_city ?? '—' }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ departure.seats_left }} /
                                {{ departure.seats_total }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ departure.taken }} confirmed ·
                                    {{ departure.requests_count }}
                                    requests</span
                                >
                            </td>
                            <td class="px-3 py-2 text-xs whitespace-nowrap">
                                {{ departure.price_adult }} /
                                {{ departure.price_child }}
                            </td>
                            <td class="px-3 py-2">
                                <StatusBadge
                                    :tone="
                                        departure.is_open ? 'success' : 'muted'
                                    "
                                    :label="departure.status_label"
                                />
                            </td>
                            <td class="px-5 py-2 text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="editDeparture(departure)"
                                    ><Pencil aria-hidden="true" /> Edit</Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <form class="grid gap-6" novalidate @submit.prevent="save">
            <Panel v-if="!editing" title="Tour operator">
                <FormField
                    id="provider"
                    label="Operator"
                    required
                    :error="errors.provider_id"
                >
                    <NativeSelect
                        id="provider"
                        v-model="operatorId"
                        :options="options.operators"
                        placeholder="Choose a tour operator"
                    />
                </FormField>
            </Panel>
            <PackageFormFields :form="form" :options="options">
                <template #image>
                    <MediaPicker
                        id="package-cover"
                        v-model="form.cover_image_path"
                        label="Cover image"
                        help="From the media library, or a stock image path (images/stock/…)."
                        :error="form.errors.cover_image_path"
                    />
                </template>
            </PackageFormFields>
            <div
                class="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center justify-end gap-3 border-t border-border bg-background/95 px-4 py-3 backdrop-blur md:-mx-6 md:px-6"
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
                    <Save v-else aria-hidden="true" />
                    {{ editing ? 'Save changes' : 'Create draft' }}
                </Button>
            </div>
        </form>

        <ActionDialog
            v-model:open="statusDialogOpen"
            :title="
                pendingStatus === 'archived'
                    ? 'Archive this package?'
                    : 'Pause this package?'
            "
            :description="
                pendingStatus === 'archived'
                    ? 'It disappears from the site and the operator portal lists it as archived. Existing trips are not affected.'
                    : 'Devotees can no longer see or request it until you publish it again. Existing trips are not affected.'
            "
            :submit-label="pendingStatus === 'archived' ? 'Archive' : 'Pause'"
            destructive
            @submit="applyPendingStatus"
        />

        <DepartureDialog
            v-if="package"
            v-model:open="depOpen"
            :departure="depEditing"
            :package-id="package.id ?? null"
            :cities="options.cities"
            :statuses="statuses"
            :store-url="storeDeparture.url()"
            :update-url="departureUpdateUrl"
        />
    </div>
</template>
