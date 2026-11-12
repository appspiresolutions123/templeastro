<script setup lang="ts">
/*
 * Free-text tag list (languages, specialisations…). Enter or comma adds a tag; each chip has a remove button.
 */
import { X } from '@lucide/vue';
import { ref } from 'vue';

const model = defineModel<string[]>({ default: () => [] });

const props = withDefaults(
    defineProps<{
        id: string;
        placeholder?: string;
        invalid?: boolean;
        describedBy?: string;
        suggestions?: string[];
    }>(),
    {
        placeholder: 'Type and press Enter',
        invalid: false,
        describedBy: undefined,
        suggestions: () => [],
    },
);

const draft = ref('');

const add = (value = draft.value) => {
    const tag = value.trim().replace(/,$/, '').trim();

    if (
        tag &&
        !model.value.some(
            (existing) => existing.toLowerCase() === tag.toLowerCase(),
        )
    ) {
        model.value = [...model.value, tag];
    }

    draft.value = '';
};

const remove = (index: number) => {
    model.value = model.value.filter((_, i) => i !== index);
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault();
        add();
    } else if (
        event.key === 'Backspace' &&
        draft.value === '' &&
        model.value.length
    ) {
        remove(model.value.length - 1);
    }
};
</script>

<template>
    <div
        class="flex min-h-9 flex-wrap items-center gap-1.5 rounded-md border border-input bg-transparent px-2 py-1.5 shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 dark:bg-input/30"
        :class="invalid ? 'border-destructive' : ''"
    >
        <span
            v-for="(tag, index) in model"
            :key="tag"
            class="inline-flex items-center gap-1 rounded-full bg-primary/12 py-0.5 pr-1 pl-2.5 text-xs font-medium"
        >
            {{ tag }}
            <button
                type="button"
                class="grid size-5 place-items-center rounded-full hover:bg-primary/20 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :aria-label="`Remove ${tag}`"
                @click="remove(index)"
            >
                <X class="size-3" aria-hidden="true" />
            </button>
        </span>
        <input
            :id="props.id"
            v-model="draft"
            type="text"
            :list="suggestions.length ? `${props.id}-suggestions` : undefined"
            class="min-w-32 flex-1 bg-transparent px-1 text-sm outline-none placeholder:text-muted-foreground"
            :placeholder="placeholder"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            @keydown="onKeydown"
            @blur="add()"
        />
        <datalist v-if="suggestions.length" :id="`${props.id}-suggestions`">
            <option
                v-for="suggestion in suggestions"
                :key="suggestion"
                :value="suggestion"
            />
        </datalist>
    </div>
</template>
