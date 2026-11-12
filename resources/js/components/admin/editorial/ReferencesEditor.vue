<script setup lang="ts">
import { BookMarked, Plus, Trash2 } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import type { ReferenceRef } from '@/types/admin-editorial';

const model = defineModel<ReferenceRef[] | null | undefined>({
    default: () => [],
});

const props = withDefaults(defineProps<{ errors?: Record<string, string> }>(), {
    errors: () => ({}),
});

const add = () => {
    model.value = [...(model.value ?? []), { label: '', url: '', note: '' }];
};

const remove = (index: number) => {
    model.value = (model.value ?? []).filter((_, i) => i !== index);
};

const set = (index: number, key: keyof ReferenceRef, value: string) => {
    const next = [...(model.value ?? [])];
    next[index] = { ...next[index], [key]: value };
    model.value = next;
};

const err = (index: number, key: string) =>
    props.errors[`data.references.${index}.${key}`];
</script>

<template>
    <fieldset class="flex flex-col gap-3">
        <legend class="mb-1 flex items-center gap-2 text-sm font-medium">
            <BookMarked class="size-4 text-gold" aria-hidden="true" />
            References
        </legend>
        <div
            v-for="(reference, index) in model ?? []"
            :key="index"
            class="grid gap-2 rounded-xl border border-border bg-muted/20 p-3 sm:grid-cols-[1.2fr_1fr_1fr_auto] sm:items-end"
        >
            <div class="flex flex-col gap-1">
                <label
                    :for="`ref-${index}-label`"
                    class="text-xs text-muted-foreground"
                    >Work, edition, chapter</label
                >
                <Input
                    :id="`ref-${index}-label`"
                    :model-value="reference.label"
                    :aria-invalid="!!err(index, 'label') || undefined"
                    @update:model-value="set(index, 'label', String($event))"
                />
                <p
                    v-if="err(index, 'label')"
                    class="text-xs text-vermilion"
                    role="alert"
                >
                    {{ err(index, 'label') }}
                </p>
            </div>
            <div class="flex flex-col gap-1">
                <label
                    :for="`ref-${index}-url`"
                    class="text-xs text-muted-foreground"
                    >URL (optional)</label
                >
                <Input
                    :id="`ref-${index}-url`"
                    type="url"
                    :model-value="reference.url ?? ''"
                    @update:model-value="set(index, 'url', String($event))"
                />
                <p
                    v-if="err(index, 'url')"
                    class="text-xs text-vermilion"
                    role="alert"
                >
                    {{ err(index, 'url') }}
                </p>
            </div>
            <div class="flex flex-col gap-1">
                <label
                    :for="`ref-${index}-note`"
                    class="text-xs text-muted-foreground"
                    >Note</label
                >
                <Input
                    :id="`ref-${index}-note`"
                    :model-value="reference.note ?? ''"
                    @update:model-value="set(index, 'note', String($event))"
                />
            </div>
            <button
                type="button"
                class="grid size-9 place-items-center rounded-md text-muted-foreground hover:bg-vermilion/10 hover:text-vermilion"
                :aria-label="`Remove reference ${index + 1}`"
                @click="remove(index)"
            >
                <Trash2 class="size-4" />
            </button>
        </div>
        <button
            type="button"
            class="inline-flex w-fit items-center gap-1.5 rounded-md border border-dashed border-border px-3 py-2 text-sm hover:border-primary/50 hover:bg-primary/5"
            @click="add"
        >
            <Plus class="size-4" /> Add reference
        </button>
    </fieldset>
</template>
