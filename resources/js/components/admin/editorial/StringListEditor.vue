<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import { ref } from 'vue';
import { Input } from '@/components/ui/input';

const model = defineModel<string[] | null | undefined>({ default: () => [] });

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        placeholder?: string;
        hint?: string;
        error?: string;
        multiline?: boolean;
    }>(),
    {
        placeholder: '',
        hint: undefined,
        error: undefined,
        multiline: false,
    },
);

const draft = ref('');

const add = () => {
    const value = draft.value.trim();

    if (!value) {
        return;
    }

    model.value = [...(model.value ?? []), value];
    draft.value = '';
};

const remove = (index: number) => {
    model.value = (model.value ?? []).filter((_, i) => i !== index);
};

const update = (index: number, value: string) => {
    const next = [...(model.value ?? [])];
    next[index] = value;
    model.value = next;
};
</script>

<template>
    <fieldset class="flex min-w-0 flex-col gap-2">
        <legend class="mb-1.5 text-sm font-medium">{{ label }}</legend>
        <ul
            v-if="!multiline && (model ?? []).length"
            class="flex flex-wrap gap-1.5"
        >
            <li
                v-for="(item, index) in model ?? []"
                :key="index"
                class="inline-flex items-center gap-1 rounded-full border border-border bg-muted/50 py-1 pr-1 pl-3 text-xs"
            >
                {{ item }}
                <button
                    type="button"
                    class="grid size-5 place-items-center rounded-full hover:bg-muted"
                    :aria-label="`Remove ${item}`"
                    @click="remove(index)"
                >
                    <X class="size-3" />
                </button>
            </li>
        </ul>
        <ol
            v-else-if="multiline && (model ?? []).length"
            class="flex flex-col gap-2"
        >
            <li
                v-for="(item, index) in model ?? []"
                :key="index"
                class="flex items-start gap-2"
            >
                <span
                    class="mt-2 w-5 shrink-0 text-right text-xs text-muted-foreground"
                    >{{ index + 1 }}.</span
                >
                <Input
                    :model-value="item"
                    :aria-label="`${label} ${index + 1}`"
                    @update:model-value="update(index, String($event))"
                />
                <button
                    type="button"
                    class="grid size-9 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    :aria-label="`Remove ${label} ${index + 1}`"
                    @click="remove(index)"
                >
                    <X class="size-4" />
                </button>
            </li>
        </ol>
        <div class="flex gap-2">
            <Input
                :id="id"
                v-model="draft"
                :placeholder="props.placeholder"
                :aria-describedby="hint ? `${id}-hint` : undefined"
                @keydown.enter.prevent="add"
            />
            <button
                type="button"
                class="inline-flex h-9 shrink-0 items-center gap-1 rounded-md border border-border px-3 text-sm hover:bg-muted"
                @click="add"
            >
                <Plus class="size-4" /> Add
            </button>
        </div>
        <p v-if="hint" :id="`${id}-hint`" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p v-if="error" class="text-xs font-medium text-vermilion" role="alert">
            {{ error }}
        </p>
    </fieldset>
</template>
