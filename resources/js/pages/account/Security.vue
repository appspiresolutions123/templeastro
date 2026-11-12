<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    History,
    KeyRound,
    LaptopMinimal,
    LogOut,
    Mail,
    MonitorSmartphone,
    ShieldCheck,
    Smartphone,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import { confirmAction } from '@/components/account/confirm';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard, privacy, profile } from '@/routes/account';
import { sessions as revokeOthers } from '@/routes/account/privacy';
import { destroy as signOutDevice } from '@/routes/account/security/sessions';
import type { AccountSession } from '@/types/account';

const props = defineProps<{
    sessionsAvailable: boolean;
    sessions: AccountSession[];
    signIns: { id: number; at: string | null; ip: string | null }[];
    email: string;
    lifetimeMinutes: number;
}>();

const { t } = useTrans();
const { dateTime, relative } = useFormat();

const others = computed(() => props.sessions.filter((s) => !s.current));

const isPhone = (device: string) =>
    /iPhone|Android|iPad/.test(device) ? Smartphone : LaptopMinimal;

const busy = ref<string | null>(null);

const signOutOne = async (session: AccountSession) => {
    const ok = await confirmAction({
        title: t('Sign out this device?'),
        description: t(
            ':device will need a new email code to use your account again.',
            { device: session.device },
        ),
        confirmLabel: t('Sign out device'),
    });

    if (!ok) {
        return;
    }

    busy.value = session.id;
    router.delete(signOutDevice.url({ session: session.id }), {
        preserveScroll: true,
        onFinish: () => (busy.value = null),
    });
};

const signOutOthers = async () => {
    const ok = await confirmAction({
        title: t('Sign out of all other devices?'),
        description: t(
            'You stay signed in here. Every other phone or computer will need a new email code.',
        ),
        confirmLabel: t('Sign out others'),
    });

    if (!ok) {
        return;
    }

    busy.value = 'others';
    router.post(
        revokeOthers.url(),
        {},
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
};
</script>

<template>
    <Head :title="t('Sign-in & security')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Sign-in & security')"
        :description="
            t(
                'See where your account is signed in and when you signed in recently. If something looks unfamiliar, sign that device out.',
            )
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Sign-in & security') },
        ]"
    />

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <!-- Devices -->
            <section
                aria-labelledby="devices-heading"
                class="rounded-2xl border border-border bg-card p-5 sm:p-6"
            >
                <div
                    class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex items-center gap-2">
                        <MonitorSmartphone
                            class="size-5 text-primary"
                            aria-hidden="true"
                        />
                        <h2 id="devices-heading" class="font-semibold">
                            {{ t('Where you are signed in') }}
                        </h2>
                    </div>
                    <Button
                        v-if="others.length"
                        variant="outline"
                        class="h-10 rounded-xl border-vermilion/30 text-vermilion hover:bg-vermilion/8"
                        :disabled="busy !== null"
                        @click="signOutOthers"
                    >
                        <LogOut class="size-4" aria-hidden="true" />
                        {{ t('Sign out all other devices') }}
                    </Button>
                </div>

                <ul v-if="sessions.length" class="divide-y divide-border">
                    <li
                        v-for="session in sessions"
                        :key="session.id"
                        class="flex flex-wrap items-center gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl bg-muted/70"
                            aria-hidden="true"
                        >
                            <component
                                :is="isPhone(session.device)"
                                class="size-5 text-gold"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p
                                class="flex flex-wrap items-center gap-2 font-medium"
                            >
                                {{ session.device }}
                                <span
                                    v-if="session.current"
                                    class="rounded-full bg-success/12 px-2 text-[11px] leading-5 font-semibold text-success ring-1 ring-success/30"
                                    >{{ t('This device') }}</span
                                >
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="session.current">{{
                                    t('Active now')
                                }}</template>
                                <template v-else>{{
                                    t('Last active :when', {
                                        when: relative(session.last_active),
                                    })
                                }}</template>
                                <template v-if="session.ip">
                                    ·
                                    {{
                                        t('Network :ip', { ip: session.ip })
                                    }}</template
                                >
                            </p>
                        </div>
                        <Button
                            v-if="!session.current"
                            variant="ghost"
                            class="h-10 rounded-xl text-vermilion hover:bg-vermilion/8 hover:text-vermilion"
                            :disabled="busy !== null"
                            @click="signOutOne(session)"
                        >
                            {{ t('Sign out') }}
                        </Button>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{
                        sessionsAvailable
                            ? t('Only this device is signed in.')
                            : t(
                                  'Device details are not available on this server. You can still sign out of every other device from Privacy & data.',
                              )
                    }}
                </p>
                <p
                    v-if="sessions.length && !others.length"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    {{
                        t('Only this device is signed in. Nothing else to do.')
                    }}
                </p>
                <p class="mt-4 text-xs text-muted-foreground">
                    {{
                        t(
                            'For your safety, a device is signed out automatically after :hours hours without activity.',
                            {
                                hours: Math.max(
                                    1,
                                    Math.round(lifetimeMinutes / 60),
                                ),
                            },
                        )
                    }}
                </p>
            </section>

            <!-- Recent sign-ins -->
            <section
                aria-labelledby="signins-heading"
                class="rounded-2xl border border-border bg-card p-5 sm:p-6"
            >
                <div class="mb-4 flex items-center gap-2">
                    <History class="size-5 text-primary" aria-hidden="true" />
                    <h2 id="signins-heading" class="font-semibold">
                        {{ t('Recent sign-ins') }}
                    </h2>
                </div>
                <ol v-if="signIns.length" class="space-y-2.5">
                    <li
                        v-for="signIn in signIns"
                        :key="signIn.id"
                        class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-sm"
                    >
                        <KeyRound
                            class="size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        <span class="font-medium">{{
                            dateTime(signIn.at)
                        }}</span>
                        <span class="text-muted-foreground">
                            {{ t('Email code') }}
                            <template v-if="signIn.ip">
                                ·
                                {{
                                    t('Network :ip', { ip: signIn.ip })
                                }}</template
                            >
                        </span>
                    </li>
                </ol>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('No sign-ins recorded yet.') }}
                </p>
            </section>
        </div>

        <aside class="space-y-6">
            <section
                aria-labelledby="how-heading"
                class="rounded-2xl border border-border bg-card p-5"
            >
                <div class="mb-3 flex items-center gap-2">
                    <ShieldCheck
                        class="size-5 text-success"
                        aria-hidden="true"
                    />
                    <h2 id="how-heading" class="font-semibold">
                        {{ t('How you sign in') }}
                    </h2>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'There is no password to remember or steal. Each time, we email a one-time code to :email.',
                            { email },
                        )
                    }}
                </p>
                <Link
                    :href="profile.url()"
                    class="mt-3 inline-flex min-h-10 items-center gap-2 text-sm font-medium text-foreground underline-offset-4 hover:underline"
                >
                    <Mail class="size-4 text-primary" aria-hidden="true" />
                    {{ t('Change sign-in email') }}
                </Link>
            </section>

            <InfoCallout :title="t('Something looks wrong?')">
                {{
                    t(
                        'Sign out the device, then change your sign-in email if you think someone else can read it. Our team never asks for your code.',
                    )
                }}
                <Link :href="privacy.url()" class="mt-2 block underline">{{
                    t('Privacy & data')
                }}</Link>
            </InfoCallout>
        </aside>
    </div>
</template>
