<script setup lang="ts" generic="T extends Record<string, any>">
/*
 * Admin data table: a real <table> on md+ screens, stacked cards on mobile.
 * Columns render through named slots `cell-<key>` when provided.
 *
 * Optional extras (all backward compatible):
 * - sortable columns: `{ key, label, sortable: true | 'sort_key' }` + `sort` + `@sort`
 * - row click: `rowHref(row)` opens the record (clicks on links/buttons inside are ignored)
 * - bulk selection: `selectable` + `v-model:selected` (only where a bulk action exists)
 * - `loading` dims rows / shows skeleton rows while a filter visit runs
 * - sticky header, row hover and the shared density setting (comfortable / compact)
 */
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ChevronsUpDown } from '@lucide/vue';
import { computed } from 'vue';
import { tableDensity } from '@/components/admin/list/density';

type Column = {
    key: string;
    label: string;
    class?: string;
    /** true sorts by `key`; a string sorts by that server key. */
    sortable?: boolean | string;
    /** Leave this column out of the mobile card. */
    hideOnMobile?: boolean;
};

const props = withDefaults(
    defineProps<{
        columns: Column[];
        rows: T[];
        rowKey?: string;
        empty?: string;
        sort?: string;
        rowHref?: (row: T) => string | null | undefined;
        selectable?: boolean;
        loading?: boolean;
        caption?: string;
    }>(),
    {
        rowKey: undefined,
        empty: undefined,
        sort: '',
        rowHref: undefined,
        selectable: false,
        loading: false,
        caption: undefined,
    },
);

const emit = defineEmits<{ sort: [key: string] }>();
const selected = defineModel<(string | number)[]>('selected', {
    default: () => [],
});

const keyOf = (row: T, index: number): string | number =>
    props.rowKey ? row[props.rowKey] : index;

const sortKey = (column: Column) =>
    column.sortable === true ? column.key : (column.sortable as string);

const sortState = (column: Column): 'asc' | 'desc' | null => {
    if (!column.sortable) {
        return null;
    }

    const key = sortKey(column);

    return props.sort === key
        ? 'asc'
        : props.sort === `-${key}`
          ? 'desc'
          : null;
};

const ariaSort = (column: Column) => {
    const state = sortState(column);

    return state === 'asc'
        ? 'ascending'
        : state === 'desc'
          ? 'descending'
          : column.sortable
            ? 'none'
            : undefined;
};

const allSelected = computed(
    () =>
        props.rows.length > 0 &&
        props.rows.every((row, index) =>
            selected.value.includes(keyOf(row, index)),
        ),
);

const someSelected = computed(
    () => selected.value.length > 0 && !allSelected.value,
);

const toggleAll = () => {
    selected.value = allSelected.value
        ? []
        : props.rows.map((row, index) => keyOf(row, index));
};

const toggle = (key: string | number) => {
    selected.value = selected.value.includes(key)
        ? selected.value.filter((k) => k !== key)
        : [...selected.value, key];
};

const interactive =
    'a,button,input,select,textarea,label,summary,[role="button"],[data-no-row-click]';

const openRow = (row: T, event: MouseEvent) => {
    const href = props.rowHref?.(row);

    if (!href || (event.target as HTMLElement).closest(interactive)) {
        return;
    }

    if (window.getSelection()?.toString()) {
        return;
    }

    if (event.metaKey || event.ctrlKey || event.button === 1) {
        window.open(href, '_blank', 'noopener');

        return;
    }

    router.visit(href);
};

const cellPadding = computed(() =>
    tableDensity.value === 'compact' ? 'px-3 py-2' : 'px-3 py-3 xl:px-4',
);

const mobileColumns = computed(() =>
    props.columns.slice(1).filter((column) => !column.hideOnMobile),
);
</script>

