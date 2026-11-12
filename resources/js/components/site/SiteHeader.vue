<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Bell,
    BookOpen,
    CalendarDays,
    CalendarHeart,
    ChevronDown,
    Compass,
    Flame,
    Handshake,
    HeartHandshake,
    Info,
    Landmark,
    LayoutDashboard,
    LifeBuoy,
    LogOut,
    Mail,
    MapPin,
    Menu,
    MoonStar,
    Orbit,
    Route,
    Search,
    ShieldCheck,
    Sparkles,
    Sunrise,
    Ticket,
    UserRound,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import BrandLogo from '@/components/site/BrandLogo.vue';
import CityLanguageDialog from '@/components/site/CityLanguageDialog.vue';
import SearchSuggestList from '@/components/public/SearchSuggestList.vue';
import { useSearchSuggestions } from '@/composables/useSearchSuggestions';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useTrans } from '@/composables/useTrans';
import { localePath, switchLocalePath } from '@/lib/links';

/*
 * Two-row site header.
 * Row 1: logo, search, city, language, account and the "Book a pooja" action.
 * Row 2: the section menu (Poojas … Help). Each item opens a two-column menu on hover
 * (short intent delay) or on click/Enter; Escape closes it and returns focus.
 * On the video landing (`overlay`) both rows float transparently over the hero and turn
 * into solid dark glass once the page scrolls or a menu opens.
 */
type MainLink = {
    label: string;
    description: string;
    href: string;
    icon: Component;
};

type QuickLink = { label: string; href: string };

type NavItem = {
    key: string;
    label: string;
    match: string[];
    links: MainLink[];
    quickTitle: string;
    quick: QuickLink[];
    viewAll?: QuickLink;
};

const props = withDefaults(defineProps<{ overlay?: boolean }>(), {
    overlay: false,
});

const page = usePage();
const { t, locale } = useTrans();

const chooserOpen = ref(false);
const mobileOpen = ref(false);
const openMenu = ref<string | null>(null);
const scrolled = ref(false);
const query = ref('');
const suggest = useSearchSuggestions(query, locale);
const suggestAllUrl = computed(
    () =>
        `${localePath(locale.value, '/search')}?q=${encodeURIComponent(query.value.trim())}`,
);
const showSuggestions = computed(
    () => suggest.open.value && query.value.trim().length >= 2,
);

function closeSuggestionsOnBlur(event: FocusEvent) {
    const next = event.relatedTarget as Node | null;

    if (!next || !(event.currentTarget as HTMLElement).contains(next)) {
        suggest.open.value = false;
    }
}

const user = computed(() => page.props.auth?.user ?? null);
const unreadNotices = computed(() => Number(page.props.unreadNotices ?? 0));
const today = computed(() => page.props.today ?? null);
const navigation = computed(() => page.props.navigation);
const lp = (path = '') => localePath(locale.value, path);

/** Transparent only on the video landing, at the very top, with nothing open. */
const solid = computed(
    () =>
        !props.overlay ||
        scrolled.value ||
        openMenu.value !== null ||
        mobileOpen.value,
);

const todayLabel = computed(() =>
    today.value?.tithi
        ? `${t(today.value.tithi)}${today.value.nakshatra ? ` · ${t(today.value.nakshatra)}` : ''}`
        : t("Today's Panchangam"),
);

const isoDate = (offsetDays: number) => {
    const date = new Date();
    date.setDate(date.getDate() + offsetDays);

    return date.toISOString().slice(0, 10);
};

const monthParam = (offsetMonths: number) => {
    const date = new Date();
    date.setDate(1);
    date.setMonth(date.getMonth() + offsetMonths);

    return {
        value: date.toISOString().slice(0, 7),
        label: date.toLocaleDateString(
            locale.value === 'te' ? 'te-IN' : 'en-IN',
            {
                month: 'long',
                year: 'numeric',
            },
        ),
    };
};

const year = new Date().getFullYear();

