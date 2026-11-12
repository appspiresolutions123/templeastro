<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { BellRing, CalendarHeart, Heart, MoonStar, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ToggleSwitch from '@/components/account/ToggleSwitch.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    consent as consentRoute,
    destroy,
    update,
} from '@/routes/account/reminders';
import type { ReminderConsent, ReminderItem } from '@/types/engagement';
import { confirmAction } from './confirm';

const props = defineProps<{
    reminders: ReminderItem[];
    consent: ReminderConsent;
}>();

const { t, locale } = useTrans();
const { date } = useFormat();

const consentChecked = ref(props.consent.granted);
const busy = ref<number | 'consent' | null>(null);

const saveConsent = () => {
    busy.value = 'consent';
    router.post(
        consentRoute.url(),
        { granted: consentChecked.value },
        {
            preserveScroll: true,
            onFinish: () => (busy.value = null),
            onError: () => (consentChecked.value = props.consent.granted),
        },
    );
};

const setActive = (reminder: ReminderItem, active: boolean) => {
    busy.value = reminder.id;
    router.patch(
        update.url({ reminder: reminder.id }),
        { active },
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
};

const remove = async (reminder: ReminderItem) => {
    const confirmed = await confirmAction({
        title: t('Delete this reminder?'),
        confirmLabel: t('Delete reminder'),
    });

    if (!confirmed) {
        return;
    }

    busy.value = reminder.id;
    router.delete(destroy.url({ reminder: reminder.id }), {
        preserveScroll: true,
        onFinish: () => (busy.value = null),
    });
};
</script>

<template>
    <section
        id="reminders"
        aria-labelledby="reminders-heading"
        class="scroll-mt-28 rounded-2xl border border-border bg-card"
    >
        <div class="flex gap-3 p-5 sm:p-6">
            <BellRing
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <h2 id="reminders-heading" class="text-base font-semibold">
                    {{ t('Reminders (optional)') }}
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        t(
                            'Festival reminders, family date reminders and daily Panchangam summaries you set up from festival, family and Panchangam pages. Booking reminders are sent separately as service notices.',
                        )
                    }}
                </p>

                <label class="mt-4 flex items-start gap-2 text-sm">
                    <input
                        v-model="consentChecked"
                        type="checkbox"
                        class="mt-0.5 size-4 rounded border-input accent-primary"
                        :disabled="busy === 'consent'"
                        @change="saveConsent"
                    />
                    <span>
                        {{
                            t(
                                'I agree to receive the reminder emails I set up. Unticking this pauses all of them.',
                            )
                        }}
                        <span
                            v-if="consent.updated_at"
                            class="block text-xs text-muted-foreground"
                            >{{
                                t('Last changed :date', {
                                    date: date(consent.updated_at),
                                })
                            }}</span
                        >
                    </span>
                </label>
            </div>
        </div>

        <ul
            v-if="reminders.length"
            class="divide-y divide-border border-t border-border"
        >
            <li
                v-for="reminder in reminders"
                :key="reminder.id"
                class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <CalendarHeart
                        v-if="reminder.kind === 'festival'"
                        class="mt-0.5 size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    <Heart
                        v-else-if="reminder.kind === 'family_date'"
                        class="mt-0.5 size-4 shrink-0 text-vermilion"
                        aria-hidden="true"
                    />
                    <MoonStar
                        v-else
                        class="mt-0.5 size-4 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <p class="font-medium">{{ reminder.title }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                reminder.kind === 'panchangam'
                                    ? t('Every morning')
                                    : reminder.lead_label
                            }}
                            <template v-if="reminder.last_sent_on">
                                ·
                                {{
                                    t('Last sent :date', {
                                        date: date(reminder.last_sent_on),
                                    })
                                }}</template
                            >
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <StatusBadge
                        :tone="reminder.active ? 'success' : 'muted'"
                        :label="reminder.active ? t('On') : t('Paused')"
                    />
                    <ToggleSwitch
                        :id="`reminder-${reminder.id}`"
                        :model-value="reminder.active"
                        :disabled="busy === reminder.id"
                        :aria-label="
                            reminder.active
                                ? t('Pause :name', { name: reminder.title })
                                : t('Resume :name', { name: reminder.title })
                        "
                        @update:model-value="setActive(reminder, $event)"
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-10 rounded-xl text-vermilion"
                        :disabled="busy === reminder.id"
                        :aria-label="
                            t('Delete :name', { name: reminder.title })
                        "
                        @click="remove(reminder)"
                    >
                        <Trash2 class="size-4" aria-hidden="true" />
                    </Button>
                </div>
            </li>
        </ul>
        <p
            v-else
            class="border-t border-border px-5 py-4 text-sm text-muted-foreground sm:px-6"
        >
            {{ t('You have no reminders yet.') }}
            <a
                :href="localePath(locale, '/festivals')"
                class="text-info underline"
                >{{ t('Browse festivals') }}</a
            >
            ·
            <a
                :href="localePath(locale, '/panchangam')"
                class="text-info underline"
                >{{ t('Open Panchangam') }}</a
            >
        </p>
    </section>
</template>
