<script setup lang="ts">
/*
 * Keyboard shortcuts help, opened with "?" anywhere in the console (outside text fields).
 * Lists only shortcuts that exist.
 */
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const open = defineModel<boolean>('open', { default: false });

const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.platform);
const mod = isMac ? '⌘' : 'Ctrl';

const groups: { title: string; items: { keys: string[]; label: string }[] }[] =
    [
        {
            title: 'Anywhere in the console',
            items: [
                { keys: [mod, 'K'], label: 'Open quick search' },
                { keys: ['/'], label: 'Open quick search' },
                { keys: ['?'], label: 'Show this list' },
                { keys: ['Esc'], label: 'Close a dialog, panel or menu' },
            ],
        },
        {
            title: 'Quick search',
            items: [
                { keys: ['↑', '↓'], label: 'Move between results' },
                { keys: ['Enter'], label: 'Open the highlighted result' },
            ],
        },
        {
            title: 'Lists',
            items: [
                {
                    keys: ['Enter'],
                    label: 'Apply the search box straight away',
                },
                {
                    keys: [mod, 'Click'],
                    label: 'Open a row in a new tab',
                },
                {
                    keys: ['Tab'],
                    label: 'Move through filters, rows and actions',
                },
            ],
        },
    ];
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Keyboard shortcuts</DialogTitle>
                <DialogDescription>
                    Single-key shortcuts work when you are not typing in a
                    field.
                </DialogDescription>
            </DialogHeader>
            <div class="grid gap-5">
                <section v-for="group in groups" :key="group.title">
                    <h3
                        class="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ group.title }}
                    </h3>
                    <dl class="grid gap-1.5">
                        <div
                            v-for="item in group.items"
                            :key="`${group.title}-${item.label}-${item.keys.join('+')}`"
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            <dt>{{ item.label }}</dt>
                            <dd class="flex shrink-0 gap-1">
                                <kbd
                                    v-for="key in item.keys"
                                    :key="key"
                                    class="min-w-6 rounded border border-border bg-muted/50 px-1.5 py-0.5 text-center font-mono text-[11px]"
                                    >{{ key }}</kbd
                                >
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>
        </DialogContent>
    </Dialog>
</template>
