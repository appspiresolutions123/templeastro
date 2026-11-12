<script setup lang="ts">
/*
 * Repeatable single-line rows (steps, inclusions…) with add, reorder and remove.
 */
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { nextTick } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const model = defineModel<string[]>({ default: () => [] });

const props = withDefaults(
    defineProps<{
        id: string;
        legend: string;
        itemLabel?: string;
        error?: string;
        hint?: string;
    }>(),
    {
        itemLabel: 'Item',
        error: '',
        hint: '',
    },
);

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

const move = (index: number, delta: number) => {
    const target = index + delta;

    if (target < 0 || target >= model.value.length) {
        return;
    }

    const rows = [...model.value];
    [rows[index], rows[target]] = [rows[target], rows[index]];
    model.value = rows;
};
</script>

<template>
    <fieldset class="grid gap-2">
        <legend class="mb-1 text-sm font-medium">{{ legend }}</legend>
        <p v-if="hint" class="-mt-1 text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <ol class="grid gap-2">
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
                    >{{ itemLabel }} {{ index + 1 }}</label
                >
                <Input
                    :id="`${id}-${index}`"
                    :model-value="row"
                    class="flex-1"
                    @update:model-value="update(index, $event)"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="index === 0"
                    :aria-label="`Move ${itemLabel.toLowerCase()} ${index + 1} up`"
                    @click="move(index, -1)"
                >
                    <ArrowUp aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="index === model.length - 1"
                    :aria-label="`Move ${itemLabel.toLowerCase()} ${index + 1} down`"
                    @click="move(index, 1)"
                >
                    <ArrowDown aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="`Remove ${itemLabel.toLowerCase()} ${index + 1}`"
                    @click="remove(index)"
                >
                    <Trash2 aria-hidden="true" />
                </Button>
            </li>
        </ol>
        <div>
            <Button type="button" variant="outline" size="sm" @click="add"
                ><Plus aria-hidden="true" /> Add
                {{ itemLabel.toLowerCase() }}</Button
            >
        </div>
        <p v-if="error" class="text-sm text-vermilion" role="alert">
            {{ error }}
        </p>
    </fieldset>
</template>
