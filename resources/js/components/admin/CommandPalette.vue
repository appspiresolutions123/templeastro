<script setup lang="ts">
/*
 * Quick search (Ctrl/⌘ K): jump to any console page the viewer can open, or look up a
 * booking / case / refund reference, a provider or service by name, or an account by
 * exact email. Lookups go to /admin/console/search, which checks permissions per group.
 */
import { router } from '@inertiajs/vue3';
import { CornerDownLeft, Loader2, Search } from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useAdminNav } from '@/components/admin/nav';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

const open = defineModel<boolean>('open', { default: false });

type Entry = {
    id: string;
    group: string;
    title: string;
    subtitle?: string;
    href: string;
    icon?: Component;
};

const { groups, actions } = useAdminNav();
const query = ref('');
const results = ref<Entry[]>([]);
const loading = ref(false);
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);
const list = ref<HTMLElement | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | null = null;

const normalise = (value: string) => value.toLowerCase().trim();

const pageEntries = computed<Entry[]>(() => {
    const term = normalise(query.value);
    const pages = groups.value.flatMap((group) =>
        group.items.map((item) => ({
            id: `page:${item.href}`,
            group: 'Go to',
            title: item.title,
            subtitle: group.label || undefined,
            href: item.href,
            icon: item.icon,
            haystack: `${item.title} ${group.label} ${item.keywords ?? ''}`,
        })),
    );
    const shortcuts = actions.value.map((item) => ({
        id: `action:${item.href}`,
        group: 'Shortcuts',
        title: item.title,
        href: item.href,
        icon: item.icon,
        haystack: `${item.title} ${item.keywords ?? ''}`,
    }));
    const all = [...pages, ...shortcuts];

    if (!term) {
        return pages;
    }

    const words = term.split(/\s+/);

    return all
        .filter((entry) =>
            words.every((word) => normalise(entry.haystack).includes(word)),
        )
        .slice(0, 8);
});

const entries = computed(() => [...results.value, ...pageEntries.value]);

const grouped = computed(() => {
    const map = new Map<string, { entry: Entry; index: number }[]>();

    entries.value.forEach((entry, index) => {
        const bucket = map.get(entry.group) ?? [];
        bucket.push({ entry, index });
        map.set(entry.group, bucket);
    });

    return [...map.entries()];
});

const search = async (term: string) => {
    controller?.abort();

    if (term.trim().length < 2) {
        results.value = [];
        loading.value = false;

        return;
    }

    controller = new AbortController();
    loading.value = true;

    try {
        const response = await fetch(
            `/admin/console/search?${new URLSearchParams({ q: term.trim() })}`,
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            },
        );
        const data = response.ok ? await response.json() : { results: [] };
        results.value = (
            data.results as {
                group: string;
                title: string;
                subtitle: string;
                href: string;
            }[]
        ).map((result) => ({ ...result, id: `result:${result.href}` }));
        loading.value = false;
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            results.value = [];
            loading.value = false;
        }
    }
};

watch(query, (term) => {
    active.value = 0;
    clearTimeout(timer);
    timer = setTimeout(() => search(term), 220);
});

watch(open, async (isOpen) => {
    if (isOpen) {
        query.value = '';
        results.value = [];
        active.value = 0;
        await nextTick();
        input.value?.focus();
    }
});

const go = (entry: Entry | undefined) => {
    if (!entry) {
        return;
    }

    open.value = false;
    router.visit(entry.href);
};

const move = (delta: number) => {
    const count = entries.value.length;

    if (!count) {
        return;
    }

    active.value = (active.value + delta + count) % count;
    nextTick(() =>
        list.value
            ?.querySelector(`[data-index="${active.value}"]`)
            ?.scrollIntoView({ block: 'nearest' }),
    );
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        move(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        go(entries.value[active.value]);
    }
};

onBeforeUnmount(() => {
    clearTimeout(timer);
    controller?.abort();
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-[12svh] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl"
            :show-close-button="false"
        >
            <DialogTitle class="sr-only">Quick search</DialogTitle>
            <DialogDescription class="sr-only">
                Jump to a page, or look up a booking, case or refund reference,
                a provider, a service or an account by exact email.
            </DialogDescription>
            <div class="flex items-center gap-3 border-b border-border px-4">
                <Search
                    class="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    ref="input"
                    v-model="query"
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls="command-palette-list"
                    :aria-activedescendant="
                        entries.length ? `command-item-${active}` : undefined
                    "
                    autocomplete="off"
                    spellcheck="false"
                    placeholder="Search pages, TA- references, providers, exact email…"
                    class="h-14 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    @keydown="onKeydown"
                />
                <Loader2
                    v-if="loading"
                    class="size-4 shrink-0 animate-spin text-muted-foreground"
                    aria-hidden="true"
                />
                <kbd
                    class="hidden rounded border border-border px-1.5 py-0.5 text-[10px] text-muted-foreground sm:inline"
                    >Esc</kbd
                >
            </div>

            <div
                id="command-palette-list"
                ref="list"
                role="listbox"
                aria-label="Results"
                class="max-h-[min(60svh,28rem)] overflow-y-auto p-2"
            >
                <p
                    v-if="!entries.length && !loading"
                    class="px-3 py-10 text-center text-sm text-muted-foreground"
                >
                    No matches. Try a full reference such as TA-7K2Q9 or an
                    exact email address.
                </p>
                <div
                    v-for="[group, items] in grouped"
                    :key="group"
                    role="group"
                    :aria-label="group"
                    class="mb-1"
                >
                    <p
                        class="px-3 pt-2 pb-1 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        {{ group }}
                    </p>
                    <button
                        v-for="{ entry, index } in items"
                        :id="`command-item-${index}`"
                        :key="entry.id"
                        type="button"
                        role="option"
                        :data-index="index"
                        :aria-selected="index === active"
                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm transition-colors"
                        :class="
                            index === active
                                ? 'bg-primary/15 text-foreground'
                                : 'text-foreground/90 hover:bg-muted/50'
                        "
                        @mousemove="active = index"
                        @click="go(entry)"
                    >
                        <component
                            :is="entry.icon"
                            v-if="entry.icon"
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span
                            v-else
                            class="grid size-4 shrink-0 place-items-center"
                            aria-hidden="true"
                            ><span class="size-1.5 rounded-full bg-gold"
                        /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{
                                entry.title
                            }}</span>
                            <span
                                v-if="entry.subtitle"
                                class="block truncate text-xs text-muted-foreground"
                                >{{ entry.subtitle }}</span
                            >
                        </span>
                        <CornerDownLeft
                            v-if="index === active"
                            class="size-3.5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>
            <div
                class="hidden items-center gap-4 border-t border-border px-4 py-2 text-[11px] text-muted-foreground sm:flex"
            >
                <span><kbd class="font-sans">↑↓</kbd> move</span>
                <span><kbd class="font-sans">Enter</kbd> open</span>
                <span class="ml-auto"
                    >People are found by exact email only</span
                >
            </div>
        </DialogContent>
    </Dialog>
</template>