const nav = computed<NavItem[]>(() => {
    const items = navigation.value ?? {
        poojaCategories: [],
        astrologyServices: [],
        vastuServices: [],
        temples: [],
        libraryCategories: [],
    };
    const citySlug = page.props.city?.slug ?? 'hyderabad';
    const panchangamCities = (page.props.cities ?? [])
        .filter((city) => city.is_panchangam_supported)
        .slice(0, 5);
    const thisMonth = monthParam(0);
    const nextMonth = monthParam(1);

    return [
        {
            key: 'poojas',
            label: t('Poojas'),
            match: ['/poojas', '/priests'],
            links: [
                {
                    label: t('Poojas & homams'),
                    description: t('At home, near a temple or online'),
                    href: lp('/poojas'),
                    icon: Flame,
                },
                {
                    label: t('Find a priest'),
                    description: t(
                        'Verified pandits by language and tradition',
                    ),
                    href: lp('/priests'),
                    icon: Users,
                },
                {
                    label: t('Pooja with a temple trip'),
                    description: t('Add a pooja to a pilgrimage package'),
                    href: lp('/pilgrimages'),
                    icon: Route,
                },
            ],
            quickTitle: t('Categories'),
            quick: items.poojaCategories.map((c) => ({
                label: c.label,
                href: lp(`/poojas/category/${c.slug}`),
            })),
            viewAll: { label: t('All poojas'), href: lp('/poojas') },
        },
        {
            key: 'astrology',
            label: t('Astrology'),
            match: ['/astrology'],
            links: [
                {
                    label: t('Consultations'),
                    description: t('Birth chart, muhurtham and matching'),
                    href: lp('/astrology'),
                    icon: Orbit,
                },
                {
                    label: t('Astrologers'),
                    description: t('Video or phone call at a fixed price'),
                    href: lp('/astrology/experts'),
                    icon: Sparkles,
                },
            ],
            quickTitle: t('Popular consultations'),
            quick: items.astrologyServices.map((s) => ({
                label: s.label,
                href: lp(`/astrology/services/${s.slug}`),
            })),
            viewAll: {
                label: t('All astrologers'),
                href: lp('/astrology/experts'),
            },
        },
        {
            key: 'vastu',
            label: t('Vastu'),
            match: ['/vastu'],
            links: [
                {
                    label: t('Vastu consultation'),
                    description: t('Home, plot or office review'),
                    href: lp('/vastu'),
                    icon: Compass,
                },
                {
                    label: t('Vastu experts'),
                    description: t('On-site or online, with a written summary'),
                    href: lp('/vastu/experts'),
                    icon: Landmark,
                },
            ],
            quickTitle: t('Popular services'),
            quick: items.vastuServices.map((s) => ({
                label: s.label,
                href: lp(`/vastu/services/${s.slug}`),
            })),
            viewAll: { label: t('All Vastu services'), href: lp('/vastu') },
        },
        {
            key: 'temples',
            label: t('Temples'),
            match: ['/temples'],
            links: [
                {
                    label: t('Temple directory'),
                    description: t('Timings, etiquette and official links'),
                    href: lp('/temples'),
                    icon: Landmark,
                },
                {
                    label: t('Plan a temple trip'),
                    description: t(
                        'Verified tour operators, pooja at the temple',
                    ),
                    href: lp('/pilgrimages'),
                    icon: Route,
                },
            ],
            quickTitle: t('Featured temples'),
            quick: items.temples.map((temple) => ({
                label: temple.label,
                href: lp(`/temples/${temple.slug}`),
            })),
            viewAll: { label: t('All temples'), href: lp('/temples') },
        },
        {
            key: 'pilgrimages',
            label: t('Pilgrimages'),
            match: ['/pilgrimages'],
            links: [
                {
                    label: t('Pilgrimage packages'),
                    description: t('Itinerary, departures and seats left'),
                    href: lp('/pilgrimages'),
                    icon: Route,
                },
                {
                    label: t('Elderly-friendly trips'),
                    description: t(
                        'Trips operators mark as suitable for elders',
                    ),
                    href: lp('/pilgrimages?elderly=1'),
                    icon: HeartHandshake,
                },
            ],
            quickTitle: t('Departures'),
            quick: [
                {
                    label: t('Trips in :month', { month: thisMonth.label }),
                    href: lp(`/pilgrimages?month=${thisMonth.value}`),
                },
                {
                    label: t('Trips in :month', { month: nextMonth.label }),
                    href: lp(`/pilgrimages?month=${nextMonth.value}`),
                },
                {
                    label: t('Short trips (1–2 days)'),
                    href: lp('/pilgrimages?duration=short'),
                },
            ],
            viewAll: { label: t('All packages'), href: lp('/pilgrimages') },
        },
        {
            key: 'panchangam',
            label: t('Panchangam'),
            match: ['/panchangam'],
            links: [
                {
                    label: t("Today's Panchangam"),
                    description: todayLabel.value,
                    href: lp('/panchangam'),
                    icon: MoonStar,
                },
                {
                    label: t('Tomorrow'),
                    description: t('Plan ahead with tomorrow’s timings'),
                    href: lp(`/panchangam/${citySlug}/${isoDate(1)}`),
                    icon: Sunrise,
                },
            ],
            quickTitle: t('Other cities'),
            quick: panchangamCities.map((city) => ({
                label: city.name,
                href: lp(`/panchangam/${city.slug}/${isoDate(0)}`),
            })),
        },
        {
            key: 'festivals',
            label: t('Festivals'),
            match: ['/festivals'],
            links: [
                {
                    label: t('Festival calendar'),
                    description: t('Dates, observances and poojas'),
                    href: lp('/festivals'),
                    icon: CalendarDays,
                },
                {
                    label: t('Festival reminders'),
                    description: t('Get a note before the days that matter'),
                    href: lp('/account/preferences'),
                    icon: CalendarHeart,
                },
            ],
            quickTitle: t('By year'),
            quick: [
                { label: String(year), href: lp(`/festivals/${year}`) },
                { label: String(year + 1), href: lp(`/festivals/${year + 1}`) },
            ],
        },
        {
            key: 'library',
            label: t('Library'),
            match: ['/dharma'],
            links: [
                {
                    label: t('Dharma Library'),
                    description: t(
                        'Reviewed introductions to rituals and texts',
                    ),
                    href: lp('/dharma'),
                    icon: BookOpen,
                },
            ],
            quickTitle: t('Topics'),
            quick: items.libraryCategories.map((c) => ({
                label: c.label,
                href: lp(`/dharma/category/${c.slug}`),
            })),
            viewAll: { label: t('All articles'), href: lp('/dharma') },
        },
        {
            key: 'help',
            label: t('Help'),
            match: ['/help', '/contact', '/about'],
            links: [
                {
                    label: t('Help centre'),
                    description: t('Bookings, payments, refunds and more'),
                    href: lp('/help'),
                    icon: LifeBuoy,
                },
                {
                    label: t('Contact us'),
                    description: t('Our team replies within one working day'),
                    href: lp('/contact'),
                    icon: Mail,
                },
            ],
            quickTitle: t('More'),
            quick: [
                { label: t('Track booking'), href: lp('/account/bookings') },
                { label: t('About Temple Astro'), href: lp('/about') },
                { label: t('Partner sign-in'), href: '/admin/login' },
            ],
        },
    ];
});

