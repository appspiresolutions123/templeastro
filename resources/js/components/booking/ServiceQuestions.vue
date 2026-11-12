<script setup lang="ts">
/*
 * Service-specific intake questions configured in the admin service editor (AD S09).
 * Required answers are validated on the server; ids follow the ErrorSummary convention.
 */
import { computed } from 'vue';
import ChoiceGroup from '@/components/booking/ChoiceGroup.vue';
import FormField from '@/components/booking/FormField.vue';
import SelectField from '@/components/booking/SelectField.vue';
import TextArea from '@/components/booking/TextArea.vue';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import type { WizardQuestion } from '@/types/services';

const answers = defineModel<Record<string, string>>({ required: true });

defineProps<{
    questions: WizardQuestion[];
    errors: Record<string, string | undefined>;
}>();

const { t } = useTrans();

const yesNo = computed(() => [
    { value: 'yes', label: t('Yes') },
    { value: 'no', label: t('No') },
]);

const value = (key: string) => answers.value[key] ?? '';
const setValue = (key: string, next: string | number | null) => {
    answers.value = {
        ...answers.value,
        [key]: next === null ? '' : String(next),
    };
};
const choices = (question: WizardQuestion) =>
    question.options.map((option) => ({ value: option, label: option }));
</script>

<template>
    <section
        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
        aria-labelledby="service-questions-heading"
    >
        <div>
            <h2 id="service-questions-heading" class="text-lg font-semibold">
                {{ t('A few questions for this service') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('Your answers help the team prepare the right offer.') }}
            </p>
        </div>
        <template v-for="question in questions" :key="question.key">
            <ChoiceGroup
                v-if="question.type === 'yes_no'"
                :name="`answers-${question.key}`"
                :legend="question.label"
                :options="yesNo"
                :model-value="value(question.key) || null"
                :hint="question.help ?? ''"
                :error="errors[`answers.${question.key}`]"
                @update:model-value="setValue(question.key, $event)"
            />
            <FormField
                v-else
                :id="`field-answers-${question.key}`"
                :label="question.label"
                :hint="question.help ?? ''"
                :optional="!question.required"
                :error="errors[`answers.${question.key}`]"
                v-slot="{ describedBy, invalid }"
            >
                <SelectField
                    v-if="question.type === 'select'"
                    :id="`field-answers-${question.key}`"
                    :model-value="value(question.key) || null"
                    :options="choices(question)"
                    :placeholder="t('Choose an option')"
                    :described-by="describedBy"
                    :invalid="invalid"
                    @update:model-value="setValue(question.key, $event)"
                />
                <TextArea
                    v-else-if="question.type === 'textarea'"
                    :id="`field-answers-${question.key}`"
                    :model-value="value(question.key)"
                    :rows="3"
                    :maxlength="2000"
                    :described-by="describedBy"
                    :invalid="invalid"
                    @update:model-value="setValue(question.key, $event)"
                />
                <Input
                    v-else
                    :id="`field-answers-${question.key}`"
                    :model-value="value(question.key)"
                    class="h-11"
                    maxlength="300"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid"
                    @update:model-value="setValue(question.key, $event)"
                />
            </FormField>
        </template>
    </section>
</template>
