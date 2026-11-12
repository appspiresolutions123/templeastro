<script setup lang="ts">
/*
 * The partner's private calendar subscription link (Google Calendar, Apple Calendar, Outlook).
 * The full link is shown only once, right after it is created; only a hash is stored.
 */
import { router, usePage } from '@inertiajs/vue3';
import { CalendarSync, Check, Copy, RefreshCw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    destroyFeed,
    regenerateFeed,
} from '@/actions/App/Http/Controllers/Partner/CalendarController';
import Panel from '@/components/admin/ops/Panel.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';

defineProps<{
    feed: {
        enabled: boolean;
        created_at: string | null;
        last_accessed_at: string | null;
    };
}>();

const page = usePage();
const { t } = useTrans();
const { date } = useFormat();
const confirm = useConfirm();

const busy = ref(false);
const copied = ref(false);
const freshUrl = ref<string | null>(null);

const flashedUrl = computed(
    () =>
        (page.flash as Record<string, unknown> | undefined)
            ?.partnerCalendarFeedUrl as string | undefined,
);

watch(
    flashedUrl,
    (value) => {
        if (value) {
            freshUrl.value = value;
            copied.value = false;
        }
    },
    { immediate: true },
);

const create = () =>
    router.post(
        regenerateFeed.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );

const turnOff = async () => {
    if (
        !(await confirm({
            title: t('Turn off your calendar link?'),
            description: t('Calendar apps using it will stop updating.'),
            confirmLabel: t('Turn off'),
        }))
    ) {
        return;
    }

    freshUrl.value = null;
    router.delete(destroyFeed.url(), {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
    });
};

const copy = async () => {
    if (!freshUrl.value) {
        return;
    }

    try {
        await navigator.clipboard.writeText(freshUrl.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
};
</script>

<template>
    <Panel
        id="calendar-feed"
        :title="t('Add your bookings to your phone calendar')"
        :description="
            t(
                'A private link for Google Calendar, Apple Calendar or Outlook. It shows your confirmed bookings with the service, time, reference and city or online mode only — never devotee names, phone numbers or addresses.',
            )
        "
    >
        <div class="flex gap-3">
            <CalendarSync
                class="mt-0.5 hidden size-5 shrink-0 text-primary sm:block"
                aria-hidden="true"
            />
            <div class="grid min-w-0 flex-1 gap-3">
                <div v-if="freshUrl" class="grid gap-2">
                    <label
                        for="partner-calendar-feed-url"
                        class="text-sm font-medium"
                        >{{ t('Your private calendar link') }}</label
                    >
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <Input
                            id="partner-calendar-feed-url"
                            :model-value="freshUrl"
                            readonly
                            class="font-mono text-xs"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />
                        <Button
                            type="button"
                            variant="outline"
                            class="shrink-0"
                            @click="copy"
                        >
                            <Check
                                v-if="copied"
                                class="size-4 text-success"
                                aria-hidden="true"
                            />
                            <Copy v-else class="size-4" aria-hidden="true" />
                            {{ copied ? t('Copied') : t('Copy') }}
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground" role="note">
                        {{
                            t(
                                'Copy it now: for your security we show this link only once. Anyone with the link can see your booking times, so keep it private.',
                            )
                        }}
                    </p>
                    <ol
                        class="grid list-decimal gap-1 pl-5 text-xs text-muted-foreground"
                    >
                        <li>
                            {{
                                t(
                                    'Google Calendar: Other calendars → + → From URL, then paste the link.',
                                )
                            }}
                        </li>
                        <li>
                            {{
                                t(
                                    'iPhone: Settings → Calendar → Accounts → Add subscribed calendar, then paste the link.',
                                )
                            }}
                        </li>
                    </ol>
                </div>

                <p
                    v-else-if="feed.enabled"
                    class="text-xs text-muted-foreground"
                >
                    {{
                        t('Link created :date', {
                            date: feed.created_at ? date(feed.created_at) : '—',
                        })
                    }}
                    <template v-if="feed.last_accessed_at">
                        ·
                        {{
                            t('Last used by a calendar app :date', {
                                date: date(feed.last_accessed_at),
                            })
                        }}</template
                    >
                </p>

                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        :variant="feed.enabled ? 'outline' : 'default'"
                        :disabled="busy"
                        @click="create"
                    >
                        <Spinner v-if="busy" />
                        <RefreshCw
                            v-else-if="feed.enabled"
                            class="size-4"
                            aria-hidden="true"
                        />
                        {{
                            feed.enabled
                                ? t('Create a new link')
                                : t('Create my calendar link')
                        }}
                    </Button>
                    <Button
                        v-if="feed.enabled"
                        type="button"
                        variant="ghost"
                        class="text-vermilion"
                        :disabled="busy"
                        @click="turnOff"
                    >
                        {{ t('Turn off link') }}
                    </Button>
                </div>
                <p v-if="feed.enabled" class="text-xs text-muted-foreground">
                    {{
                        t(
                            'Creating a new link stops the old one working straight away.',
                        )
                    }}
                </p>
            </div>
        </div>
    </Panel>
</template>
