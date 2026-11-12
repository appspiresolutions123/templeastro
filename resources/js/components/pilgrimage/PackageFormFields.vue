<script setup lang="ts">
/*
 * Package fields shared by the operator portal (proposal) and the admin form (direct edit).
 * The page owns the form; the cover image field comes through the `image` slot.
 */
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import type { PackageForm } from '@/components/pilgrimage/usePackageForm';
import LinesEditor from '@/components/partner/LinesEditor.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import type { PackageFormOptions } from '@/types/pilgrimage';

const props = defineProps<{ form: PackageForm; options: PackageFormOptions }>();

const { t } = useTrans();
const templeToAdd = ref<number | string>('');
const errors = computed(
    () => props.form.errors as Record<string, string | undefined>,
);

const templeLabel = (id: number) =>
    props.options.temples.find((option) => option.value === id)?.label ??
    `#${id}`;
const availableTemples = computed(() =>
    props.options.temples.filter(
        (option) => !props.form.temple_ids.includes(option.value),
    ),
);

const addTemple = () => {
    if (templeToAdd.value !== '') {
        props.form.temple_ids = [
            ...props.form.temple_ids,
            Number(templeToAdd.value),
        ];
        templeToAdd.value = '';
    }
};
const moveTemple = (index: number, delta: number) => {
    const ids = [...props.form.temple_ids];
    const target = index + delta;

    if (target >= 0 && target < ids.length) {
        [ids[index], ids[target]] = [ids[target], ids[index]];
        props.form.temple_ids = ids;
    }
};
const removeTemple = (index: number) => {
    props.form.temple_ids = props.form.temple_ids.filter((_, i) => i !== index);
};

const addDay = () =>
    props.form.itinerary.push({
        title: '',
        details: '',
        te_title: '',
        te_details: '',
    });
const removeDay = (index: number) => props.form.itinerary.splice(index, 1);
</script>