const isActive = (match: string[]) => {
    const path = page.url.replace(/^\/(en|te)/, '');

    return match.some(
        (m) =>
            path === m || path.startsWith(`${m}/`) || path.startsWith(`${m}?`),
    );
};

/* Hover intent: open after a short pause, close a little later so the pointer can travel. */
let openTimer: ReturnType<typeof setTimeout> | undefined;
let closeTimer: ReturnType<typeof setTimeout> | undefined;

function hoverOpen(key: string) {
    clearTimeout(closeTimer);
    clearTimeout(openTimer);
    openTimer = setTimeout(
        () => (openMenu.value = key),
        openMenu.value ? 0 : 90,
    );
}

function hoverClose() {
    clearTimeout(openTimer);
    closeTimer = setTimeout(() => (openMenu.value = null), 160);
}

function toggle(key: string) {
    clearTimeout(openTimer);
    clearTimeout(closeTimer);
    openMenu.value = openMenu.value === key ? null : key;
}

function closeOnEscape(event: KeyboardEvent, key: string) {
    if (event.key === 'Escape' && openMenu.value === key) {
        openMenu.value = null;
        document.getElementById(`menu-trigger-${key}`)?.focus();
    }
}

function closeOnFocusOut(event: FocusEvent, key: string) {
    const next = event.relatedTarget as Node | null;
    const root = document.getElementById(`menu-root-${key}`);

    if (openMenu.value === key && (!next || !root?.contains(next))) {
        openMenu.value = null;
    }
}

