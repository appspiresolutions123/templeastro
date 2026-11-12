<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BellRing,
    CheckCircle2,
    Download,
    FileText,
    Hourglass,
    LockKeyhole,
    MapPin,
    Video,
} from '@lucide/vue';
import { ref } from 'vue';
import { acknowledge } from '@/actions/App/Http/Controllers/Partner/BookingController';
import Panel from '@/components/admin/ops/Panel.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import { usePartner } from '@/components/partner/usePartner';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { PartnerBookingDetail } from '@/types/partner';

const props = defineProps<{ booking: PartnerBookingDetail }>();

const { t } = useTrans();
const { timeStateLabel } = usePartner();
const { appointment, date, dateTime, fileSize } = useFormat();

const acknowledging = ref(false);
const acknowledgeBooking = () =>
    router.post(
        acknowledge.url(props.booking.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (acknowledging.value = true),
            onFinish: () => (acknowledging.value = false),
        },
    );

const certaintyLabel = (value: string | null) =>
    ({
        exact: t('Exact'),
        approximate: t('Approximate'),
        unknown: t('Unknown'),
    })[value ?? ''] ??
    value ??
    '—';
</script>

<template>
    <Head :title="booking.reference" />

    <div class="flex flex-col gap-6">
        <div>
            <Button variant="ghost" size="sm" as-child>
                <Link href="/partner/bookings"
                    ><ArrowLeft aria-hidden="true" /> {{ t('Bookings') }}</Link
                >
            </Button>
        </div>

        <PartnerPageHeader
            :eyebrow="booking.reference"
            :title="booking.service ?? t('Booking')"
        >
            <template #actions>
                <StatusBadge
                    class="self-center"
                    :tone="booking.tone"
                    :label="booking.status_label"
                />
                <Button
                    v-if="booking.can_acknowledge"
                    :disabled="acknowledging"
                    @click="acknowledgeBooking"
                    ><Spinner v-if="acknowledging" /><CheckCircle2
                        v-else
                        aria-hidden="true"
                    />
                    {{ t('Acknowledge assignment') }}</Button
                >
            </template>
        </PartnerPageHeader>

        <p
            v-if="booking.can_acknowledge"
            class="flex items-start gap-2 rounded-xl border border-gold/35 bg-gold/10 px-4 py-3 text-sm"
        >
            <BellRing
                class="mt-0.5 size-4 shrink-0 text-gold"
                aria-hidden="true"
            />
            {{
                t(
                    'Let the Temple Astro team know you have seen the appointment and will attend.',
                )
            }}
        </p>
        <p
            v-else-if="booking.acknowledged_at"
            class="flex items-center gap-2 text-sm text-success"
        >
            <CheckCircle2 class="size-4" aria-hidden="true" />
            {{
                t('You acknowledged this booking on :date.', {
                    date: dateTime(booking.acknowledged_at),
                })
            }}
        </p>

        <div class="grid gap-6 lg:grid-cols-2">
            <Panel :title="t('Appointment')">
                <dl
                    class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]"
                >
                    <dt class="text-muted-foreground">{{ t('When') }}</dt>
                    <dd>
                        <template v-if="booking.scheduled_start">{{
                            appointment(
                                booking.scheduled_start,
                                booking.timezone,
                            )
                        }}</template>
                        <template v-else-if="booking.offer_start">
                            <span class="font-medium">{{
                                appointment(
                                    booking.offer_start,
                                    booking.timezone,
                                )
                            }}</span>
                            <span
                                class="mt-1 flex w-fit items-center gap-1.5 rounded-full border border-gold/35 bg-gold/10 px-2 py-0.5 text-xs text-gold"
                                ><Hourglass
                                    class="size-3.5"
                                    aria-hidden="true"
                                />{{ timeStateLabel(booking.time_state) }}</span
                            >
                        </template>
                        <template v-else-if="booking.preferred_date"
                            >{{ t('Requested for') }}
                            {{ date(booking.preferred_date) }}
                            <span class="text-muted-foreground"
                                >({{ t('time not fixed yet') }})</span
                            ></template
                        >
                        <template v-else>—</template>
                    </dd>
                    <dt class="text-muted-foreground">{{ t('Mode') }}</dt>
                    <dd>{{ booking.mode_label ?? '—' }}</dd>
                    <dt class="text-muted-foreground">{{ t('City') }}</dt>
                    <dd>{{ booking.city ?? '—' }}</dd>
                    <dt class="text-muted-foreground">{{ t('Language') }}</dt>
                    <dd>{{ booking.language ? t(booking.language) : '—' }}</dd>
                    <template v-if="booking.contact_first_name">
                        <dt class="text-muted-foreground">
                            {{ t('Devotee') }}
                        </dt>
                        <dd>{{ booking.contact_first_name }}</dd>
                    </template>
                </dl>
            </Panel>

            <Panel :title="t('Where to go')">
                <template v-if="booking.details_shared">
                    <div v-if="booking.address" class="flex gap-2 text-sm">
                        <MapPin
                            class="mt-0.5 size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        <p class="whitespace-pre-line">
                            {{ booking.address
                            }}<template v-if="booking.postcode"
                                >, {{ booking.postcode }}</template
                            >
                        </p>
                    </div>
                    <p
                        v-else-if="booking.address_hidden_reason"
                        class="text-sm text-muted-foreground"
                    >
                        {{ booking.address_hidden_reason }}
                    </p>
                    <div
                        v-if="booking.meeting_url"
                        class="flex flex-wrap items-center gap-2 text-sm"
                    >
                        <Video class="size-4 text-gold" aria-hidden="true" />
                        <a
                            :href="booking.meeting_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-medium underline"
                            >{{ t('Join the online session') }}</a
                        >
                    </div>
                    <p
                        v-if="booking.meeting_instructions"
                        class="mt-2 text-sm whitespace-pre-line text-muted-foreground"
                    >
                        {{ booking.meeting_instructions }}
                    </p>
                    <p
                        v-if="
                            !booking.address &&
                            !booking.address_hidden_reason &&
                            !booking.meeting_url &&
                            !booking.meeting_instructions
                        "
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                'The Temple Astro team will share joining details before the session.',
                            )
                        }}
                    </p>
                </template>
                <p
                    v-else
                    class="flex items-start gap-2 text-sm text-muted-foreground"
                >
                    <LockKeyhole
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{
                        t(
                            'To protect devotees, venue, joining and personal details appear once the booking is confirmed and paid.',
                        )
                    }}
                </p>
            </Panel>
        </div>

        <template v-if="booking.details_shared">
            <Panel
                v-if="booking.participants.length"
                :title="t('Participants')"
            >
                <ul class="grid gap-2 text-sm">
                    <li
                        v-for="(participant, i) in booking.participants"
                        :key="i"
                        class="flex flex-wrap gap-x-2"
                    >
                        <span class="font-medium">{{ participant.name }}</span>
                        <span class="text-muted-foreground"
                            >{{ t('Gotra') }}:
                            {{ participant.gotra ?? '—' }}</span
                        >
                    </li>
                </ul>
            </Panel>

            <Panel v-if="booking.birth_details" :title="t('Birth details')">
                <dl
                    class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]"
                >
                    <dt class="text-muted-foreground">{{ t('Name') }}</dt>
                    <dd>{{ booking.birth_details.name ?? '—' }}</dd>
                    <dt class="text-muted-foreground">
                        {{ t('Date of birth') }}
                    </dt>
                    <dd>{{ booking.birth_details.birth_date ?? '—' }}</dd>
                    <dt class="text-muted-foreground">
                        {{ t('Time of birth') }}
                    </dt>
                    <dd>
                        {{ booking.birth_details.birth_time ?? '—' }}
                        <span class="text-muted-foreground"
                            >({{
                                certaintyLabel(
                                    booking.birth_details.birth_time_certainty,
                                )
                            }})</span
                        >
                    </dd>
                    <dt class="text-muted-foreground">
                        {{ t('Place of birth') }}
                    </dt>
                    <dd>
                        {{ booking.birth_details.birth_place ?? '—' }}
                        <span
                            v-if="booking.birth_details.birth_timezone"
                            class="text-muted-foreground"
                            >({{ booking.birth_details.birth_timezone }})</span
                        >
                    </dd>
                </dl>
            </Panel>

            <Panel
                v-if="booking.questions.length"
                :title="t('Questions from the devotee')"
            >
                <ol class="grid list-decimal gap-1.5 pl-5 text-sm">
                    <li v-for="(question, i) in booking.questions" :key="i">
                        {{ question }}
                    </li>
                </ol>
            </Panel>

            <Panel
                v-if="booking.intake.length || booking.answers.length"
                :title="t('Request details')"
            >
                <dl
                    class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[minmax(8rem,auto)_1fr]"
                >
                    <template
                        v-for="row in [...booking.intake, ...booking.answers]"
                        :key="row.key"
                    >
                        <dt class="text-muted-foreground">{{ row.label }}</dt>
                        <dd class="whitespace-pre-line">{{ row.value }}</dd>
                    </template>
                </dl>
            </Panel>

            <Panel
                v-if="booking.domain === 'vastu'"
                :title="t('Floor plans')"
                :description="
                    t(
                        'Download links expire after 10 minutes. Reload for new links.',
                    )
                "
            >
                <p
                    v-if="!booking.floor_plans.length"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('No floor plans were shared.') }}
                </p>
                <ul v-else class="grid gap-2">
                    <li
                        v-for="file in booking.floor_plans"
                        :key="file.id"
                        class="flex items-center gap-3 text-sm"
                    >
                        <FileText
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1 truncate">{{
                            file.name
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            fileSize(file.size)
                        }}</span>
                        <Button
                            v-if="file.url"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <a :href="file.url"
                                ><Download aria-hidden="true" />
                                {{ t('Download') }}</a
                            >
                        </Button>
                    </li>
                </ul>
            </Panel>
        </template>
    </div>
</template>