<template>
    <div class="grid gap-6">
        <Panel :title="t('Basics')">
            <div class="grid gap-4 md:grid-cols-2">
                <FormField
                    id="pkg-title"
                    :label="t('Package title')"
                    required
                    class="md:col-span-2"
                    :error="form.errors.title"
                >
                    <Input
                        id="pkg-title"
                        v-model="form.title"
                        maxlength="160"
                        :placeholder="
                            t('e.g. Tirupati Tirumala 2N/3D from Hyderabad')
                        "
                    />
                </FormField>
                <FormField
                    id="pkg-summary"
                    :label="t('Short summary')"
                    required
                    class="md:col-span-2"
                    :hint="t('One or two sentences shown on package cards.')"
                    :error="form.errors.summary"
                >
                    <TextArea
                        id="pkg-summary"
                        v-model="form.summary"
                        :rows="2"
                        maxlength="500"
                    />
                </FormField>
                <FormField
                    id="pkg-description"
                    :label="t('Full description')"
                    class="md:col-span-2"
                    :error="form.errors.description"
                >
                    <TextArea
                        id="pkg-description"
                        v-model="form.description"
                        :rows="5"
                        maxlength="6000"
                    />
                </FormField>
                <div class="md:col-span-2"><slot name="image" /></div>
            </div>
        </Panel>

        <Panel
            :title="t('Temples and route')"
            :description="
                t(
                    'Temples in the order the group visits them. Each links to its temple page.',
                )
            "
        >
            <div class="grid gap-5">
                <div class="grid gap-2">
                    <p class="text-sm font-medium">
                        {{ t('Temples visited') }}
                        <span class="text-vermilion">*</span>
                    </p>
                    <ol v-if="form.temple_ids.length" class="grid gap-2">
                        <li
                            v-for="(id, index) in form.temple_ids"
                            :key="id"
                            class="flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm"
                        >
                            <span
                                class="w-5 text-xs text-muted-foreground tabular-nums"
                                >{{ index + 1 }}.</span
                            >
                            <span class="min-w-0 flex-1 truncate">{{
                                templeLabel(id)
                            }}</span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="t('Move up')"
                                :disabled="index === 0"
                                @click="moveTemple(index, -1)"
                                ><ArrowUp aria-hidden="true"
                            /></Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="t('Move down')"
                                :disabled="index === form.temple_ids.length - 1"
                                @click="moveTemple(index, 1)"
                                ><ArrowDown aria-hidden="true"
                            /></Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="t('Remove temple')"
                                @click="removeTemple(index)"
                                ><Trash2 aria-hidden="true"
                            /></Button>
                        </li>
                    </ol>
                    <div class="flex gap-2">
                        <label for="pkg-temple-add" class="sr-only">{{
                            t('Add a temple')
                        }}</label>
                        <NativeSelect
                            id="pkg-temple-add"
                            v-model="templeToAdd"
                            :options="availableTemples"
                            :placeholder="t('Choose a temple to add')"
                            class="flex-1"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="templeToAdd === ''"
                            @click="addTemple"
                            ><Plus aria-hidden="true" /> {{ t('Add') }}</Button
                        >
                    </div>
                    <p
                        v-if="errors.temple_ids || errors['temple_ids.0']"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        {{ errors.temple_ids ?? errors['temple_ids.0'] }}
                    </p>
                </div>
                <CheckboxGroup
                    v-model="form.departure_city_ids"
                    name="departure_city_ids"
                    :legend="t('Departure cities')"
                    :options="options.cities"
                    :error="form.errors.departure_city_ids"
                />
                <div class="grid gap-4 sm:grid-cols-4">
                    <FormField
                        id="pkg-days"
                        :label="t('Days')"
                        required
                        :error="form.errors.duration_days"
                    >
                        <Input
                            id="pkg-days"
                            v-model="form.duration_days"
                            type="number"
                            min="1"
                            max="30"
                        />
                    </FormField>
                    <FormField
                        id="pkg-nights"
                        :label="t('Nights')"
                        required
                        :error="form.errors.duration_nights"
                    >
                        <Input
                            id="pkg-nights"
                            v-model="form.duration_nights"
                            type="number"
                            min="0"
                            max="29"
                        />
                    </FormField>
                    <FormField
                        id="pkg-transport"
                        :label="t('Travel by')"
                        required
                        :error="form.errors.transport_mode"
                    >
                        <NativeSelect
                            id="pkg-transport"
                            v-model="form.transport_mode"
                            :options="options.transport"
                        />
                    </FormField>
                    <FormField
                        id="pkg-stay"
                        :label="t('Stay')"
                        required
                        :error="form.errors.stay_category"
                    >
                        <NativeSelect
                            id="pkg-stay"
                            v-model="form.stay_category"
                            :options="options.stays"
                        />
                    </FormField>
                    <FormField
                        id="pkg-min"
                        :label="t('Minimum group')"
                        :error="form.errors.group_size_min"
                    >
                        <Input
                            id="pkg-min"
                            v-model="form.group_size_min"
                            type="number"
                            min="1"
                        />
                    </FormField>
                    <FormField
                        id="pkg-max"
                        :label="t('Maximum group')"
                        :error="form.errors.group_size_max"
                    >
                        <Input
                            id="pkg-max"
                            v-model="form.group_size_max"
                            type="number"
                            min="1"
                        />
                    </FormField>
                </div>
            </div>
        </Panel>

        <Panel :title="t('Day-by-day itinerary')">
            <ol class="grid gap-4">
                <li
                    v-for="(day, index) in form.itinerary"
                    :key="index"
                    class="grid gap-3 rounded-xl border border-border p-4"
                >
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold text-gold">
                            {{ t('Day :day', { day: index + 1 }) }}
                        </p>
                        <Button
                            v-if="form.itinerary.length > 1"
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removeDay(index)"
                            ><Trash2 aria-hidden="true" />
                            {{ t('Remove day') }}</Button
                        >
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        <FormField
                            :id="`day-${index}-title`"
                            :label="t('Title')"
                            required
                            :error="errors[`itinerary.${index}.title`]"
                        >
                            <Input
                                :id="`day-${index}-title`"
                                v-model="day.title"
                                maxlength="160"
                            />
                        </FormField>
                        <FormField
                            :id="`day-${index}-te-title`"
                            :label="t('Title in Telugu')"
                        >
                            <Input
                                :id="`day-${index}-te-title`"
                                v-model="day.te_title"
                                maxlength="160"
                                lang="te"
                            />
                        </FormField>
                        <FormField
                            :id="`day-${index}-details`"
                            :label="t('What happens')"
                        >
                            <TextArea
                                :id="`day-${index}-details`"
                                v-model="day.details"
                                :rows="3"
                                maxlength="1500"
                            />
                        </FormField>
                        <FormField
                            :id="`day-${index}-te-details`"
                            :label="t('What happens (Telugu)')"
                        >
                            <TextArea
                                :id="`day-${index}-te-details`"
                                v-model="day.te_details"
                                :rows="3"
                                maxlength="1500"
                                lang="te"
                            />
                        </FormField>
                    </div>
                </li>
            </ol>
            <p
                v-if="form.errors.itinerary"
                class="mt-2 text-sm text-vermilion"
                role="alert"
            >
                {{ form.errors.itinerary }}
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="mt-3"
                @click="addDay"
                ><Plus aria-hidden="true" /> {{ t('Add a day') }}</Button
            >
        </Panel>

        <Panel :title="t('What is included')">
            <div class="grid gap-6 md:grid-cols-2">
                <LinesEditor
                    id="inclusions"
                    v-model="form.inclusions"
                    :legend="t('Included')"
                    :error="form.errors.inclusions"
                />
                <LinesEditor
                    id="exclusions"
                    v-model="form.exclusions"
                    :legend="t('Not included')"
                    :hint="t('Darshan and seva tickets are always excluded.')"
                    :error="form.errors.exclusions"
                />
                <label
                    class="flex items-center gap-2 text-sm font-medium md:col-span-2"
                >
                    <input
                        v-model="form.elderly_friendly"
                        type="checkbox"
                        class="size-4 accent-gold"
                    />
                    {{
                        t(
                            'Elderly-friendly (short walks, rest stops, help for seniors)',
                        )
                    }}
                </label>
                <FormField
                    id="pkg-access"
                    :label="t('Accessibility notes')"
                    class="md:col-span-2"
                    :error="form.errors.accessibility_notes"
                >
                    <TextArea
                        id="pkg-access"
                        v-model="form.accessibility_notes"
                        :rows="2"
                        maxlength="1500"
                    />
                </FormField>
            </div>
        </Panel>

        <Panel :title="t('Price and terms')">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="pkg-adult"
                    :label="t('Price per adult (₹)')"
                    required
                    :error="form.errors.price_adult_rupees"
                >
                    <Input
                        id="pkg-adult"
                        v-model="form.price_adult_rupees"
                        type="number"
                        min="100"
                        step="1"
                        inputmode="numeric"
                    />
                </FormField>
                <FormField
                    id="pkg-child"
                    :label="t('Price per child (₹)')"
                    :hint="t('Leave blank to charge the adult price.')"
                    :error="form.errors.price_child_rupees"
                >
                    <Input
                        id="pkg-child"
                        v-model="form.price_child_rupees"
                        type="number"
                        min="0"
                        step="1"
                        inputmode="numeric"
                    />
                </FormField>
                <FormField
                    id="pkg-terms"
                    :label="t('Cancellation terms')"
                    required
                    class="sm:col-span-2"
                    :error="form.errors.cancellation_terms"
                >
                    <TextArea
                        id="pkg-terms"
                        v-model="form.cancellation_terms"
                        :rows="3"
                        maxlength="3000"
                    />
                </FormField>
            </div>
        </Panel>

        <Panel
            :title="t('Telugu version')"
            :description="
                t(
                    'Shown to devotees who browse in Telugu. Leave blank to show the English text.',
                )
            "
        >
            <div class="grid gap-4" lang="te">
                <FormField
                    id="te_title"
                    :label="t('Title in Telugu')"
                    :error="form.errors.te_title"
                >
                    <Input
                        id="te_title"
                        v-model="form.te_title"
                        maxlength="160"
                    />
                </FormField>
                <FormField
                    id="te_summary"
                    :label="t('Summary in Telugu')"
                    :error="form.errors.te_summary"
                >
                    <TextArea
                        id="te_summary"
                        v-model="form.te_summary"
                        :rows="2"
                        maxlength="500"
                    />
                </FormField>
                <FormField
                    id="te_description"
                    :label="t('Description in Telugu')"
                    :error="form.errors.te_description"
                >
                    <TextArea
                        id="te_description"
                        v-model="form.te_description"
                        :rows="4"
                        maxlength="6000"
                    />
                </FormField>
                <FormField
                    id="te_access"
                    :label="t('Accessibility notes in Telugu')"
                    :error="form.errors.te_accessibility_notes"
                >
                    <TextArea
                        id="te_access"
                        v-model="form.te_accessibility_notes"
                        :rows="2"
                        maxlength="1500"
                    />
                </FormField>
                <FormField
                    id="te_terms"
                    :label="t('Cancellation terms in Telugu')"
                    :error="form.errors.te_cancellation_terms"
                >
                    <TextArea
                        id="te_terms"
                        v-model="form.te_cancellation_terms"
                        :rows="2"
                        maxlength="3000"
                    />
                </FormField>
            </div>
        </Panel>
    </div>
</template>