function search() {
    const q = query.value.trim();
    suggest.open.value = false;

    router.get(lp('/search'), q ? { q } : {});
}

const onScroll = () => (scrolled.value = window.scrollY > 16);

onMounted(() => {
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    clearTimeout(openTimer);
    clearTimeout(closeTimer);
});

watch(
    () => page.url,
    () => {
        openMenu.value = null;
        mobileOpen.value = false;
    },
);

const otherLocale = computed(() => (locale.value === 'en' ? 'te' : 'en'));

function switchLanguage() {
    router.post(lp('/preferences'), {
        locale: otherLocale.value,
        city: page.props.city?.slug ?? null,
        return:
            switchLocalePath(window.location.pathname, otherLocale.value) +
            window.location.search,
    });
}

function signOut() {
    router.post(lp('/sign-out'));
}
</script>

<template>
    <header
        data-print="hide"
        class="fixed inset-x-0 top-0 z-40 text-white transition-[background-color,border-color,box-shadow] duration-500"
        :class="
            solid
                ? 'bg-[#070c1d]/90 shadow-[inset_0_-1px_0_rgb(255_255_255/0.1),0_14px_40px_-20px_rgb(0_0_0/0.9)] backdrop-blur-xl'
                : 'bg-transparent'
        "
    >
        <!-- Keeps white text legible over bright video frames while transparent. -->
        <div
            class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-40 bg-gradient-to-b from-black/65 to-transparent transition-opacity duration-500"
            :class="solid ? 'opacity-0' : 'opacity-100'"
            aria-hidden="true"
        />

        <!-- Row 1 -->
        <div class="container-page flex h-16 items-center gap-3">
            <Link
                :href="lp()"
                class="shrink-0 rounded-lg transition-transform duration-300 hover:scale-[1.02]"
                :aria-label="t('Temple Astro home')"
            >
                <span class="hidden sm:block"
                    ><BrandLogo :subtitle="t('Sanatana Dharma services')"
                /></span>
                <span class="sm:hidden"><BrandLogo compact /></span>
            </Link>

            <form
                class="group/search relative mx-auto hidden w-full max-w-xl items-center gap-2 rounded-full border border-white/15 bg-white/[0.06] py-1 pr-1 pl-4 transition duration-300 focus-within:border-gold/60 focus-within:bg-white/10 focus-within:shadow-[0_0_0_4px_rgb(255_200_80/0.08)] hover:border-white/30 lg:flex"
                role="search"
                @submit.prevent="search"
                @focusout="closeSuggestionsOnBlur"
            >
                <label for="header-search" class="sr-only">{{
                    t('Search poojas, temples, festivals')
                }}</label>
                <Search
                    class="size-4 shrink-0 text-white/50 transition-colors group-focus-within/search:text-gold"
                    aria-hidden="true"
                />
                <input
                    id="header-search"
                    v-model="query"
                    type="search"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-controls="header-search-suggestions"
                    :aria-expanded="showSuggestions"
                    :aria-activedescendant="
                        showSuggestions && suggest.active.value >= 0
                            ? `header-search-suggestions-option-${suggest.active.value}`
                            : undefined
                    "
                    class="h-8 min-w-0 flex-1 bg-transparent text-sm text-white outline-none placeholder:text-white/45"
                    :placeholder="t('Search poojas, temples, festivals')"
                    @focus="suggest.open.value = true"
                    @input="suggest.open.value = true"
                    @keydown="suggest.onKeydown"
                />
                <button
                    type="submit"
                    class="h-8 shrink-0 rounded-full bg-white/10 px-4 text-xs font-semibold transition hover:bg-gold hover:text-gold-foreground"
                >
                    {{ t('Search') }}
                </button>
                <SearchSuggestList
                    v-if="showSuggestions"
                    id="header-search-suggestions"
                    :items="suggest.items.value"
                    :total="suggest.total.value"
                    :loading="suggest.loading.value"
                    :query="query.trim()"
                    :active="suggest.active.value"
                    :all-url="suggestAllUrl"
                    @select="
                        (item) => {
                            query = '';
                            suggest.select(item);
                        }
                    "
                    @hover="(index) => (suggest.active.value = index)"
                />
            </form>

            <div class="ml-auto flex shrink-0 items-center gap-1.5 lg:ml-0">
                <div class="lg:hidden">
                    <Link
                        :href="lp('/search')"
                        class="icon-btn group"
                        :aria-label="t('Search')"
                    >
                        <Search
                            class="size-[18px] transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-12"
                        />
                    </Link>
                </div>

                <button
                    type="button"
                    class="hidden h-9 items-center gap-1.5 rounded-full px-3 text-sm text-white/80 transition hover:bg-white/10 hover:text-white xl:inline-flex"
                    :aria-label="t('Change city and language')"
                    @click="chooserOpen = true"
                >
                    <MapPin class="size-4 text-gold" aria-hidden="true" />
                    <span class="max-w-28 truncate">{{
                        page.props.city?.name ?? t('Choose city')
                    }}</span>
                </button>

                <button
                    type="button"
                    class="hidden h-9 items-center rounded-full border border-white/15 px-3 text-xs font-semibold text-white/80 transition hover:border-gold/60 hover:text-gold sm:inline-flex"
                    :lang="otherLocale"
                    :aria-label="
                        otherLocale === 'te'
                            ? 'తెలుగులో చదవండి'
                            : 'Read in English'
                    "
                    @click="switchLanguage"
                >
                    {{ otherLocale === 'te' ? 'తెలుగు' : 'English' }}
                </button>

                <DropdownMenu v-if="user">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            :aria-label="
                                unreadNotices
                                    ? t(
                                          'My account, :count unread notifications',
                                          {
                                              count: unreadNotices,
                                          },
                                      )
                                    : t('My account')
                            "
                            class="group relative grid size-10 place-items-center rounded-full"
                        >
                            <span
                                class="grid size-9 place-items-center rounded-full bg-gradient-to-br from-primary to-vermilion text-sm font-bold text-white ring-2 ring-white/15 transition duration-300 group-hover:ring-gold/70 group-data-[state=open]:ring-gold"
                                aria-hidden="true"
                                >{{ user.name.slice(0, 1) }}</span
                            >
                            <span
                                v-if="unreadNotices"
                                class="absolute top-0 right-0 size-3 rounded-full bg-gold ring-2 ring-background"
                                aria-hidden="true"
                            />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-60">
                        <DropdownMenuLabel class="font-normal">
                            <p class="text-sm font-semibold">{{ user.name }}</p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ user.email }}
                            </p>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem as-child>
                            <Link :href="lp('/account')"
                                ><LayoutDashboard class="size-4" />
                                {{ t('My account') }}</Link
                            >
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <Link :href="lp('/account/bookings')"
                                ><Ticket class="size-4" />
                                {{ t('My bookings') }}</Link
                            >
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="!user.is_staff" as-child>
                            <Link :href="lp('/account/notifications')"
                                ><Bell class="size-4" />
                                <span class="flex-1">{{
                                    t('Notifications')
                                }}</span>
                                <span
                                    v-if="unreadNotices"
                                    class="rounded-full bg-gold px-1.5 text-[11px] leading-5 font-bold text-gold-foreground tabular-nums"
                                    >{{ unreadNotices }}</span
                                ></Link
                            >
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <Link :href="lp('/account/family')"
                                ><Users class="size-4" />
                                {{ t('My family') }}</Link
                            >
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <Link :href="lp('/account/profile')"
                                ><UserRound class="size-4" />
                                {{ t('Profile') }}</Link
                            >
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <Link :href="lp('/account/support')"
                                ><LifeBuoy class="size-4" />
                                {{ t('Support') }}</Link
                            >
                        </DropdownMenuItem>
                        <template v-if="user.is_staff">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child>
                                <a href="/admin"
                                    ><ShieldCheck class="size-4" />
                                    {{ t('Admin console') }}</a
                                >
                            </DropdownMenuItem>
                        </template>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem @select="signOut">
                            <LogOut class="size-4" /> {{ t('Sign out') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Link
                    v-else
                    :href="lp('/sign-in')"
                    class="hidden h-10 items-center gap-1.5 rounded-full border border-white/20 px-4 text-sm font-semibold whitespace-nowrap text-white transition duration-300 hover:border-gold/70 hover:bg-white/5 hover:text-gold sm:inline-flex"
                >
                    <UserRound class="size-4" aria-hidden="true" />
                    {{ t('Sign in') }}
                </Link>

                <Link
                    :href="lp('/poojas')"
                    class="cta-shine relative hidden h-10 shrink-0 items-center gap-2 overflow-hidden rounded-full bg-gold px-5 text-sm font-semibold whitespace-nowrap text-gold-foreground shadow-[0_8px_30px_-10px_var(--glow-gold)] transition duration-300 hover:-translate-y-0.5 hover:shadow-[0_14px_38px_-8px_var(--glow-gold)] sm:inline-flex"
                >
                    <Flame class="size-4" aria-hidden="true" />
                    {{ t('Book a pooja') }}
                </Link>

                <div class="lg:hidden">
                    <Sheet v-model:open="mobileOpen">
                        <SheetTrigger as-child>
                            <button
                                type="button"
                                class="icon-btn"
                                :aria-label="t('Open menu')"
                            >
                                <Menu class="size-5" />
                            </button>
                        </SheetTrigger>
                        <SheetContent
                            side="right"
                            class="w-[88vw] max-w-sm overflow-y-auto"
                        >
                            <SheetHeader>
                                <SheetTitle class="text-left"
                                    ><BrandLogo
                                /></SheetTitle>
                            </SheetHeader>
                            <div class="grid gap-2 px-4">
                                <Link
                                    :href="lp('/poojas')"
                                    class="flex items-center justify-between rounded-xl bg-gold p-4 font-semibold text-gold-foreground"
                                >
                                    <span class="flex items-center gap-2"
                                        ><Flame class="size-4" />
                                        {{ t('Book a pooja') }}</span
                                    >
                                    <ArrowRight class="size-4" />
                                </Link>
                                <Link
                                    :href="lp('/panchangam')"
                                    class="flex items-center gap-2 rounded-xl border border-primary/30 bg-primary/10 p-4 text-sm font-medium"
                                >
                                    <MoonStar
                                        class="size-4 shrink-0 text-info"
                                    />
                                    <span class="truncate"
                                        >{{ t('Today') }} ·
                                        {{ todayLabel }}</span
                                    >
                                </Link>
                                <Link
                                    v-if="!user"
                                    :href="lp('/sign-in')"
                                    class="flex items-center gap-2 rounded-xl border border-border p-4 text-sm font-semibold"
                                >
                                    <UserRound class="size-4 text-gold" />
                                    {{ t('Sign in') }}
                                </Link>
                            </div>
                            <nav
                                class="mt-3 grid gap-4 px-4"
                                :aria-label="t('Mobile')"
                            >
                                <div v-for="item in nav" :key="item.key">
                                    <p
                                        class="mb-1 text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        {{ item.label }}
                                    </p>
                                    <Link
                                        v-for="link in item.links"
                                        :key="link.href"
                                        :href="link.href"
                                        class="flex items-center gap-3 rounded-xl px-2 py-2.5 transition hover:bg-muted"
                                    >
                                        <span
                                            class="grid size-8 place-items-center rounded-lg bg-gold/10 text-gold ring-1 ring-gold/25"
                                            ><component
                                                :is="link.icon"
                                                class="size-4"
                                        /></span>
                                        <span class="text-sm font-medium">{{
                                            link.label
                                        }}</span>
                                    </Link>
                                </div>
                                <a
                                    href="/admin/login"
                                    class="flex items-center gap-3 rounded-xl border-t border-border px-2 pt-4 pb-2.5 text-sm font-medium transition hover:bg-muted"
                                    ><Handshake class="size-4 text-gold" />{{
                                        t('Partner sign-in')
                                    }}</a
                                >
                            </nav>
                            <div
                                class="mt-auto flex items-center gap-2 border-t border-border p-4"
                            >
                                <button
                                    type="button"
                                    class="flex h-9 flex-1 items-center gap-2 rounded-md border border-input px-3 text-sm"
                                    @click="
                                        mobileOpen = false;
                                        chooserOpen = true;
                                    "
                                >
                                    <MapPin class="size-4 text-gold" />
                                    {{
                                        page.props.city?.name ??
                                        t('Choose city')
                                    }}
                                </button>
                                <button
                                    type="button"
                                    class="h-9 rounded-md border border-input px-3 text-sm font-semibold"
                                    :lang="otherLocale"
                                    @click="switchLanguage"
                                >
                                    {{
                                        otherLocale === 'te'
                                            ? 'తెలుగు'
                                            : 'English'
                                    }}
                                </button>
                            </div>
                        </SheetContent>
                    </Sheet>
                </div>
            </div>
        </div>

        <!-- Row 2: section menu -->
        <div
            class="hidden shadow-[inset_0_1px_0_rgb(255_255_255/0.08)] lg:block"
        >
            <div class="container-page flex h-12 items-center gap-2">
                <nav
                    class="-ml-3 flex flex-1 items-center gap-0.5"
                    :aria-label="t('Main')"
                >
                    <div
                        v-for="(item, index) in nav"
                        :id="`menu-root-${item.key}`"
                        :key="item.key"
                        class="relative"
                        @mouseenter="hoverOpen(item.key)"
                        @mouseleave="hoverClose"
                        @keydown="closeOnEscape($event, item.key)"
                        @focusout="closeOnFocusOut($event, item.key)"
                    >
                        <button
                            :id="`menu-trigger-${item.key}`"
                            type="button"
                            class="nav-link"
                            :class="{
                                'is-active': isActive(item.match),
                                'is-open': openMenu === item.key,
                            }"
                            :aria-expanded="openMenu === item.key"
                            :aria-controls="`menu-panel-${item.key}`"
                            @click="toggle(item.key)"
                        >
                            {{ item.label }}
                            <ChevronDown
                                class="size-3.5 opacity-60 transition-transform duration-300"
                                :class="
                                    openMenu === item.key ? 'rotate-180' : ''
                                "
                                aria-hidden="true"
                            />
                        </button>

                        <Transition
                            enter-active-class="transition duration-200 ease-out"
                            enter-from-class="opacity-0 translate-y-2"
                            leave-active-class="transition duration-150 ease-in"
                            leave-to-class="opacity-0 translate-y-1"
                        >
                            <div
                                v-show="openMenu === item.key"
                                :id="`menu-panel-${item.key}`"
                                class="absolute top-full w-[36rem] pt-2"
                                :class="
                                    index >= nav.length - 3
                                        ? 'right-0'
                                        : 'left-0'
                                "
                            >
                                <div
                                    class="relative grid grid-cols-[1.15fr_1fr] overflow-hidden rounded-2xl border border-white/10 bg-[#0b1229] shadow-[0_30px_70px_-25px_rgb(0_0_0/0.95)]"
                                >
                                    <span
                                        class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-gold/70 to-transparent"
                                        aria-hidden="true"
                                    />
                                    <div class="p-2">
                                        <Link
                                            v-for="link in item.links"
                                            :key="link.href"
                                            :href="link.href"
                                            class="menu-item group/item"
                                        >
                                            <span class="menu-icon">
                                                <component
                                                    :is="link.icon"
                                                    class="size-[18px]"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span
                                                    class="flex items-center gap-1 text-sm font-semibold text-white transition-colors group-hover/item:text-gold"
                                                    >{{ link.label }}
                                                    <ArrowRight
                                                        class="size-3.5 -translate-x-1 opacity-0 transition duration-300 group-hover/item:translate-x-0 group-hover/item:opacity-100"
                                                        aria-hidden="true"
                                                /></span>
                                                <span
                                                    class="mt-0.5 block text-xs leading-snug text-white/55"
                                                    >{{
                                                        link.description
                                                    }}</span
                                                >
                                            </span>
                                        </Link>
                                    </div>
                                    <div
                                        class="flex flex-col border-l border-white/[0.07] bg-white/[0.02] p-4"
                                    >
                                        <p
                                            class="mb-2 text-[11px] font-semibold tracking-[0.14em] text-white/45 uppercase"
                                        >
                                            {{ item.quickTitle }}
                                        </p>
                                        <ul class="grid gap-0.5">
                                            <li
                                                v-for="link in item.quick"
                                                :key="link.href"
                                            >
                                                <component
                                                    :is="
                                                        link.href.startsWith(
                                                            '/admin',
                                                        )
                                                            ? 'a'
                                                            : Link
                                                    "
                                                    :href="link.href"
                                                    class="quick-link group/quick"
                                                >
                                                    <span
                                                        class="size-1 shrink-0 rounded-full bg-white/30 transition duration-300 group-hover/quick:scale-150 group-hover/quick:bg-gold"
                                                        aria-hidden="true"
                                                    />
                                                    <span class="truncate">{{
                                                        link.label
                                                    }}</span>
                                                </component>
                                            </li>
                                        </ul>
                                        <Link
                                            v-if="item.viewAll"
                                            :href="item.viewAll.href"
                                            class="group/all mt-auto inline-flex items-center gap-1 pt-3 text-xs font-semibold text-gold"
                                        >
                                            {{ item.viewAll.label }}
                                            <ArrowRight
                                                class="size-3.5 transition-transform duration-300 group-hover/all:translate-x-1"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </Transition>
                    </div>
                </nav>

                <Link
                    :href="lp('/panchangam')"
                    class="group hidden shrink-0 items-center gap-2 rounded-full border border-gold/25 bg-gold/[0.08] px-3 py-1 text-xs text-white/80 transition duration-300 hover:border-gold/60 hover:bg-gold/15 hover:text-white xl:inline-flex"
                >
                    <span class="relative flex size-2">
                        <span
                            class="absolute inline-flex size-full animate-ping rounded-full bg-gold opacity-50"
                        />
                        <span
                            class="relative inline-flex size-2 rounded-full bg-gold"
                        />
                    </span>
                    <span class="font-semibold text-gold">{{
                        t('Today')
                    }}</span>
                    <span class="max-w-56 truncate">{{ todayLabel }}</span>
                    <ArrowRight
                        class="size-3.5 transition-transform group-hover:translate-x-0.5"
                        aria-hidden="true"
                    />
                </Link>
            </div>
        </div>
        <CityLanguageDialog v-model:open="chooserOpen" />
    </header>
</template>

<style scoped>
@reference '../../../css/app.css';

.nav-link {
    @apply relative inline-flex h-9 items-center gap-1 rounded-full px-3 text-[13px] font-medium whitespace-nowrap text-white/75 transition duration-200 hover:bg-white/[0.06] hover:text-white xl:text-sm;
}

/* Gold underline that grows from the centre on hover, while open and for the current section. */
.nav-link::after {
    content: '';
    @apply pointer-events-none absolute inset-x-3 -bottom-[7px] h-0.5 origin-center scale-x-0 rounded-full bg-gradient-to-r from-gold via-vermilion to-gold transition-transform duration-300 ease-out;
}

.nav-link:hover::after,
.nav-link.is-open::after,
.nav-link.is-active::after {
    @apply scale-x-100;
}

.nav-link.is-open,
.nav-link.is-active {
    @apply bg-white/[0.06] text-gold;
}

.icon-btn {
    @apply grid size-10 place-items-center rounded-full text-white/85 transition duration-300 hover:bg-white/10 hover:text-gold;
}

.menu-item {
    @apply flex items-start gap-3 rounded-xl p-3 transition duration-200 hover:bg-white/[0.06] focus-visible:bg-white/[0.06] focus-visible:outline-none;
}

.menu-icon {
    @apply grid size-10 shrink-0 place-items-center rounded-xl bg-gold/10 text-gold ring-1 ring-gold/25 transition duration-300 group-hover/item:scale-110 group-hover/item:bg-gold/20 group-hover/item:shadow-[0_0_24px_-6px_var(--glow-gold)];
}

.quick-link {
    @apply flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm text-white/70 transition duration-200 hover:translate-x-1 hover:bg-white/[0.05] hover:text-gold focus-visible:text-gold focus-visible:outline-none;
}

/* A light sweep across the call to action on hover. */
.cta-shine::before {
    content: '';
    @apply pointer-events-none absolute inset-y-0 -left-1/2 w-1/3 -skew-x-12 bg-white/40 opacity-0 blur-sm;
}

.cta-shine:hover::before {
    animation: header-shine 0.8s ease-out;
}

@keyframes header-shine {
    0% {
        left: -50%;
        opacity: 0;
    }
    30% {
        opacity: 1;
    }
    100% {
        left: 130%;
        opacity: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .cta-shine:hover::before {
        animation: none;
    }

    .quick-link:hover {
        transform: none;
    }
}
</style>
