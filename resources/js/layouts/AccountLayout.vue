<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    FlaskConical,
    KeyRound,
    LayoutDashboard,
    LifeBuoy,
    LogOut,
    Settings2,
    ShieldCheck,
    Ticket,
    UserRound,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import ConfirmHost from '@/components/account/ConfirmHost.vue';
import { useInitials } from '@/composables/useInitials';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';

type NavItem = {
    label: string;
    href: string;
    icon: Component;
    exact?: boolean;
    also?: string[];
    badge?: number;
};

const page = usePage();
const { t, locale } = useTrans();
const { getInitials } = useInitials();
const lp = (path = '') => localePath(locale.value, path);

const nav = computed(
    () =>
        (page.props.accountNav as
            | { actionRequired: number; awaitingReply: number }
            | undefined) ?? { actionRequired: 0, awaitingReply: 0 },
);
const user = computed(() => page.props.auth?.user);
const unread = computed(() => Number(page.props.unreadNotices ?? 0));

const primary = computed<NavItem[]>(() => [
    {
        label: t('Overview'),
        href: lp('/account'),
        icon: LayoutDashboard,
        exact: true,
    },
    {
        label: t('My bookings'),
        href: lp('/account/bookings'),
        icon: Ticket,
        badge: nav.value.actionRequired,
    },
    {
        label: t('My family'),
        href: lp('/account/family'),
        icon: Users,
        also: [lp('/account/participants')],
    },
    {
        label: t('Notifications'),
        href: lp('/account/notifications'),
        icon: Bell,
        badge: unread.value,
    },
    {
        label: t('Support'),
        href: lp('/account/support'),
        icon: LifeBuoy,
        badge: nav.value.awaitingReply,
    },
]);

const settings = computed<NavItem[]>(() => [
    { label: t('Profile'), href: lp('/account/profile'), icon: UserRound },
    {
        label: t('Preferences'),
        href: lp('/account/preferences'),
        icon: Settings2,
    },
    {
        label: t('Sign-in & security'),
        href: lp('/account/security'),
        icon: KeyRound,
    },
    {
        label: t('Privacy & data'),
        href: lp('/account/privacy'),
        icon: ShieldCheck,
    },
]);

const testing = computed<NavItem[]>(() =>
    page.props.devInbox
        ? [
              {
                  label: t('Dev inbox'),
                  href: lp('/account/dev-inbox'),
                  icon: FlaskConical,
              },
          ]
        : [],
);

const all = computed(() => [
    ...primary.value,
    ...settings.value,
    ...testing.value,
]);

const isActive = (item: NavItem) => {
    const path = page.url.split('?')[0].split('#')[0];

    return item.exact
        ? path === item.href
        : [item.href, ...(item.also ?? [])].some(
              (candidate) =>
                  path === candidate || path.startsWith(`${candidate}/`),
          );
};

const badgeLabel = (item: NavItem) =>
    item.badge
        ? t(':count need your attention', { count: item.badge })
        : undefined;

/* Keep the active tab visible in the mobile strip. */
const strip = ref<HTMLElement | null>(null);
const revealActive = async () => {
    await nextTick();
    strip.value
        ?.querySelector<HTMLElement>('[aria-current="page"]')
        ?.scrollIntoView({ block: 'nearest', inline: 'center' });
};
onMounted(revealActive);
watch(() => page.url, revealActive);

const signOut = () => router.post(lp('/sign-out'));
</script>

