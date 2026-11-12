<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ShieldAlert } from '@lucide/vue';
import { computed } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import LanguageSwitch from '@/components/partner/LanguageSwitch.vue';
import PartnerConfirmHost from '@/components/partner/PartnerConfirmHost.vue';
import PartnerSidebar from '@/components/partner/PartnerSidebar.vue';
import { usePartner } from '@/components/partner/usePartner';
import { Toaster } from '@/components/ui/sonner';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';

/*
 * Shell for the partner portal (pandits, astrologers, Vastu experts, tour operators): its own sidebar,
 * a compact top bar with today's date and the language switch, and a one-line notice until the profile is live.
 */
const { t, locale } = useTrans();
const { partner } = usePartner();
const { date } = useFormat();

const today = computed(() =>
    date(new Date().toISOString(), {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }),
);
</script>

<template>
    <AppShell variant="sidebar">
        <PartnerSidebar />
        <AppContent
            variant="sidebar"
            class="min-w-0 overflow-x-clip"
            :lang="locale"
        >
            <header
                class="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border/70 bg-background/85 px-4 backdrop-blur md:rounded-t-xl"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <SidebarTrigger class="-ml-1" :aria-label="t('Menu')" />
                    <Link
                        href="/partner"
                        class="truncate text-sm font-semibold md:hidden"
                        >{{ t('Partner portal') }}</Link
                    >
                    <span
                        class="hidden truncate text-sm text-muted-foreground md:inline"
                        >{{ today }}</span
                    >
                </div>
                <LanguageSwitch />
            </header>
            <div
                v-if="partner && !partner.bookable"
                class="mx-4 mt-4 flex items-start gap-3 rounded-xl border border-warning/30 bg-warning/10 px-4 py-3 text-sm md:mx-6"
                role="status"
            >
                <ShieldAlert
                    class="mt-0.5 size-4 shrink-0 text-warning"
                    aria-hidden="true"
                />
                <p>
                    <span class="font-semibold">{{
                        t('Your profile is not live yet')
                    }}</span>
                    ·
                    {{
                        t(
                            'Verification: :status. Prepare everything now; devotees see you once the Temple Astro team verifies your profile.',
                            { status: partner.verification_label },
                        )
                    }}
                </p>
            </div>
            <div class="mx-auto w-full max-w-7xl flex-1 p-4 md:p-6">
                <slot />
            </div>
        </AppContent>
        <PartnerConfirmHost />
        <Toaster rich-colors position="top-right" />
    </AppShell>
</template>
