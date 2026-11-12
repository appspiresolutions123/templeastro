<script setup lang="ts">
/*
 * Readable rendering of a diff value: text, lists, sources/references (label, link,
 * checked date), content blocks and nested objects as labelled rows instead of raw JSON.
 *
 * When `compare` (the other side of the diff) is given, list items that only exist on
 * this side are marked as added (after) or removed (before).
 */
import { ExternalLink } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';

defineOptions({ name: 'StructuredValue' });

const props = withDefaults(
    defineProps<{
        value: unknown;
        compare?: unknown;
        side?: 'before' | 'after';
        depth?: number;
    }>(),
    { compare: undefined, side: 'after', depth: 0 },
);

const { date } = useFormat();

type Item = Record<string, unknown>;

const isEmpty = (value: unknown) =>
    value === null ||
    value === undefined ||
    value === '' ||
    (Array.isArray(value) && value.length === 0) ||
    (typeof value === 'object' &&
        !Array.isArray(value) &&
        Object.keys(value as object).length === 0);

const isPlainObject = (value: unknown): value is Item =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const kind = computed(() => {
    const value = props.value;

    if (isEmpty(value)) {
        return 'empty';
    }

    if (typeof value === 'boolean') {
        return 'boolean';
    }

    if (Array.isArray(value)) {
        return value.every(
            (item) => !isPlainObject(item) && !Array.isArray(item),
        )
            ? 'list'
            : 'records';
    }

    if (isPlainObject(value)) {
        return 'object';
    }

    return 'text';
});

const KEY_LABELS: Record<string, string> = {
    url: 'Link',
    checked_at: 'Checked',
    checked_on: 'Checked',
    alt: 'Alt text',
    te: 'Telugu',
    en: 'English',
    id: 'ID',
};

/** Keys rendered as the record's heading / link / date rather than as rows. */
const TITLE_KEYS = ['label', 'title', 'name', 'question', 'heading'];

const humanize = (key: string) =>
    KEY_LABELS[key] ??
    key.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

const isDateString = (value: unknown): value is string =>
    typeof value === 'string' && /^\d{4}-\d{2}-\d{2}(T|$)/.test(value);

const isUrl = (value: unknown): value is string =>
    typeof value === 'string' && /^(https?:)?\/\//.test(value);

const scalarText = (value: unknown): string => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (isDateString(value)) {
        return date(value);
    }

    return String(value);
};

const signature = (value: unknown) => JSON.stringify(value);

const otherSignatures = computed(
    () =>
        new Set(
            Array.isArray(props.compare)
                ? props.compare.map((item) => signature(item))
                : [],
        ),
);

/** Mark list items that only exist on this side of the diff. */
const itemState = (item: unknown): 'added' | 'removed' | null => {
    if (!Array.isArray(props.compare) || props.depth > 0) {
        return null;
    }

    if (otherSignatures.value.has(signature(item))) {
        return null;
    }

    return props.side === 'after' ? 'added' : 'removed';
};

const stateClass = (item: unknown) => {
    const state = itemState(item);

    return state === 'added'
        ? 'border-success/50 bg-success/10'
        : state === 'removed'
          ? 'border-vermilion/40 bg-vermilion/5 opacity-80'
          : 'border-border/70 bg-background/40';
};

const titleOf = (item: Item) => {
    const key = TITLE_KEYS.find((k) => typeof item[k] === 'string' && item[k]);

    return key ? { key, text: String(item[key]) } : null;
};

const restOf = (item: Item) => {
    const title = titleOf(item);

    return Object.entries(item).filter(
        ([key, value]) =>
            key !== title?.key &&
            key !== 'url' &&
            !key.endsWith('checked_at') &&
            !isEmpty(value),
    );
};

const checkedOf = (item: Item) =>
    (item.checked_at ?? item.checked_on ?? null) as string | null;

const objectEntries = computed(() =>
    isPlainObject(props.value)
        ? Object.entries(props.value).filter(([, value]) => !isEmpty(value))
        : [],
);
</script>

<template>
    <span v-if="kind === 'empty'" class="text-muted-foreground">—</span>

    <span v-else-if="kind === 'boolean'">{{ value ? 'Yes' : 'No' }}</span>

    <p
        v-else-if="kind === 'text'"
        class="text-xs leading-relaxed break-words whitespace-pre-wrap"
    >
        <a
            v-if="isUrl(value)"
            :href="String(value)"
            target="_blank"
            rel="noopener noreferrer nofollow"
            class="text-info hover:underline"
            >{{ value }}</a
        >
        <template v-else>{{ scalarText(value) }}</template>
    </p>

    <ul v-else-if="kind === 'list'" class="grid gap-1 text-xs">
        <li
            v-for="(item, index) in value as unknown[]"
            :key="index"
            class="flex gap-2 rounded-md border px-2 py-1"
            :class="stateClass(item)"
        >
            <span class="min-w-0 flex-1 break-words">{{
                scalarText(item)
            }}</span>
            <span
                v-if="itemState(item)"
                class="shrink-0 text-[10px] font-semibold uppercase"
                :class="
                    itemState(item) === 'added'
                        ? 'text-success'
                        : 'text-vermilion'
                "
                >{{ itemState(item) }}</span
            >
        </li>
    </ul>

    <ol v-else-if="kind === 'records'" class="grid gap-2 text-xs">
        <li
            v-for="(item, index) in value as unknown[]"
            :key="index"
            class="rounded-lg border p-2"
            :class="stateClass(item)"
        >
            <template v-if="isPlainObject(item)">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 flex-1">
                        <p v-if="titleOf(item)" class="font-medium break-words">
                            {{ titleOf(item)?.text }}
                        </p>
                        <a
                            v-if="isUrl(item.url)"
                            :href="String(item.url)"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                            class="mt-0.5 inline-flex max-w-full items-center gap-1 break-all text-info hover:underline"
                        >
                            <span class="min-w-0 truncate">{{ item.url }}</span>
                            <ExternalLink
                                class="size-3 shrink-0"
                                aria-hidden="true"
                            />
                        </a>
                    </div>
                    <span
                        v-if="itemState(item)"
                        class="shrink-0 text-[10px] font-semibold uppercase"
                        :class="
                            itemState(item) === 'added'
                                ? 'text-success'
                                : 'text-vermilion'
                        "
                        >{{ itemState(item) }}</span
                    >
                </div>
                <p v-if="checkedOf(item)" class="mt-1 text-muted-foreground">
                    Checked {{ date(checkedOf(item)) }}
                </p>
                <dl v-if="restOf(item).length" class="mt-1.5 grid gap-1">
                    <div
                        v-for="[key, inner] in restOf(item)"
                        :key="key"
                        class="grid gap-0.5 sm:grid-cols-[7rem_1fr] sm:gap-2"
                    >
                        <dt class="text-muted-foreground">
                            {{ humanize(key) }}
                        </dt>
                        <dd class="min-w-0">
                            <StructuredValue
                                :value="inner"
                                :depth="depth + 1"
                            />
                        </dd>
                    </div>
                </dl>
            </template>
            <StructuredValue v-else :value="item" :depth="depth + 1" />
        </li>
    </ol>

    <dl v-else class="grid gap-1 text-xs">
        <div
            v-for="[key, inner] in objectEntries"
            :key="key"
            class="grid gap-0.5 sm:grid-cols-[7rem_1fr] sm:gap-2"
        >
            <dt class="text-muted-foreground">{{ humanize(key) }}</dt>
            <dd class="min-w-0">
                <StructuredValue :value="inner" :depth="depth + 1" />
            </dd>
        </div>
    </dl>
</template>
