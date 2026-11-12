<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    Heading,
    List,
    MessageSquareQuote,
    Pilcrow,
    ScrollText,
    StickyNote,
    Trash2,
} from '@lucide/vue';
import type { Component } from 'vue';
import { Input } from '@/components/ui/input';
import NativeSelect from './NativeSelect.vue';
import TextArea from './TextArea.vue';
import type { BodyBlock } from '@/types/admin-editorial';

const model = defineModel<BodyBlock[] | null | undefined>({
    default: () => [],
});

const props = withDefaults(
    defineProps<{ errors?: Record<string, string>; lang?: string }>(),
    { errors: () => ({}), lang: undefined },
);

const kinds: { type: BodyBlock['type']; label: string; icon: Component }[] = [
    { type: 'heading', label: 'Heading', icon: Heading },
    { type: 'paragraph', label: 'Paragraph', icon: Pilcrow },
    { type: 'verse', label: 'Verse', icon: ScrollText },
    { type: 'list', label: 'List', icon: List },
    { type: 'quote', label: 'Quote', icon: MessageSquareQuote },
    { type: 'note', label: 'Note', icon: StickyNote },
];

const scripts = [
    { value: 'sa', label: 'Sanskrit (sa)' },
    { value: 'te', label: 'Telugu (te)' },
    { value: 'hi', label: 'Hindi (hi)' },
    { value: 'ta', label: 'Tamil (ta)' },
    { value: 'kn', label: 'Kannada (kn)' },
    { value: 'sa-Latn', label: 'Sanskrit, Latin script' },
];

const blocks = () => model.value ?? [];

const add = (type: BodyBlock['type']) => {
    const block: BodyBlock =
        type === 'verse'
            ? {
                  type,
                  original: '',
                  script_lang: 'sa',
                  transliteration: '',
                  meaning: '',
              }
            : type === 'list'
              ? { type, items: [] }
              : type === 'heading'
                ? { type, text: '', level: 2 }
                : { type, text: '' };
    model.value = [...blocks(), block];
};

const patch = (index: number, changes: Partial<BodyBlock>) => {
    const next = [...blocks()];
    next[index] = { ...next[index], ...changes };
    model.value = next;
};

const move = (index: number, offset: number) => {
    const next = [...blocks()];
    const target = index + offset;

    if (target < 0 || target >= next.length) {
        return;
    }

    [next[index], next[target]] = [next[target], next[index]];
    model.value = next;
};

const remove = (index: number) => {
    model.value = blocks().filter((_, i) => i !== index);
};

const label = (type: string) =>
    kinds.find((k) => k.type === type)?.label ?? type;
const err = (index: number, key: string) =>
    props.errors[`data.body.${index}.${key}`];
</script>

