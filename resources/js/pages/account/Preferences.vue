<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { BellRing, Languages, MapPin, Megaphone } from '@lucide/vue';
import { computed } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import CalendarFeedPanel from '@/components/account/CalendarFeedPanel.vue';
import FieldError from '@/components/account/FieldError.vue';
import MessageChannelsPanel from '@/components/account/MessageChannelsPanel.vue';
import NativeSelect from '@/components/account/NativeSelect.vue';
import RemindersPanel from '@/components/account/RemindersPanel.vue';
import ToggleSwitch from '@/components/account/ToggleSwitch.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard } from '@/routes/account';
import { update } from '@/routes/account/preferences';
import type { CitySummary, LocaleOption } from '@/types/domain';
import type {
    CalendarFeedState,
    MessagingState,
    ReminderConsent,
    ReminderItem,
} from '@/types/engagement';

const props = defineProps<{
    preferences: {
        preferred_locale: string;
        city_id: number | null;
        service_notices: boolean;
        marketing_opt_in: boolean;
    };
    hasActiveBookings: boolean;
    marketingUpdatedAt: string | null;
    messaging: MessagingState;
    reminders: ReminderItem[];
    reminderConsent: ReminderConsent;
    calendarFeed: CalendarFeedState;
}>();

const { t } = useTrans();
const { date } = useFormat();
const page = usePage();

const cities = computed(() => page.props.cities as CitySummary[]);
const locales = computed(() => page.props.locales as LocaleOption[]);

const form = useForm({ ...props.preferences });

const save = () => form.put(update.url(), { preserveScroll: true });
</script>

<template>
    <Head :title="t('Preferences')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Preferences')"
        :description="
            t(
                'Language, city and which messages you receive. Optional choices are always separate from essential notices.',
            )
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Preferences') },
        ]"
    />

    <form class="space-y-6" novalidate @submit.prevent="save">
        <section
            class="grid gap-5 rounded-2xl border border-border bg-card p-5 sm:grid-cols-2 sm:p-6"
        >
            <div>
                <Label for="locale" class="mb-1.5 flex items-center gap-2"
                    ><Languages class="size-4 text-gold" aria-hidden="true" />
                    {{ t('Language for the website and messages') }}</Label
                >
                <NativeSelect
                    id="locale"
                    v-model="form.preferred_locale"
                    aria-describedby="locale-help"
                >
                    <option
                        v-for="option in locales"
                        :key="option.code"
                        :value="option.code"
                        :lang="option.code"
                    >
                        {{ option.native }} ({{ option.label }})
                    </option>
                </NativeSelect>
                <p id="locale-help" class="mt-1 text-xs text-muted-foreground">
                    {{
                        t(
                            'The language of this website and of the emails, SMS and WhatsApp messages we send you. Appointment times always stay in IST.',
                        )
                    }}
                </p>
                <FieldError
                    id="locale-error"
                    :message="form.errors.preferred_locale"
                />
            </div>
            <div>
                <Label for="city" class="mb-1.5 flex items-center gap-2"
                    ><MapPin class="size-4 text-gold" aria-hidden="true" />
                    {{ t('City') }}</Label
                >
                <NativeSelect
                    id="city"
                    v-model="form.city_id"
                    aria-describedby="city-help"
                >
                    <option :value="null">{{ t('Not set') }}</option>
                    <option
                        v-for="city in cities"
                        :key="city.id"
                        :value="city.id"
                    >
                        {{ city.name }}, {{ city.state }}
                    </option>
                </NativeSelect>
                <p id="city-help" class="mt-1 text-xs text-muted-foreground">
                    {{
                        t(
                            'Used for service availability and Panchangam timings.',
                        )
                    }}
                </p>
                <FieldError id="city-error" :message="form.errors.city_id" />
            </div>
        </section>

        <section
            class="divide-y divide-border rounded-2xl border border-border bg-card"
        >
            <div class="flex items-start justify-between gap-4 p-5 sm:p-6">
                <div class="flex gap-3">
                    <BellRing
                        class="mt-0.5 size-5 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <div>
                        <Label
                            for="service_notices"
                            class="text-base font-semibold"
                            >{{ t('Service reminders') }}</Label
                        >
                        <p
                            id="service-notices-help"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{
                                t(
                                    'Helpful reminders such as preparation tips before your appointment.',
                                )
                            }}
                        </p>
                        <p class="mt-2 text-xs text-muted-foreground">
                            {{
                                t(
                                    'Essential notices — offers, payment confirmations, changes and cancellations — are always sent for active bookings, whatever you choose here.',
                                )
                            }}
                            <template v-if="hasActiveBookings">
                                {{
                                    t('You have active bookings right now.')
                                }}</template
                            >
                        </p>
                    </div>
                </div>
                <ToggleSwitch
                    id="service_notices"
                    v-model="form.service_notices"
                    described-by="service-notices-help"
                />
            </div>
            <div class="flex items-start justify-between gap-4 p-5 sm:p-6">
                <div class="flex gap-3">
                    <Megaphone
                        class="mt-0.5 size-5 shrink-0 text-gold"
                        aria-hidden="true"
                    />
                    <div>
                        <Label
                            for="marketing_opt_in"
                            class="text-base font-semibold"
                            >{{
                                t('Festival guides and offers (optional)')
                            }}</Label
                        >
                        <p
                            id="marketing-help"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{
                                t(
                                    'Occasional emails about festivals and new services. Off unless you turn it on, and you can stop any time.',
                                )
                            }}
                        </p>
                        <p
                            v-if="marketingUpdatedAt"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            {{
                                t('Last changed :date', {
                                    date: date(marketingUpdatedAt),
                                })
                            }}
                        </p>
                    </div>
                </div>
                <ToggleSwitch
                    id="marketing_opt_in"
                    v-model="form.marketing_opt_in"
                    described-by="marketing-help"
                />
            </div>
        </section>

        <Button
            type="submit"
            class="h-11 rounded-xl"
            :disabled="form.processing || !form.isDirty"
        >
            <Spinner v-if="form.processing" />
            {{ t('Save preferences') }}
        </Button>
    </form>

    <div class="mt-8 space-y-6">
        <MessageChannelsPanel :messaging="messaging" />
        <RemindersPanel :reminders="reminders" :consent="reminderConsent" />
        <CalendarFeedPanel :feed="calendarFeed" />
    </div>
</template>
