<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    FlaskConical,
    Inbox,
    KeyRound,
    Mail,
    MessageCircle,
    MessageSquareText,
    RefreshCw,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import FilterTabs from '@/components/account/FilterTabs.vue';
import { applyFilters } from '@/components/account/filters';
import type { FilterTab } from '@/components/account/filters';
import EmptyState from '@/components/site/EmptyState.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard, devInbox } from '@/routes/account';
import type { DevInboxMessage, MessageChannel } from '@/types/engagement';

const props = defineProps<{
    messages: DevInboxMessage[];
    drivers: Record<MessageChannel, string>;
    filters: { channel: MessageChannel | null };
    counts: Record<MessageChannel | 'all', number>;
}>();

const { t } = useTrans();
const { dateTime } = useFormat();

const icons: Record<MessageChannel, Component> = {
    mail: Mail,
    sms: MessageSquareText,
    whatsapp: MessageCircle,
};

const tone: Record<string, string> = {
    sent: 'success',
    queued: 'info',
    retrying: 'action',
    failed: 'danger',
};

const statusLabels: Record<string, string> = {
    sent: t('Sent'),
    queued: t('Queued'),
    retrying: t('Retrying'),
    failed: t('Failed'),
};

const channelTabs = computed<FilterTab<MessageChannel | null>[]>(() => [
    { value: null, label: t('All'), count: props.counts.all },
    { value: 'mail', label: t('Email'), count: props.counts.mail },
    { value: 'sms', label: t('SMS'), count: props.counts.sms },
    { value: 'whatsapp', label: t('WhatsApp'), count: props.counts.whatsapp },
]);

const selectChannel = (channel: MessageChannel | null) =>
    applyFilters(devInbox.url(), { channel });

const refreshing = ref(false);
const refresh = () => {
    refreshing.value = true;
    router.reload({
        only: ['messages', 'counts'],
        onFinish: () => (refreshing.value = false),
    });
};
</script>

<template>
    <Head :title="t('Dev inbox')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :eyebrow="t('Test environment only')"
        :title="t('Dev inbox')"
        :description="
            t(
                'Every message we sent you on any channel, so you can test without a mail server or phone. This page does not exist on the live site.',
            )
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Dev inbox') },
        ]"
    />

    <div
        role="note"
        class="mb-6 flex gap-3 rounded-2xl border border-dashed border-gold/60 bg-gold/10 p-4 text-sm"
    >
        <FlaskConical
            class="mt-0.5 size-5 shrink-0 text-gold"
            aria-hidden="true"
        />
        <div>
            <p class="font-semibold">
                {{ t('Simulated delivery') }}
            </p>
            <p class="mt-0.5 text-muted-foreground">
                {{
                    t(
                        'Email driver: :mail · SMS driver: :sms · WhatsApp driver: :whatsapp. Dummy drivers only store the message here; nothing leaves this computer.',
                        {
                            mail: drivers.mail,
                            sms: drivers.sms,
                            whatsapp: drivers.whatsapp,
                        },
                    )
                }}
            </p>
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <FilterTabs
            :items="channelTabs"
            :model-value="filters.channel"
            :label="t('Channel')"
            @select="selectChannel"
        />
        <Button
            variant="outline"
            class="h-10 rounded-xl"
            :disabled="refreshing"
            @click="refresh"
        >
            <RefreshCw
                class="size-4"
                :class="refreshing ? 'animate-spin' : ''"
                aria-hidden="true"
            />
            {{ t('Refresh') }}
        </Button>
    </div>

    <ul v-if="messages.length" class="grid grid-cols-[minmax(0,1fr)] gap-3">
        <li
            v-for="message in messages"
            :key="message.id"
            class="rounded-2xl border border-border bg-card"
        >
            <details class="group">
                <summary
                    class="flex cursor-pointer list-none flex-wrap items-start gap-3 p-4 sm:p-5"
                >
                    <component
                        :is="icons[message.channel] ?? Mail"
                        class="mt-0.5 size-5 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold">{{
                                message.subject ?? message.template_label
                            }}</span>
                            <KeyRound
                                v-if="message.is_sensitive"
                                class="size-4 text-gold"
                                :aria-label="t('Contains a one-time code')"
                            />
                        </span>
                        <span
                            class="mt-0.5 block text-xs text-muted-foreground"
                        >
                            {{ message.channel_label }} ·
                            {{ message.destination }} ·
                            {{ dateTime(message.created_at) }}
                        </span>
                    </span>
                    <StatusBadge
                        :label="statusLabels[message.status] ?? message.status"
                        :tone="tone[message.status] ?? 'info'"
                        :dot="false"
                    />
                </summary>
                <pre
                    class="mx-4 mb-4 overflow-x-auto rounded-xl bg-muted/60 p-3 font-sans text-sm leading-relaxed whitespace-pre-wrap sm:mx-5 sm:mb-5"
                    >{{ message.body ?? '—' }}</pre>
            </details>
        </li>
    </ul>

    <EmptyState
        v-else-if="filters.channel"
        :icon="Inbox"
        :title="t('No messages on this channel yet')"
    />
    <EmptyState
        v-else
        :icon="Inbox"
        :title="t('No messages yet')"
        :description="
            t(
                'Sign-in codes, booking notices and reminders you receive will appear here.',
            )
        "
    />
</template>