<template>
    <section class="flex flex-col gap-3" aria-labelledby="block-editor-title">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 id="block-editor-title" class="text-sm font-medium">
                Body blocks
            </h3>
            <span class="text-xs text-muted-foreground"
                >{{ blocks().length }} block{{
                    blocks().length === 1 ? '' : 's'
                }}</span
            >
        </div>

        <p
            v-if="!blocks().length"
            class="rounded-xl border border-dashed border-border p-5 text-center text-sm text-muted-foreground"
        >
            Start with an introduction paragraph. Verses keep original script,
            transliteration and meaning separate.
        </p>

        <ol class="flex flex-col gap-3">
            <li
                v-for="(block, index) in blocks()"
                :key="index"
                class="rounded-2xl border border-border bg-card p-3 shadow-xs"
            >
                <div class="mb-2 flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-semibold text-info"
                    >
                        {{ index + 1 }} · {{ label(block.type) }}
                    </span>
                    <div class="flex items-center gap-0.5">
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-md hover:bg-muted disabled:opacity-30"
                            :disabled="index === 0"
                            :aria-label="`Move block ${index + 1} up`"
                            @click="move(index, -1)"
                        >
                            <ArrowUp class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-md hover:bg-muted disabled:opacity-30"
                            :disabled="index === blocks().length - 1"
                            :aria-label="`Move block ${index + 1} down`"
                            @click="move(index, 1)"
                        >
                            <ArrowDown class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-vermilion/10 hover:text-vermilion"
                            :aria-label="`Remove block ${index + 1}`"
                            @click="remove(index)"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </div>
                </div>

                <div
                    v-if="block.type === 'heading'"
                    class="grid gap-2 sm:grid-cols-[1fr_8rem]"
                >
                    <div>
                        <label :for="`block-${index}-text`" class="sr-only"
                            >Heading text</label
                        >
                        <Input
                            :id="`block-${index}-text`"
                            :lang="lang"
                            :model-value="block.text ?? ''"
                            placeholder="Section heading"
                            class="font-semibold"
                            @update:model-value="
                                patch(index, { text: String($event) })
                            "
                        />
                    </div>
                    <div>
                        <label :for="`block-${index}-level`" class="sr-only"
                            >Heading level</label
                        >
                        <NativeSelect
                            :id="`block-${index}-level`"
                            :model-value="block.level ?? 2"
                            :options="[
                                { value: 2, label: 'H2 section' },
                                { value: 3, label: 'H3 sub-section' },
                            ]"
                            @update:model-value="
                                patch(index, { level: Number($event) })
                            "
                        />
                    </div>
                </div>

                <div v-else-if="block.type === 'verse'" class="grid gap-2">
                    <div class="grid gap-2 sm:grid-cols-[1fr_12rem]">
                        <div class="flex flex-col gap-1">
                            <label
                                :for="`block-${index}-original`"
                                class="text-xs text-muted-foreground"
                                >Original text</label
                            >
                            <TextArea
                                :id="`block-${index}-original`"
                                :lang="block.script_lang"
                                :rows="3"
                                :model-value="block.original"
                                @update:model-value="
                                    patch(index, { original: $event ?? '' })
                                "
                            />
                        </div>
                        <div class="flex flex-col gap-1">
                            <label
                                :for="`block-${index}-script`"
                                class="text-xs text-muted-foreground"
                                >Language tag</label
                            >
                            <NativeSelect
                                :id="`block-${index}-script`"
                                :model-value="block.script_lang ?? 'sa'"
                                :options="scripts"
                                @update:model-value="
                                    patch(index, {
                                        script_lang: String($event),
                                    })
                                "
                            />
                            <p
                                v-if="err(index, 'script_lang')"
                                class="text-xs text-vermilion"
                            >
                                {{ err(index, 'script_lang') }}
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-col gap-1">
                        <label
                            :for="`block-${index}-translit`"
                            class="text-xs text-muted-foreground"
                            >Transliteration</label
                        >
                        <TextArea
                            :id="`block-${index}-translit`"
                            :rows="2"
                            :model-value="block.transliteration"
                            @update:model-value="
                                patch(index, { transliteration: $event ?? '' })
                            "
                        />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label
                            :for="`block-${index}-meaning`"
                            class="text-xs text-muted-foreground"
                            >Meaning</label
                        >
                        <TextArea
                            :id="`block-${index}-meaning`"
                            :lang="lang"
                            :rows="2"
                            :model-value="block.meaning"
                            @update:model-value="
                                patch(index, { meaning: $event ?? '' })
                            "
                        />
                    </div>
                </div>

                <div
                    v-else-if="block.type === 'list'"
                    class="flex flex-col gap-1"
                >
                    <label
                        :for="`block-${index}-items`"
                        class="text-xs text-muted-foreground"
                        >One item per line</label
                    >
                    <TextArea
                        :id="`block-${index}-items`"
                        :lang="lang"
                        :rows="4"
                        :model-value="(block.items ?? []).join('\n')"
                        @update:model-value="
                            patch(index, { items: ($event ?? '').split('\n') })
                        "
                    />
                </div>

                <div v-else class="grid gap-2">
                    <div>
                        <label :for="`block-${index}-text`" class="sr-only"
                            >{{ label(block.type) }} text</label
                        >
                        <TextArea
                            :id="`block-${index}-text`"
                            :lang="lang"
                            :rows="block.type === 'paragraph' ? 4 : 2"
                            :model-value="block.text"
                            @update:model-value="
                                patch(index, { text: $event ?? '' })
                            "
                        />
                    </div>
                    <div v-if="block.type === 'quote'">
                        <label
                            :for="`block-${index}-cite`"
                            class="text-xs text-muted-foreground"
                            >Attribution</label
                        >
                        <Input
                            :id="`block-${index}-cite`"
                            :model-value="block.cite ?? ''"
                            @update:model-value="
                                patch(index, { cite: String($event) })
                            "
                        />
                    </div>
                </div>
                <p
                    v-if="err(index, 'type') || err(index, 'text')"
                    class="mt-1 text-xs text-vermilion"
                    role="alert"
                >
                    {{ err(index, 'type') ?? err(index, 'text') }}
                </p>
            </li>
        </ol>

        <div
            class="flex flex-wrap gap-1.5 rounded-2xl border border-dashed border-border p-2"
            role="group"
            aria-label="Add a block"
        >
            <button
                v-for="kind in kinds"
                :key="kind.type"
                type="button"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg px-3 text-sm text-muted-foreground transition hover:bg-primary/10 hover:text-foreground"
                @click="add(kind.type)"
            >
                <component :is="kind.icon" class="size-4" aria-hidden="true" />
                {{ kind.label }}
            </button>
        </div>
    </section>
</template>
