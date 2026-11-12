<script setup lang="ts">
/*
 * Repeatable single-line rows (steps, inclusions, materials…) with add and remove.
 */
import { Plus, Trash2 } from '@lucide/vue';
import { nextTick } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';

const model = defineModel<string[]>({ default: () => [] });

const props = withDefaults(
    defineProps<{
        id: string;
        legend: string;
        hint?: string;
        error?: string;
    }>(),
    { hint: '', error: '' },
);

const { t } = useTrans();

const add = async () => {
    model.value = [...model.value, ''];
    await nextTick();
    document.getElementById(`${props.id}-${model.value.length - 1}`)?.focus();
};

const update = (index: number, value: string | number) => {
    model.value = model.value.map((row, i) =>
        i === index ? String(value) : row,
    );
};

const remove = (index: number) => {
    model.value = model.value.filter((_, i) => i !== index);
};
</script>

<template>
    <fieldset class="grid gap-2">
        <legend class="mb-1 text-sm font-medium">{{ legend }}</legend>
        <p v-if="hint" class="-mt-1 text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <ol v-if="model.length" class="grid gap-2">
            <li
                v-for="(row, index) in model"
                :key="index"
                class="flex items-center gap-1.5"
            >
                <span
                    class="w-6 shrink-0 text-right text-xs text-muted-foreground tabular-nums"
                    aria-hidden="true"
                    >{{ index + 1 }}.</span
                >
                <label :for="`${id}-${index}`" class="sr-only"
                    >{{ legend }} {{ index + 1 }}</label
                >
                <Input
                    :id="`${id}-${index}`"
                    :model-value="row"
                    maxlength="300"
                    class="flex-1"
                    @update:model-value="update(index, $event)"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="
                        t('Remove line :number', { number: index + 1 })
                    "
                    @click="remove(index)"
                >
                    <Trash2 aria-hidden="true" />
                </Button>
            </li>
        </ol>
        <div>
            <Button type="button" variant="outline" size="sm" @click="add"
                ><Plus aria-hidden="true" /> {{ t('Add line') }}</Button
            >
        </div>
        <p v-if="error" class="text-sm text-vermilion" role="alert">
            {{ error }}
        </p>
    </fieldset>
</template>
