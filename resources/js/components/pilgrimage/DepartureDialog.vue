<script setup lang="ts">
/*
 * Add or edit a departure (operator portal and admin). Changes apply immediately.
 */
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, watch } from 'vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import PartnerDialog from '@/components/partner/PartnerDialog.vue';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import type { ManagedDeparture, PilgrimageOption } from '@/types/pilgrimage';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
    departure: ManagedDeparture | null;
    packages?: (PilgrimageOption<number> & { city_ids?: number[] })[];
    packageId?: number | null;
    cities: PilgrimageOption<number>[];
    statuses: PilgrimageOption[];
    storeUrl: string;
    updateUrl: (id: number) => string;
}>();

const { t } = useTrans();

const blank = () => ({
    package_id: (props.packageId ?? props.packages?.[0]?.value ?? '') as
        | number
        | string,
    starts_on: '',
    reporting_time: '06:00',
    departure_city_id: '' as number | string,
    boarding_point: '',
    seats_total: 30 as number | string,
    seats_left: 30 as number | string,
    price_adult_rupees: '' as number | string,
    price_child_rupees: '' as number | string,
    status: 'open',
    note: '',
    expected_version: 0,
});

const form = useForm(blank());
let resetting = false;
const domainError = computed(
    () => (form.errors as Record<string, string | undefined>).domain,
);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.clearErrors();
    const d = props.departure;

    if (d) {
        form.defaults({
            ...blank(),
            starts_on: d.starts_on,
            reporting_time: d.reporting_time,
            departure_city_id: d.departure_city_id ?? '',
            boarding_point: d.boarding_point ?? '',
            seats_total: d.seats_total,
            seats_left: d.seats_left,
            price_adult_rupees: d.has_override ? d.price_adult_minor / 100 : '',
            price_child_rupees: d.has_override ? d.price_child_minor / 100 : '',
            status: d.status,
            note: d.note ?? '',
            expected_version: d.version,
        });
    } else {
        form.defaults(blank());
    }

    resetting = true;
    form.reset();
    void nextTick(() => (resetting = false));
});

/* Raising or lowering the seat total moves the seats left by the same amount. */
watch(
    () => form.seats_total,
    (next, previous) => {
        if (!resetting && props.departure && next !== '' && previous !== '') {
            form.seats_left = Math.max(
                0,
                Number(form.seats_left) + Number(next) - Number(previous),
            );
        }
    },
);

const cityOptions = computed(() => {
    const ids = props.packages?.find(
        (p) => p.value === Number(form.package_id),
    )?.city_ids;

    return ids?.length
        ? props.cities.filter((c) => ids.includes(c.value))
        : props.cities;
});

const send = () => {
    form.transform((data) => {
        const payload: Record<string, unknown> = {
            ...data,
            departure_city_id:
                data.departure_city_id === '' ? null : data.departure_city_id,
            price_adult_rupees:
                data.price_adult_rupees === '' ? null : data.price_adult_rupees,
            price_child_rupees:
                data.price_child_rupees === '' ? null : data.price_child_rupees,
        };

        if (props.departure) {
            delete payload.package_id;
        } else {
            delete payload.seats_left;
            delete payload.status;
            delete payload.expected_version;
        }

        return payload;
    });

    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (props.departure) {
        form.put(props.updateUrl(props.departure.id), options);
    } else {
        form.post(props.storeUrl, options);
    }
};
</script>

<template>
    <PartnerDialog
        v-model:open="open"
        wide
        :title="departure ? t('Edit departure') : t('Add a departure')"
        :description="
            departure
                ? t(
                      ':taken seats are taken by confirmed travellers and cannot be released here.',
                      { taken: departure.taken },
                  )
                : t(
                      'Seats left start at the seat total. Devotees can request it once the package is live.',
                  )
        "
        :submit-label="departure ? t('Save departure') : t('Add departure')"
        :processing="form.processing"
        @submit="send"
    >
        <p
            v-if="domainError"
            class="rounded-lg bg-vermilion/10 p-3 text-sm text-vermilion"
            role="alert"
        >
            {{ domainError }}
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <FormField
                v-if="!departure && packages"
                id="dep-package"
                :label="t('Package')"
                required
                class="sm:col-span-2"
                :error="form.errors.package_id"
            >
                <NativeSelect
                    id="dep-package"
                    v-model="form.package_id"
                    :options="packages"
                />
            </FormField>
            <FormField
                id="dep-date"
                :label="t('Departure date')"
                required
                :error="form.errors.starts_on"
            >
                <Input id="dep-date" v-model="form.starts_on" type="date" />
            </FormField>
            <FormField
                id="dep-time"
                :label="t('Reporting time')"
                :error="form.errors.reporting_time"
            >
                <Input
                    id="dep-time"
                    v-model="form.reporting_time"
                    type="time"
                />
            </FormField>
            <FormField
                id="dep-city"
                :label="t('Departure city')"
                :error="form.errors.departure_city_id"
            >
                <NativeSelect
                    id="dep-city"
                    v-model="form.departure_city_id"
                    :options="cityOptions"
                    :placeholder="t('Choose a city')"
                />
            </FormField>
            <FormField
                id="dep-point"
                :label="t('Boarding point')"
                :error="form.errors.boarding_point"
            >
                <Input
                    id="dep-point"
                    v-model="form.boarding_point"
                    maxlength="200"
                />
            </FormField>
            <FormField
                id="dep-seats"
                :label="t('Seats in total')"
                required
                :error="form.errors.seats_total"
            >
                <Input
                    id="dep-seats"
                    v-model="form.seats_total"
                    type="number"
                    min="1"
                    max="500"
                />
            </FormField>
            <FormField
                v-if="departure"
                id="dep-left"
                :label="t('Seats left')"
                :hint="t('Lower it when you sell seats offline.')"
                :error="form.errors.seats_left"
            >
                <Input
                    id="dep-left"
                    v-model="form.seats_left"
                    type="number"
                    min="0"
                    max="500"
                />
            </FormField>
            <FormField
                id="dep-adult"
                :label="t('Adult fare for this date (₹)')"
                :hint="t('Blank uses the package price.')"
                :error="form.errors.price_adult_rupees"
            >
                <Input
                    id="dep-adult"
                    v-model="form.price_adult_rupees"
                    type="number"
                    min="100"
                />
            </FormField>
            <FormField
                id="dep-child"
                :label="t('Child fare for this date (₹)')"
                :error="form.errors.price_child_rupees"
            >
                <Input
                    id="dep-child"
                    v-model="form.price_child_rupees"
                    type="number"
                    min="0"
                />
            </FormField>
            <FormField
                v-if="departure"
                id="dep-status"
                :label="t('Status')"
                :error="form.errors.status"
            >
                <NativeSelect
                    id="dep-status"
                    v-model="form.status"
                    :options="statuses"
                />
            </FormField>
            <FormField
                id="dep-note"
                :label="t('Note')"
                :error="form.errors.note"
            >
                <Input id="dep-note" v-model="form.note" maxlength="255" />
            </FormField>
        </div>
    </PartnerDialog>
</template>
