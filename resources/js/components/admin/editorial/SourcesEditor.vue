<script setup lang="ts">
import { Link2, Plus, Trash2 } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import type { SourceRef } from '@/types/admin-editorial';

const model = defineModel<SourceRef[] | null | undefined>({
    default: () => [],
});

const props = withDefaults(
    defineProps<{
        errors?: Record<string, string>;
        prefix?: string;
        legend?: string;
        withDate?: boolean;
    }>(),
    {
        errors: () => ({}),
        prefix: 'sources',
        legend: 'Sources',
        withDate: true,
    },
);

const today = new Date().toISOString().slice(0, 10);

const add = () => {
    model.value = [
        ...(model.value ?? []),
        { label: '', url: '', checked_at: today },
    ];
};

const remove = (index: number) => {
    model.value = (model.value ?? []).filter((_, i) => i !== index);
};

const set = (index: number, key: keyof SourceRef, value: string) => {
    const next = [...(model.value ?? [])];
    next[index] = { ...next[index], [key]: value };
    model.value = next;
};

const err = (index: number, key: string) =>
    props.errors[`${props.prefix}.${index}.${key}`];
</script>

<template>
    <fieldset class="flex flex-col gap-3">
        <legend class="mb-1 flex items-center gap-2 text-sm font-medium">
            <Link2 class="size-4 text-gold" aria-hidden="true" /> {{ legend }}
        </legend>
        <p
            v-if="!(model ?? []).length"
            class="rounded-xl border border-dashed border-border p-4 text-sm text-muted-foreground"
        >
            No sources yet. Every published record needs at least one citation
            with the date it was checked.
        </p>
        <div
            v-for="(source, index) in model ?? []"
            :key="index"
            class="grid gap-2 rounded-xl border border-border bg-muted/20 p-3 sm:grid-cols-[1fr_1.4fr_auto_auto] sm:items-start"
        >
            <div class="flex flex-col gap-1">
                <label
                    :for="`${prefix}-${index}-label`"
                    class="text-xs text-muted-foreground"
                    >Label</label
                >
                <Input
                    :id="`${prefix}-${index}-label`"
                    :model-value="source.label"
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
                    :for="`${prefix}-${index}-url`"
                    class="text-xs text-muted-foreground"
                    >URL</label
                >
                <Input
                    :id="`${prefix}-${index}-url`"
                    type="url"
                    inputmode="url"
                    :model-value="source.url"
                    :aria-invalid="!!err(index, 'url') || undefined"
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
            <div v-if="withDate" class="flex flex-col gap-1">
                <label
                    :for="`${prefix}-${index}-checked`"
                    class="text-xs text-muted-foreground"
                    >Checked on</label
                >
                <Input
                    :id="`${prefix}-${index}-checked`"
                    type="date"
                    :max="today"
                    :model-value="source.checked_at ?? ''"
                    @update:model-value="
                        set(index, 'checked_at', String($event))
                    "
                />
                <p
                    v-if="err(index, 'checked_at')"
                    class="text-xs text-vermilion"
                    role="alert"
                >
                    {{ err(index, 'checked_at') }}
                </p>
            </div>
            <button
                type="button"
                class="grid size-9 place-items-center self-end rounded-md text-muted-foreground hover:bg-vermilion/10 hover:text-vermilion"
                :aria-label="`Remove source ${index + 1}`"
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
            <Plus class="size-4" /> Add source
        </button>
        <p
            v-if="errors[prefix]"
            class="text-xs font-medium text-vermilion"
            role="alert"
        >
            {{ errors[prefix] }}
        </p>
    </fieldset>
</template>
