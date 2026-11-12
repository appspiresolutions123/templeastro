<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BadgeIndianRupee,
    BusFront,
    CalendarClock,
    CalendarDays,
    ClipboardList,
    Gauge,
    LogOut,
    ShieldCheck,
    Sparkles,
    Star,
    Ticket,
    UserRound,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import { usePartner } from '@/components/partner/usePartner';
import BrandLogo from '@/components/site/BrandLogo.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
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
} from '@/components/ui/sidebar';
import { useTrans } from '@/composables/useTrans';

type Item = { title: string; href: string; icon: Component; badge?: number };

const page = usePage();
const { t } = useTrans();
const { partner, typeLabel, isOperator } = usePartner();

const actionBadge = computed(() => partner.value?.action_count || undefined);

const operatorGroups = computed<{ label: string; items: Item[] }[]>(() => [
    {
        label: t('My work'),
        items: [
            { title: t('Dashboard'), href: '/partner', icon: Gauge },
            {
                title: t('Trip requests'),
                href: '/partner/trips',
                icon: Ticket,
                badge: actionBadge.value,
            },
            {
                title: t('Departures'),
                href: '/partner/departures',
                icon: CalendarClock,
            },
        ],
    },
    {
        label: t('My listing'),
        items: [
            { title: t('Packages'), href: '/partner/packages', icon: BusFront },
            {
                title: t('My profile'),
                href: '/partner/profile',
                icon: UserRound,
            },
            {
                title: t('Reviews'),
                href: '/partner/reviews',
                icon: Star,
            },
            {
                title: t('My requests'),
                href: '/partner/requests',
                icon: ClipboardList,
            },
        ],
    },
]);

const serviceGroups = computed<{ label: string; items: Item[] }[]>(() => [
    {
        label: t('My work'),
        items: [
            { title: t('Dashboard'), href: '/partner', icon: Gauge },
            {
                title: t('Bookings'),
                href: '/partner/bookings',
                icon: Ticket,
                badge: actionBadge.value,
            },
            {
                title: t('Calendar'),
                href: '/partner/calendar',
                icon: CalendarDays,
            },
            {
                title: t('Availability'),
                href: '/partner/availability',
                icon: CalendarClock,
            },
        ],
    },
    {
        label: t('My listing'),
        items: [
            {
                title: t('My services'),
                href: '/partner/services',
                icon: Sparkles,
            },
            {
                title: t('Prices'),
                href: '/partner/prices',
                icon: BadgeIndianRupee,
            },
            {
                title: t('My profile'),
                href: '/partner/profile',
                icon: UserRound,
            },
            {
                title: t('Reviews'),
                href: '/partner/reviews',
                icon: Star,
            },
            {
                title: t('My requests'),
                href: '/partner/requests',
                icon: ClipboardList,
            },
        ],
    },
]);

const groups = computed(() =>
    isOperator.value ? operatorGroups.value : serviceGroups.value,
);

const isActive = (href: string) => {
    const path = page.url.split('?')[0];

    return href === '/partner'
        ? path === '/partner'
        : path === href || path.startsWith(`${href}/`);
};

const verificationTone = computed(() => {
    if (partner.value?.bookable) {
        return 'success';
    }

    return partner.value?.verification_status === 'in_review'
        ? 'info'
        : 'warning';
});

/**
 * Sign out and return to the staff and partner sign-in page (not the public home page).
 * Falls back to the regular Inertia sign-out if the JSON request is refused.
 */
const signOut = async () => {
    const token = decodeURIComponent(
        document.cookie
            .split('; ')
            .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );

    try {
        const response = await fetch('/admin/logout', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': token,
            },
        });

        if (response.ok) {
            router.flushAll();
            window.location.assign('/admin/login');

            return;
        }
    } catch {
        // Fall through to the regular sign-out below.
    }

    router.flushAll();
    router.post('/admin/logout');
};
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/partner"
                            ><BrandLogo :subtitle="t('Partner portal')"
                        /></Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <Link
                v-if="partner"
                href="/partner/profile"
                class="mt-1 flex items-center gap-2.5 rounded-xl border border-sidebar-border bg-sidebar-accent/50 p-2.5 transition group-data-[collapsible=icon]:hidden hover:border-primary/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <img
                    v-if="partner.photo_url"
                    :src="partner.photo_url"
                    alt=""
                    class="size-9 shrink-0 rounded-full object-cover ring-1 ring-border"
                />
                <span
                    v-else
                    class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/15 text-sm font-semibold"
                    aria-hidden="true"
                    >{{ partner.name.slice(0, 1) }}</span
                >
                <span class="grid min-w-0 gap-1">
                    <span class="truncate text-sm font-semibold">{{
                        partner.name
                    }}</span>
                    <span class="flex min-w-0 items-center gap-1.5">
                        <span class="truncate text-xs text-muted-foreground">{{
                            typeLabel
                        }}</span>
                        <StatusBadge
                            class="shrink-0"
                            :tone="verificationTone"
                            :label="
                                partner.bookable
                                    ? t('Verified')
                                    : partner.verification_label
                            "
                        />
                    </span>
                </span>
            </Link>
        </SidebarHeader>

        <SidebarContent>
            <SidebarGroup
                v-for="group in groups"
                :key="group.label"
                class="py-1"
            >
                <SidebarGroupLabel>{{ group.label }}</SidebarGroupLabel>
                <SidebarMenu>
                    <SidebarMenuItem
                        v-for="item in group.items"
                        :key="item.href"
                    >
                        <SidebarMenuButton
                            as-child
                            :is-active="isActive(item.href)"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="item.badge"
                            class="rounded-full bg-gold/20 text-gold"
                            >{{ item.badge
                            }}<span class="sr-only">
                                {{ t('need your action') }}</span
                            ></SidebarMenuBadge
                        >
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        :is-active="isActive('/partner/account')"
                        :tooltip="t('Account & security')"
                    >
                        <Link href="/partner/account">
                            <ShieldCheck />
                            <span>{{ t('Account & security') }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        :tooltip="t('Sign out')"
                        class="text-muted-foreground"
                        @click="signOut"
                    >
                        <LogOut />
                        <span>{{ t('Sign out') }}</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
</template>