<template>
    <div
        class="relative overflow-hidden rounded-2xl border border-border bg-card"
        :aria-busy="loading || undefined"
    >
        <div
            v-if="!rows.length && loading"
            class="divide-y divide-border"
            aria-hidden="true"
        >
            <div v-for="n in 6" :key="n" class="flex items-center gap-4 p-4">
                <div class="h-4 w-24 animate-pulse rounded bg-muted" />
                <div class="h-4 flex-1 animate-pulse rounded bg-muted/70" />
                <div
                    class="hidden h-4 w-32 animate-pulse rounded bg-muted/70 md:block"
                />
                <div
                    class="hidden h-4 w-20 animate-pulse rounded bg-muted/50 md:block"
                />
            </div>
        </div>
        <div
            v-else-if="!rows.length"
            class="p-10 text-center text-sm text-muted-foreground"
        >
            <slot name="empty">{{ empty ?? 'Nothing to show.' }}</slot>
        </div>
        <template v-else>
            <div
                class="hidden max-h-[min(75svh,64rem)] overflow-auto transition-opacity md:block"
                :class="loading ? 'pointer-events-none opacity-60' : ''"
            >
                <table class="w-full text-sm">
                    <caption v-if="caption" class="sr-only">
                        {{
                            caption
                        }}
                    </caption>
                    <thead
                        class="sticky top-0 z-10 bg-card text-left text-xs tracking-wide text-muted-foreground uppercase shadow-[inset_0_-1px_0_var(--color-border)]"
                    >
                        <tr class="bg-muted/40">
                            <th
                                v-if="selectable"
                                scope="col"
                                class="w-10 py-3 pl-4"
                            >
                                <input
                                    type="checkbox"
                                    class="size-4 rounded accent-primary"
                                    :checked="allSelected"
                                    :indeterminate="someSelected"
                                    aria-label="Select all rows on this page"
                                    @change="toggleAll"
                                />
                            </th>
                            <th
                                v-for="column in columns"
                                :key="column.key"
                                scope="col"
                                class="font-medium whitespace-nowrap"
                                :class="[cellPadding, column.class]"
                                :aria-sort="ariaSort(column)"
                            >
                                <button
                                    v-if="column.sortable"
                                    type="button"
                                    class="-mx-1 inline-flex items-center gap-1 rounded px-1 uppercase hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                    :class="
                                        sortState(column)
                                            ? 'text-foreground'
                                            : ''
                                    "
                                    @click="emit('sort', sortKey(column))"
                                >
                                    {{ column.label }}
                                    <ArrowUp
                                        v-if="sortState(column) === 'asc'"
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <ArrowDown
                                        v-else-if="sortState(column) === 'desc'"
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <ChevronsUpDown
                                        v-else
                                        class="size-3.5 opacity-40"
                                        aria-hidden="true"
                                    />
                                </button>
                                <template v-else>{{ column.label }}</template>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="(row, index) in rows"
                            :key="keyOf(row, index)"
                            class="transition-colors hover:bg-muted/30"
                            :class="[
                                rowHref?.(row) ? 'cursor-pointer' : '',
                                selectable &&
                                selected.includes(keyOf(row, index))
                                    ? 'bg-primary/5'
                                    : '',
                            ]"
                            @click="openRow(row, $event)"
                        >
                            <td
                                v-if="selectable"
                                class="w-10 pl-4 align-top"
                                :class="
                                    tableDensity === 'compact'
                                        ? 'pt-2'
                                        : 'pt-3.5'
                                "
                            >
                                <input
                                    type="checkbox"
                                    class="size-4 rounded accent-primary"
                                    :checked="
                                        selected.includes(keyOf(row, index))
                                    "
                                    :aria-label="`Select row ${index + 1}`"
                                    @change="toggle(keyOf(row, index))"
                                />
                            </td>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                class="align-top"
                                :class="[cellPadding, column.class]"
                            >
                                <slot :name="`cell-${column.key}`" :row="row">{{
                                    row[column.key]
                                }}</slot>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <ul
                class="divide-y divide-border md:hidden"
                :class="loading ? 'pointer-events-none opacity-60' : ''"
            >
                <li
                    v-for="(row, index) in rows"
                    :key="keyOf(row, index)"
                    class="flex gap-3 p-4"
                    :class="
                        rowHref?.(row)
                            ? 'cursor-pointer active:bg-muted/30'
                            : ''
                    "
                    @click="openRow(row, $event)"
                >
                    <input
                        v-if="selectable"
                        type="checkbox"
                        class="mt-1 size-4 shrink-0 rounded accent-primary"
                        :checked="selected.includes(keyOf(row, index))"
                        :aria-label="`Select row ${index + 1}`"
                        @change="toggle(keyOf(row, index))"
                    />
                    <div class="min-w-0 flex-1 space-y-2">
                        <div v-if="columns[0]" class="min-w-0">
                            <slot :name="`cell-${columns[0].key}`" :row="row">{{
                                row[columns[0].key]
                            }}</slot>
                        </div>
                        <dl class="grid gap-1.5">
                            <div
                                v-for="column in mobileColumns"
                                :key="column.key"
                                class="flex justify-between gap-4 text-sm"
                            >
                                <dt class="shrink-0 text-muted-foreground">
                                    {{ column.label }}
                                </dt>
                                <dd class="min-w-0 text-right">
                                    <slot
                                        :name="`cell-${column.key}`"
                                        :row="row"
                                        >{{ row[column.key] }}</slot
                                    >
                                </dd>
                            </div>
                        </dl>
                    </div>
                </li>
            </ul>
        </template>
    </div>
</template>
