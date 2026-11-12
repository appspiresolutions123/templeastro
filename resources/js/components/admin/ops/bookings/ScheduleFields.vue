<script setup lang="ts">
/*
 * Choose one of a provider's open slots, or a manual date and time (IST). Shows capacity per slot
 * and warns when a manual time overlaps a blocked or full slot (the server re-checks).
 */
import { computed } from 'vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import type { SlotOption } from '@/components/admin/ops/bookings/types';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/composables/useFormat';

const props = withDefaults(
    defineProps<{
        idPrefix: string;
        slots: SlotOption[];
        durationMinutes?: number | null;
        errors: Partial<
            Record<'slot_id' | 'starts_on' | 'starts_time', string>
        >;
        allowManual?: boolean;
    }>(),
    { durationMinutes: 60, allowManual: true },
);

const slotId = defineModel<number | string | null>('slotId', { default: '' });
const startsOn = defineModel<string>('startsOn', { default: '' });
const startsTime = defineModel<string>('startsTime', { default: '' });

const { appointment } = useFormat();

const slotOptions = computed(() =>
    props.slots.map((slot) => ({
        value: slot.id,
        label: `${appointment(slot.starts_at, slot.timezone)} · ${slot.blocked ? 'blocked' : `${slot.used}/${slot.capacity} held`}${slot.mode ? ` · ${slot.mode.replace('_', ' ')}` : ''}`,
        disabled: !slot.available,
    })),
);

const usingSlot = computed(() => slotId.value !== '' && slotId.value !== null);

const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
}).format(new Date());

/** Client-side hint only: does the manual time overlap a blocked or full slot? */
const manualConflict = computed(() => {
    if (usingSlot.value || !startsOn.value || !startsTime.value) {
        return null;
    }

    const start = new Date(
        `${startsOn.value}T${startsTime.value}:00+05:30`,
    ).getTime();
    const end = start + (props.durationMinutes ?? 60) * 60_000;

    return (
        props.slots.find((slot) => {
            const overlaps =
                new Date(slot.starts_at).getTime() < end &&
                new Date(slot.ends_at).getTime() > start;

            return overlaps && !slot.available;
        }) ?? null
    );
});
</script>

<template>
    <div class="grid gap-4 rounded-xl border border-border/80 bg-muted/20 p-4">
        <FormField
            :id="`${idPrefix}-slot`"
            label="Open slot"
            :error="errors.slot_id"
            hint="Provider calendar for the next 45 days. Blocked or fully held slots cannot be chosen."
        >
            <template #default="{ id, describedBy, invalid }">
                <NativeSelect
                    :id="id"
                    v-model="slotId"
                    :options="slotOptions"
                    :placeholder="
                        slots.length
                            ? allowManual
                                ? 'No slot — enter a time instead'
                                : 'Choose a slot'
                            : 'No open slots — enter a time'
                    "
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                />
            </template>
        </FormField>

        <fieldset
            v-if="allowManual"
            class="grid gap-3 sm:grid-cols-2"
            :disabled="usingSlot"
        >
            <legend
                class="mb-2 text-sm font-medium"
                :class="usingSlot ? 'text-muted-foreground' : ''"
            >
                Or a manual time
                <span class="font-normal text-muted-foreground"
                    >(India Standard Time, IST)</span
                >
            </legend>
            <FormField
                :id="`${idPrefix}-date`"
                label="Date"
                :error="errors.starts_on"
            >
                <template #default="{ id, describedBy, invalid }">
                    <Input
                        :id="id"
                        v-model="startsOn"
                        type="date"
                        :min="today"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
            <FormField
                :id="`${idPrefix}-time`"
                label="Start time"
                :error="errors.starts_time"
            >
                <template #default="{ id, describedBy, invalid }">
                    <Input
                        :id="id"
                        v-model="startsTime"
                        type="time"
                        step="300"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                    />
                </template>
            </FormField>
        </fieldset>

        <p
            v-if="manualConflict"
            class="rounded-lg bg-warning/10 px-3 py-2 text-sm text-warning"
            role="status"
        >
            This overlaps a
            {{ manualConflict.blocked ? 'blocked' : 'fully held' }} slot ({{
                appointment(manualConflict.starts_at, manualConflict.timezone)
            }}). Choose another time.
        </p>
    </div>
</template>
