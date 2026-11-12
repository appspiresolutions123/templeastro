<script setup lang="ts">
/*
 * Repeater for service-specific intake questions shown in the public booking wizard.
 * Keys are generated from the label when left blank; required answers are enforced server-side.
 */
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { nextTick } from 'vue';
import type { IntakeQuestion } from '@/components/admin/ops/services/types';
import FormField from '@/components/admin/ops/FormField.vue';
import NativeSelect from '@/components/admin/ops/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const model = defineModel<IntakeQuestion[]>({ default: () => [] });

defineProps<{ errors: Record<string, string | undefined> }>();

const types = [
    { value: 'text', label: 'Short text' },
    { value: 'textarea', label: 'Long text' },
    { value: 'select', label: 'Choice (list)' },
    { value: 'yes_no', label: 'Yes / no' },
];

const add = async () => {
    model.value = [
        ...model.value,
        {
            key: '',
            label: '',
            label_te: '',
            type: 'text',
            options: [],
            required: false,
            help: '',
        },
    ];
    await nextTick();
    document
        .getElementById(`question-${model.value.length - 1}-label`)
        ?.focus();
};

const patch = (index: number, changes: Partial<IntakeQuestion>) => {
    model.value = model.value.map((row, i) =>
        i === index ? { ...row, ...changes } : row,
    );
};

const remove = (index: number) => {
    model.value = model.value.filter((_, i) => i !== index);
};

const move = (index: number, direction: -1 | 1) => {
    const target = index + direction;

    if (target < 0 || target >= model.value.length) {
        return;
    }

    const rows = [...model.value];
    [rows[index], rows[target]] = [rows[target], rows[index]];
    model.value = rows;
};

const optionsText = (row: IntakeQuestion) => row.options.join('\n');
const setOptions = (index: number, event: Event) =>
    patch(index, {
        options: (event.target as HTMLTextAreaElement).value
            .split('\n')
            .map((option) => option.trim())
            .filter(Boolean),
    });
const setRequired = (index: number, event: Event) =>
    patch(index, { required: (event.target as HTMLInputElement).checked });
const setType = (index: number, value: string | number | null) =>
    patch(index, { type: String(value) as IntakeQuestion['type'] });
</script>

<template>
    <div class="grid gap-4">
        <p v-if="!model.length" class="text-sm text-muted-foreground">
            No extra questions. The wizard asks only the standard details for
            this domain.
        </p>
        <fieldset
            v-for="(row, index) in model"
            :key="index"
            class="grid gap-3 rounded-xl border border-border/70 p-4 sm:grid-cols-2"
        >
            <legend class="px-1 text-sm font-medium">
                Question {{ index + 1 }}
            </legend>
            <FormField
                :id="`question-${index}-label`"
                label="Question (English)"
                required
                :error="errors[`intake_questions.${index}.label`]"
            >
                <Input
                    :id="`question-${index}-label`"
                    :model-value="row.label"
                    @update:model-value="
                        patch(index, { label: String($event) })
                    "
                />
            </FormField>
            <FormField
                :id="`question-${index}-label-te`"
                label="Question (Telugu)"
                :error="errors[`intake_questions.${index}.label_te`]"
            >
                <Input
                    :id="`question-${index}-label-te`"
                    :model-value="row.label_te"
                    lang="te"
                    @update:model-value="
                        patch(index, { label_te: String($event) })
                    "
                />
            </FormField>
            <FormField
                :id="`question-${index}-type`"
                label="Answer type"
                :error="errors[`intake_questions.${index}.type`]"
            >
                <NativeSelect
                    :id="`question-${index}-type`"
                    :model-value="row.type"
                    :options="types"
                    @update:model-value="setType(index, $event)"
                />
            </FormField>
            <FormField
                :id="`question-${index}-key`"
                label="Key"
                hint="Lowercase letters, numbers and underscores. Blank = from the label."
                :error="errors[`intake_questions.${index}.key`]"
            >
                <Input
                    :id="`question-${index}-key`"
                    :model-value="row.key"
                    autocomplete="off"
                    @update:model-value="patch(index, { key: String($event) })"
                />
            </FormField>
            <FormField
                v-if="row.type === 'select'"
                :id="`question-${index}-options`"
                label="Options (one per line)"
                class="sm:col-span-2"
                required
                :error="errors[`intake_questions.${index}.options`]"
            >
                <textarea
                    :id="`question-${index}-options`"
                    :value="optionsText(row)"
                    rows="3"
                    class="w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                    @change="setOptions(index, $event)"
                />
            </FormField>
            <FormField
                :id="`question-${index}-help`"
                label="Help text"
                class="sm:col-span-2"
                :error="errors[`intake_questions.${index}.help`]"
            >
                <Input
                    :id="`question-${index}-help`"
                    :model-value="row.help"
                    @update:model-value="patch(index, { help: String($event) })"
                />
            </FormField>
            <div
                class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2"
            >
                <label class="inline-flex min-h-9 items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        :checked="row.required"
                        class="size-4 accent-[var(--primary)]"
                        @change="setRequired(index, $event)"
                    />
                    Required answer
                </label>
                <div class="flex gap-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :disabled="index === 0"
                        :aria-label="`Move question ${index + 1} up`"
                        @click="move(index, -1)"
                        ><ArrowUp aria-hidden="true"
                    /></Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :disabled="index === model.length - 1"
                        :aria-label="`Move question ${index + 1} down`"
                        @click="move(index, 1)"
                        ><ArrowDown aria-hidden="true"
                    /></Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :aria-label="`Remove question ${index + 1}`"
                        @click="remove(index)"
                        ><Trash2 aria-hidden="true"
                    /></Button>
                </div>
            </div>
        </fieldset>
        <p v-if="errors.intake_questions" class="text-sm text-vermilion">
            {{ errors.intake_questions }}
        </p>
        <div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="model.length >= 12"
                @click="add"
                ><Plus aria-hidden="true" /> Add question</Button
            >
        </div>
    </div>
</template>
