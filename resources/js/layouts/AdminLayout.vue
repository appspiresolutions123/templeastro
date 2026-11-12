<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Keyboard, Search, ShieldAlert } from '@lucide/vue';
import { useEventListener } from '@vueuse/core';
import { ref } from 'vue';
import AdminSidebar from '@/components/admin/AdminSidebar.vue';
import CommandPalette from '@/components/admin/CommandPalette.vue';
import KeyboardShortcuts from '@/components/admin/KeyboardShortcuts.vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();

const page = usePage();
const searchOpen = ref(false);
const shortcutsOpen = ref(false);

const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.platform);

/* Ctrl/⌘ K anywhere, or "/" outside text fields, opens the quick search; "?" lists the shortcuts. */
useEventListener('keydown', (event: KeyboardEvent) => {
    const target = event.target as HTMLElement | null;
    const typing =
        !!target &&
        (target.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));

    if (event.key === '?' && !typing && !event.metaKey && !event.ctrlKey) {
        event.preventDefault();
        shortcutsOpen.value = !shortcutsOpen.value;

        return;
    }

    if (
        (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) ||
        (event.key === '/' && !typing && !event.metaKey && !event.ctrlKey)
    ) {
        event.preventDefault();
        searchOpen.value = !searchOpen.value;
    }
});
</script>

<template>
    <AppShell variant="sidebar">
        <AdminSidebar @search="searchOpen = true" />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <header
                class="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b border-sidebar-border/70 bg-background/85 px-4 backdrop-blur md:rounded-t-xl md:px-5"
            >
                <SidebarTrigger class="-ml-1" />
                <div class="min-w-0 flex-1 overflow-hidden">
                    <Breadcrumbs
                        v-if="breadcrumbs.length"
                        :breadcrumbs="breadcrumbs"
                    />
                </div>
                <button
                    type="button"
                    class="inline-flex h-9 items-center gap-2 rounded-lg border border-border bg-card/60 px-3 text-sm text-muted-foreground transition hover:border-primary/40 hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    aria-label="Quick search"
                    @click="searchOpen = true"
                >
                    <Search class="size-4" aria-hidden="true" />
                    <span class="hidden lg:inline">Search or jump to…</span>
                    <kbd
                        class="hidden rounded border border-border px-1.5 text-[10px] lg:inline"
                        >{{ isMac ? '⌘' : 'Ctrl' }} K</kbd
                    >
                </button>
                <button
                    type="button"
                    class="hidden h-9 w-9 items-center justify-center rounded-lg border border-border bg-card/60 text-muted-foreground transition hover:border-primary/40 hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none md:inline-flex"
                    aria-label="Keyboard shortcuts"
                    title="Keyboard shortcuts (?)"
                    @click="shortcutsOpen = true"
                >
                    <Keyboard class="size-4" aria-hidden="true" />
                </button>
            </header>
            <div
                v-if="
                    page.props.auth?.user &&
                    !page.props.auth.user.two_factor_enabled
                "
                class="mx-4 mt-4 flex items-center gap-2 rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-sm md:mx-6"
                role="note"
            >
                <ShieldAlert class="size-4 shrink-0 text-warning" />
                <span class="min-w-0 flex-1"
                    >Two-factor authentication is required for staff in
                    production.</span
                >
                <Link
                    href="/settings/security"
                    class="shrink-0 font-semibold text-warning hover:underline"
                    >Enable</Link
                >
            </div>
            <div class="flex-1 p-4 md:p-6">
                <slot />
            </div>
        </AppContent>
        <CommandPalette v-model:open="searchOpen" />
        <KeyboardShortcuts v-model:open="shortcutsOpen" />
        <Toaster rich-colors position="top-right" />
    </AppShell>
</template>
