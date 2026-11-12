<script setup lang="ts">
/*
 * Console sidebar: navigation grouped by job, collapsible groups (remembered per browser),
 * actionable queue counts and the account menu. Links follow the viewer's permissions.
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    ChevronsUpDown,
    Globe,
    LogOut,
    Search,
    ShieldCheck,
    UserRound,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import { useAdminNav } from '@/components/admin/nav';
import { useConsoleCounts } from '@/components/admin/useConsoleCounts';
import BrandLogo from '@/components/site/BrandLogo.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';

const emit = defineEmits<{ search: [] }>();

const page = usePage();
const { groups, activeHref } = useAdminNav();
const { counts } = useConsoleCounts();
const { state, isMobile, setOpenMobile } = useSidebar();

const STORAGE_KEY = 'admin.sidebar.collapsed';

const readCollapsed = (): string[] => {
    try {
        return JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '[]');
    } catch {
        return [];
    }
};

const collapsed = ref<string[]>(
    typeof window === 'undefined' ? [] : readCollapsed(),
);

watch(collapsed, (value) => {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(value));
    } catch {
        // Not critical: groups simply reopen next visit.
    }
});

const containsActive = (key: string) =>
    groups.value
        .find((group) => group.key === key)
        ?.items.some((item) => item.href === activeHref.value) ?? false;

const isOpen = (key: string) =>
    state.value === 'collapsed' ||
    containsActive(key) ||
    !collapsed.value.includes(key);

const toggleGroup = (key: string) => {
    collapsed.value = collapsed.value.includes(key)
        ? collapsed.value.filter((k) => k !== key)
        : [...collapsed.value, key];
};

const groupCount = (key: string) =>
    groups.value
        .find((group) => group.key === key)
        ?.items.reduce(
            (sum, item) =>
                sum + (item.count ? (counts.value[item.count] ?? 0) : 0),
            0,
        ) ?? 0;

const formatCount = (value: number) => (value > 99 ? '99+' : String(value));

const closeOnMobile = () => {
    if (isMobile.value) {
        setOpenMobile(false);
    }
};

const openSearch = () => {
    closeOnMobile();
    emit('search');
};

const signOut = () => router.post('/admin/logout');

const initials = (name: string | undefined) =>
    (name ?? '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');

const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.platform);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader class="gap-2">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/admin" @click="closeOnMobile"
                            ><BrandLogo subtitle="Operations console"
                        /></Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        tooltip="Search (Ctrl K)"
                        class="border border-sidebar-border bg-sidebar-accent/40 text-muted-foreground hover:text-foreground"
                        @click="openSearch"
                    >
                        <Search />
                        <span class="flex-1">Search…</span>
                        <kbd
                            class="rounded border border-sidebar-border px-1.5 text-[10px] tracking-wide group-data-[collapsible=icon]:hidden"
                            >{{ isMac ? '⌘' : 'Ctrl' }} K</kbd
                        >
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-0">
            <SidebarGroup v-for="group in groups" :key="group.key" class="py-1">
                <SidebarGroupLabel
                    v-if="group.label"
                    as="button"
                    type="button"
                    class="group/label w-full justify-between text-[11px] font-semibold tracking-wider uppercase hover:text-sidebar-foreground"
                    :aria-expanded="isOpen(group.key)"
                    @click="toggleGroup(group.key)"
                >
                    <span>{{ group.label }}</span>
                    <span class="flex items-center gap-1.5">
                        <span
                            v-if="!isOpen(group.key) && groupCount(group.key)"
                            class="rounded-full bg-gold/15 px-1.5 text-[10px] text-gold tabular-nums"
                            >{{ formatCount(groupCount(group.key)) }}</span
                        >
                        <ChevronDown
                            class="size-3.5 transition-transform"
                            :class="isOpen(group.key) ? '' : '-rotate-90'"
                            aria-hidden="true"
                        />
                    </span>
                </SidebarGroupLabel>
                <SidebarMenu v-show="isOpen(group.key)">
                    <SidebarMenuItem
                        v-for="item in group.items"
                        :key="item.href"
                    >
                        <SidebarMenuButton
                            as-child
                            :is-active="item.href === activeHref"
                            :tooltip="item.title"
                        >
                            <Link
                                :href="item.href"
                                :aria-current="
                                    item.href === activeHref
                                        ? 'page'
                                        : undefined
                                "
                                @click="closeOnMobile"
                            >
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="item.count && counts[item.count]"
                            class="right-2 rounded-full bg-gold/15 px-1.5 text-[11px] font-semibold text-gold"
                        >
                            <span class="sr-only">{{ item.title }}: </span
                            >{{ formatCount(counts[item.count] ?? 0) }}
                            <span class="sr-only"> waiting</span>
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <SidebarMenuButton
                                size="lg"
                                class="data-[state=open]:bg-sidebar-accent"
                            >
                                <span
                                    class="grid size-8 shrink-0 place-items-center rounded-lg bg-primary/20 text-xs font-semibold text-primary-foreground ring-1 ring-primary/40"
                                    aria-hidden="true"
                                    >{{
                                        initials(page.props.auth?.user?.name)
                                    }}</span
                                >
                                <span
                                    class="grid min-w-0 flex-1 text-left leading-tight"
                                >
                                    <span
                                        class="truncate text-sm font-semibold"
                                        >{{ page.props.auth?.user?.name }}</span
                                    >
                                    <span
                                        class="truncate text-xs text-muted-foreground"
                                        >{{
                                            (page.props.auth?.user?.roles ?? [])
                                                .map((r) => r.label)
                                                .join(', ')
                                        }}</span
                                    >
                                </span>
                                <ChevronsUpDown
                                    class="ml-auto size-4 opacity-60"
                                />
                            </SidebarMenuButton>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            side="top"
                            align="start"
                            class="w-(--reka-dropdown-menu-trigger-width) min-w-56"
                        >
                            <DropdownMenuLabel class="font-normal">
                                <p class="truncate text-sm font-medium">
                                    {{ page.props.auth?.user?.name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ page.props.auth?.user?.email }}
                                </p>
                            </DropdownMenuLabel>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child>
                                <Link
                                    href="/settings/profile"
                                    class="cursor-pointer"
                                >
                                    <UserRound class="size-4" /> Profile
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <Link
                                    href="/settings/security"
                                    class="cursor-pointer"
                                >
                                    <ShieldCheck class="size-4" /> Security
                                    &amp; two-factor
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <a href="/" class="cursor-pointer">
                                    <Globe class="size-4" /> View public site
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                class="cursor-pointer"
                                @select="signOut"
                            >
                                <LogOut class="size-4" /> Sign out
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
</template>