<template>
    <div class="container-page pb-12 lg:py-10">
        <!-- Mobile and tablet: compact tab strip under the fixed site header. -->
        <nav
            data-print="hide"
            :aria-label="t('Account')"
            class="sticky top-16 z-30 -mx-4 mb-5 border-b border-border/70 bg-background/90 backdrop-blur-md sm:-mx-6 lg:hidden"
        >
            <div
                ref="strip"
                class="scrollbar-none flex gap-1 overflow-x-auto px-4 py-2 sm:px-6"
            >
                <Link
                    v-for="item in all"
                    :key="item.href"
                    :href="item.href"
                    class="relative inline-flex min-h-10 shrink-0 items-center gap-2 rounded-xl px-3 text-sm font-medium transition"
                    :class="
                        isActive(item)
                            ? 'bg-primary/15 text-foreground ring-1 ring-primary/40'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    :aria-current="isActive(item) ? 'page' : undefined"
                >
                    <component
                        :is="item.icon"
                        class="size-4"
                        :class="isActive(item) ? 'text-gold' : ''"
                        aria-hidden="true"
                    />
                    {{ item.label }}
                    <span
                        v-if="item.badge"
                        class="grid min-w-5 place-items-center rounded-full bg-gold px-1 text-[11px] leading-5 font-bold text-gold-foreground tabular-nums"
                        :aria-label="badgeLabel(item)"
                        >{{ item.badge }}</span
                    >
                </Link>
            </div>
        </nav>

        <div
            class="grid grid-cols-1 gap-8 lg:grid-cols-[15.5rem_minmax(0,1fr)]"
        >
            <aside
                data-print="hide"
                class="scrollbar-none hidden lg:sticky lg:top-32 lg:block lg:max-h-[calc(100dvh-9rem)] lg:self-start lg:overflow-y-auto lg:pb-4"
            >
                <div
                    class="flex items-center gap-3 rounded-2xl border border-border bg-card p-3.5"
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-full bg-gradient-to-br from-primary to-vermilion text-sm font-bold text-white"
                        aria-hidden="true"
                        >{{ getInitials(user?.name ?? '') }}</span
                    >
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold">
                            {{ user?.name }}
                        </p>
                        <p class="truncate text-xs text-muted-foreground">
                            {{ user?.email }}
                        </p>
                    </div>
                    <Link
                        :href="lp('/account/notifications')"
                        class="relative grid size-9 shrink-0 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :aria-label="
                            unread
                                ? t('Notifications, :count unread', {
                                      count: unread,
                                  })
                                : t('Notifications')
                        "
                    >
                        <Bell class="size-[18px]" aria-hidden="true" />
                        <span
                            v-if="unread"
                            class="absolute -top-0.5 -right-0.5 grid min-w-[18px] place-items-center rounded-full bg-gold px-1 text-[10px] leading-[18px] font-bold text-gold-foreground tabular-nums ring-2 ring-card"
                            aria-hidden="true"
                            >{{ unread > 9 ? '9+' : unread }}</span
                        >
                    </Link>
                </div>

                <nav :aria-label="t('Account')" class="mt-4 space-y-5">
                    <ul class="space-y-0.5">
                        <li v-for="item in primary" :key="item.href">
                            <Link
                                :href="item.href"
                                class="group flex min-h-10 items-center gap-3 rounded-xl px-3 text-sm font-medium transition"
                                :class="
                                    isActive(item)
                                        ? 'bg-primary/12 text-foreground ring-1 ring-primary/30'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                "
                                :aria-current="
                                    isActive(item) ? 'page' : undefined
                                "
                            >
                                <component
                                    :is="item.icon"
                                    class="size-4 shrink-0"
                                    :class="isActive(item) ? 'text-gold' : ''"
                                    aria-hidden="true"
                                />
                                <span class="flex-1 truncate">{{
                                    item.label
                                }}</span>
                                <span
                                    v-if="item.badge"
                                    class="grid min-w-5 place-items-center rounded-full bg-gold px-1.5 text-[11px] leading-5 font-bold text-gold-foreground tabular-nums"
                                    :aria-label="badgeLabel(item)"
                                    >{{ item.badge }}</span
                                >
                            </Link>
                        </li>
                    </ul>

                    <div>
                        <p
                            class="mb-1.5 px-3 text-[11px] font-semibold tracking-wider text-muted-foreground/80 uppercase"
                        >
                            {{ t('Settings') }}
                        </p>
                        <ul class="space-y-0.5">
                            <li v-for="item in settings" :key="item.href">
                                <Link
                                    :href="item.href"
                                    class="flex min-h-10 items-center gap-3 rounded-xl px-3 text-sm font-medium transition"
                                    :class="
                                        isActive(item)
                                            ? 'bg-primary/12 text-foreground ring-1 ring-primary/30'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                    "
                                    :aria-current="
                                        isActive(item) ? 'page' : undefined
                                    "
                                >
                                    <component
                                        :is="item.icon"
                                        class="size-4 shrink-0"
                                        :class="
                                            isActive(item) ? 'text-gold' : ''
                                        "
                                        aria-hidden="true"
                                    />
                                    {{ item.label }}
                                </Link>
                            </li>
                        </ul>
                    </div>

                    <div v-if="testing.length">
                        <p
                            class="mb-1.5 px-3 text-[11px] font-semibold tracking-wider text-muted-foreground/80 uppercase"
                        >
                            {{ t('Test tools') }}
                        </p>
                        <ul>
                            <li v-for="item in testing" :key="item.href">
                                <Link
                                    :href="item.href"
                                    class="flex min-h-10 items-center gap-3 rounded-xl px-3 text-sm font-medium transition"
                                    :class="
                                        isActive(item)
                                            ? 'bg-primary/12 text-foreground ring-1 ring-primary/30'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                    "
                                    :aria-current="
                                        isActive(item) ? 'page' : undefined
                                    "
                                >
                                    <component
                                        :is="item.icon"
                                        class="size-4 shrink-0"
                                        :class="
                                            isActive(item) ? 'text-gold' : ''
                                        "
                                        aria-hidden="true"
                                    />
                                    {{ item.label }}
                                </Link>
                            </li>
                        </ul>
                    </div>

                    <div class="border-t border-border pt-3">
                        <button
                            type="button"
                            class="flex min-h-10 w-full items-center gap-3 rounded-xl px-3 text-sm font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            @click="signOut"
                        >
                            <LogOut class="size-4" aria-hidden="true" />
                            {{ t('Sign out') }}
                        </button>
                    </div>
                </nav>
            </aside>

            <div class="min-w-0">
                <slot />
            </div>
        </div>

        <ConfirmHost />
    </div>
</template>
