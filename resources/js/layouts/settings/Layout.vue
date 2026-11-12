<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ShieldCheck, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    { title: 'Profile', href: editProfile(), icon: UserRound },
    { title: 'Security', href: editSecurity(), icon: ShieldCheck },
];

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const roles = computed(() =>
    (user.value?.roles ?? []).map((role) => role.label).join(', '),
);

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
        <AdminPageHeader
            title="My account & security"
            description="Your sign-in details, two-factor authentication and passkeys."
        >
            <template #meta>
                <p v-if="user" class="mt-2 text-xs text-muted-foreground">
                    Signed in as
                    <span class="font-medium text-foreground">{{
                        user.email
                    }}</span>
                    <template v-if="roles"> · {{ roles }}</template>
                </p>
            </template>
        </AdminPageHeader>

        <div class="flex flex-col gap-6 lg:flex-row lg:gap-10">
            <nav
                aria-label="Account settings"
                class="-mx-1 scrollbar-none flex gap-1 overflow-x-auto px-1 lg:w-52 lg:shrink-0 lg:flex-col"
            >
                <Link
                    v-for="item in sidebarNavItems"
                    :key="toUrl(item.href)"
                    :href="item.href"
                    class="inline-flex min-h-11 shrink-0 items-center gap-2.5 rounded-xl px-3 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="
                        isCurrentOrParentUrl(item.href)
                            ? 'bg-primary/15 text-foreground ring-1 ring-primary/30'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                    "
                    :aria-current="
                        isCurrentOrParentUrl(item.href) ? 'page' : undefined
                    "
                >
                    <component
                        :is="item.icon"
                        class="size-4"
                        aria-hidden="true"
                    />
                    {{ item.title }}
                </Link>
            </nav>

            <div class="min-w-0 flex-1">
                <section
                    class="max-w-2xl space-y-8 rounded-2xl border border-border bg-card p-5 sm:p-6"
                >
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
