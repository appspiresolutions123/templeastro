import { usePage } from '@inertiajs/vue3';
import {
    BadgeIndianRupee,
    BusFront,
    ChartColumn,
    CalendarClock,
    ClipboardCheck,
    FileStack,
    Gauge,
    GitPullRequestArrow,
    Globe,
    History,
    Image,
    Inbox,
    KeyRound,
    Languages,
    LayoutTemplate,
    LifeBuoy,
    Mail,
    MapPin,
    MessageSquareHeart,
    Plus,
    Receipt,
    Route,
    ScrollText,
    Settings,
    ShieldCheck,
    ShieldHalf,
    Sparkles,
    SunMoon,
    Tags,
    Ticket,
    Upload,
    UserCog,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';

/** Sidebar count keys returned by GET /admin/console/counts. */
export type NavCountKey =
    | 'bookings'
    | 'refunds'
    | 'support'
    | 'partner_changes'
    | 'review_queue'
    | 'review_moderation'
    | 'privacy';

export type NavItem = {
    title: string;
    href: string;
    icon: Component;
    /** Visible when this returns true for the viewer's permissions. */
    visible: (can: (permission: string) => boolean) => boolean;
    count?: NavCountKey;
    /** Extra words the quick search matches. */
    keywords?: string;
};

export type NavGroup = { key: string; label: string; items: NavItem[] };

const any =
    (...permissions: string[]) =>
    (can: (permission: string) => boolean) =>
        permissions.some((permission) => can(permission));

/**
 * Console navigation grouped by job. Links are only shown when the viewer holds a
 * permission the route itself requires; the server re-checks every request.
 */
export const navGroups: NavGroup[] = [
    {
        key: 'overview',
        label: '',
        items: [
            {
                title: 'Dashboard',
                href: '/admin',
                icon: Gauge,
                visible: () => true,
                keywords: 'home overview queues today',
            },
            {
                title: 'Reports',
                href: '/admin/reports',
                icon: ChartColumn,
                visible: any('reports.view'),
                keywords:
                    'analytics charts funnel revenue conversion sla time to offer seats',
            },
        ],
    },
    {
        key: 'operations',
        label: 'Operations',
        items: [
            {
                title: 'Bookings',
                href: '/admin/bookings',
                icon: Ticket,
                visible: any('bookings.view'),
                count: 'bookings',
                keywords:
                    'requests queue offers appointments pooja astrology vastu',
            },
            {
                title: 'Availability',
                href: '/admin/availability',
                icon: CalendarClock,
                visible: any('availability.manage'),
                keywords: 'slots calendar blackouts schedule',
            },
            {
                title: 'Services',
                href: '/admin/services',
                icon: Sparkles,
                visible: any('services.manage'),
                keywords: 'catalogue pooja astrology vastu pricing',
            },
            {
                title: 'Message outbox',
                href: '/admin/outbox',
                icon: Inbox,
                visible: any('messages.view'),
                keywords: 'email sms whatsapp notifications',
            },
        ],
    },
    {
        key: 'finance',
        label: 'Finance & support',
        items: [
            {
                title: 'Payments',
                href: '/admin/payments',
                icon: BadgeIndianRupee,
                visible: any('payments.view'),
                keywords: 'ledger reconciliation gateway',
            },
            {
                title: 'Refunds',
                href: '/admin/refunds',
                icon: Receipt,
                visible: any('payments.view', 'refunds.request'),
                count: 'refunds',
                keywords: 'approvals money back',
            },
            {
                title: 'Support cases',
                href: '/admin/support',
                icon: LifeBuoy,
                visible: any('support.manage'),
                count: 'support',
                keywords: 'tickets help devotee issues',
            },
            {
                title: 'Users',
                href: '/admin/users',
                icon: UserCog,
                visible: any('users.view'),
                count: 'privacy',
                keywords: 'accounts devotees staff privacy deletion export',
            },
            {
                title: 'Review moderation',
                href: '/admin/reviews-moderation',
                icon: MessageSquareHeart,
                visible: any('reviews.moderate'),
                count: 'review_moderation',
                keywords: 'ratings feedback testimonials',
            },
        ],
    },
    {
        key: 'partners',
        label: 'Partners',
        items: [
            {
                title: 'Providers',
                href: '/admin/providers',
                icon: Users,
                visible: any('providers.manage'),
                keywords:
                    'priests astrologers vastu experts partners verification',
            },
            {
                title: 'Partner changes',
                href: '/admin/partner-changes',
                icon: GitPullRequestArrow,
                visible: any('partners.review'),
                count: 'partner_changes',
                keywords: 'proposals approvals submissions',
            },
        ],
    },
    {
        key: 'pilgrimage',
        label: 'Pilgrimage',
        items: [
            {
                title: 'Trips',
                href: '/admin/trips',
                icon: Route,
                visible: any('pilgrimage.trips'),
                keywords: 'yatra travel bookings',
            },
            {
                title: 'Packages',
                href: '/admin/pilgrimages',
                icon: BusFront,
                visible: any('pilgrimage.manage'),
                keywords: 'yatra tours departures',
            },
            {
                title: 'Operators',
                href: '/admin/pilgrimages/operators',
                icon: ShieldHalf,
                visible: any('pilgrimage.manage'),
                keywords: 'travel operators verification licence',
            },
        ],
    },
    {
        key: 'content',
        label: 'Content',
        items: [
            {
                title: 'Homepage',
                href: '/admin/homepage',
                icon: LayoutTemplate,
                visible: any('content.edit'),
                keywords: 'hero banners featured',
            },
            {
                title: 'Content & pages',
                href: '/admin/content',
                icon: FileStack,
                visible: any(
                    'content.edit',
                    'content.temples',
                    'content.festivals',
                    'content.library',
                ),
                keywords:
                    'temples festivals articles library help policy pages',
            },
            {
                title: 'Panchangam',
                href: '/admin/panchangam',
                icon: SunMoon,
                visible: any(
                    'content.edit',
                    'content.panchangam',
                    'content.review',
                ),
                keywords: 'tithi nakshatra daily almanac',
            },
            {
                title: 'Review queue',
                href: '/admin/reviews',
                icon: ClipboardCheck,
                visible: any('content.review'),
                count: 'review_queue',
                keywords: 'editorial approvals publish',
            },
            {
                title: 'Categories',
                href: '/admin/categories',
                icon: Tags,
                visible: any('services.manage', 'content.edit'),
                keywords: 'service categories library taxonomy',
            },
            {
                title: 'Media',
                href: '/admin/media',
                icon: Image,
                visible: any('media.manage'),
                keywords: 'images photos uploads',
            },
            {
                title: 'Imports',
                href: '/admin/imports',
                icon: Upload,
                visible: any('imports.manage'),
                keywords: 'csv bulk upload panchangam festivals',
            },
        ],
    },
    {
        key: 'settings',
        label: 'Settings',
        items: [
            {
                title: 'Access & roles',
                href: '/admin/access',
                icon: KeyRound,
                visible: any('access.manage'),
                keywords: 'staff permissions roles grants',
            },
            {
                title: 'Audit log',
                href: '/admin/audit',
                icon: History,
                visible: any('audit.view'),
                keywords: 'history events trail',
            },
            {
                title: 'Settings',
                href: '/admin/settings',
                icon: Settings,
                visible: any('settings.manage'),
                keywords: 'configuration flags',
            },
        ],
    },
];

/** Extra destinations offered only in the quick search. */
export const quickActions: NavItem[] = [
    {
        title: 'New provider',
        href: '/admin/providers/create',
        icon: Plus,
        visible: any('providers.manage'),
        keywords: 'add create priest astrologer',
    },
    {
        title: 'New service',
        href: '/admin/services/create',
        icon: Plus,
        visible: any('services.manage'),
        keywords: 'add create pooja',
    },
    {
        title: 'New pilgrimage package',
        href: '/admin/pilgrimages/create',
        icon: Plus,
        visible: any('pilgrimage.manage'),
        keywords: 'add create yatra tour',
    },
    {
        title: 'Locations',
        href: '/admin/settings/locations',
        icon: MapPin,
        visible: any('settings.manage'),
        keywords: 'cities settings',
    },
    {
        title: 'Languages & locales',
        href: '/admin/settings/locales',
        icon: Languages,
        visible: any('settings.manage'),
        keywords: 'translations settings',
    },
    {
        title: 'Policies',
        href: '/admin/settings/policies',
        icon: ScrollText,
        visible: any('settings.manage'),
        keywords: 'cancellation refund terms settings',
    },
    {
        title: 'Message templates',
        href: '/admin/settings/templates',
        icon: Mail,
        visible: any('settings.manage'),
        keywords: 'email sms whatsapp settings',
    },
    {
        title: 'My account security',
        href: '/settings/security',
        icon: ShieldCheck,
        visible: () => true,
        keywords: 'password two factor 2fa',
    },
    {
        title: 'View public site',
        href: '/',
        icon: Globe,
        visible: () => true,
        keywords: 'website home',
    },
];

/** Navigation filtered for the signed-in staff member. */
export function useAdminNav() {
    const page = usePage();
    const permissions = computed(
        () => new Set(page.props.auth?.user?.permissions ?? []),
    );
    const can = (permission: string) => permissions.value.has(permission);

    const groups = computed(() =>
        navGroups
            .map((group) => ({
                ...group,
                items: group.items.filter((item) => item.visible(can)),
            }))
            .filter((group) => group.items.length),
    );

    const actions = computed(() =>
        quickActions.filter((item) => item.visible(can)),
    );

    /** Longest matching nav href wins, so /admin/pilgrimages/operators doesn't light up Packages. */
    const activeHref = computed(() => {
        const path = page.url.split('?')[0].split('#')[0];
        const hrefs = groups.value
            .flatMap((group) => group.items.map((item) => item.href))
            .filter((href) =>
                href === '/admin'
                    ? path === '/admin'
                    : path === href || path.startsWith(`${href}/`),
            )
            .sort((a, b) => b.length - a.length);

        return hrefs[0] ?? null;
    });

    return { groups, actions, activeHref, can };
}
