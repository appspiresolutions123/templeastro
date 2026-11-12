<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CalendarSync, Copy, RefreshCw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { destroy, regenerate } from '@/routes/account/calendar-feed';
import type { CalendarFeedState } from '@/types/engagement';
import { confirmAction } from './confirm';

defineProps<{ feed: CalendarFeedState }>();

const page = usePage();
const { t } = useTrans();
const { date } = useFormat();

const busy = ref(false);
const copied = ref(false);
const freshUrl = ref<string | null>(null);

const flashedUrl = computed(
    () =>
        (page.flash as Record<string, unknown> | undefined)?.calendarFeedUrl as
            | string
            | undefined,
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

const create = () => {
    busy.value = true;
    router.post(
        regenerate.url(),
        {},
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const turnOff = async () => {
    const confirmed = await confirmAction({
        title: t('Turn off your calendar link?'),
        description: t('Calendar apps using it will stop updating.'),
        confirmLabel: t('Turn off'),
    });

    if (!confirmed) {
        return;
    }

    busy.value = true;
    freshUrl.value = null;
    router.delete(destroy.url(), {
        preserveScroll: true,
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
    <section
        id="calendar"
        aria-labelledby="calendar-heading"
        class="scroll-mt-28 rounded-2xl border border-border bg-card p-5 sm:p-6"
    >
        <div class="flex gap-3">
            <CalendarSync
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <h2 id="calendar-heading" class="text-base font-semibold">
                    {{ t('Calendar subscription') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'A private link that shows your confirmed bookings and family dates in Google Calendar, Apple Calendar or Outlook. Bookings show the service, time and city or online mode only; family dates show only the name you gave them — never request or birth details.',
                        )
                    }}
                </p>

                <div v-if="freshUrl" class="mt-4 grid gap-2">
                    <label
                        for="calendar-feed-url"
                        class="text-sm font-medium"
                        >{{ t('Your private calendar link') }}</label
                    >
                    <div class="flex gap-2">
                        <Input
                            id="calendar-feed-url"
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
                            class="h-9 shrink-0 rounded-xl"
                            @click="copy"
                        >
                            <Copy class="size-4" aria-hidden="true" />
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
                </div>

                <p
                    v-else-if="feed.enabled"
                    class="mt-3 text-xs text-muted-foreground"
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

                <div class="mt-4 flex flex-wrap gap-2">
                    <Button
                        type="button"
                        :variant="feed.enabled ? 'outline' : 'default'"
                        class="h-11 rounded-xl"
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
                        class="h-11 rounded-xl text-vermilion"
                        :disabled="busy"
                        @click="turnOff"
                    >
                        {{ t('Turn off link') }}
                    </Button>
                </div>
                <p
                    v-if="feed.enabled"
                    class="mt-2 text-xs text-muted-foreground"
                >
                    {{
                        t(
                            'Creating a new link stops the old one working straight away.',
                        )
                    }}
                </p>
            </div>
        </div>
    </section>
</template>
