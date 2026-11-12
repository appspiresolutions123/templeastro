<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    Loader2,
    PauseCircle,
    Send,
    ShieldAlert,
    UserCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import ErrorSummary from '@/components/booking/ErrorSummary.vue';
import SummaryCard from '@/components/booking/SummaryCard.vue';
import NextSteps from '@/components/booking/NextSteps.vue';
import PriceBreakdown from '@/components/booking/PriceBreakdown.vue';
import WizardActionBar from '@/components/booking/WizardActionBar.vue';
import WizardHeader from '@/components/booking/WizardHeader.vue';
import ProviderCard from '@/components/cards/ProviderCard.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import PolicyTiers from '@/components/services/PolicyTiers.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import {
    details as bookingDetails,
    schedule as bookingSchedule,
    submit as submitBooking,
} from '@/routes/booking';
import type {
    AttachmentSummary,
    CitySummary,
    ProviderCard as ProviderCardType,
} from '@/types/domain';
import type {
    BookingDetails,
    BookingSchedule,
    WizardProps,
} from '@/types/services';

const props = defineProps<
    WizardProps & {
        details: BookingDetails;
        schedule: BookingSchedule;
        resolved: {
            city: CitySummary | null;
            birth_place_city: string | null;
            provider: ProviderCardType | null;
        };
        attachments: AttachmentSummary[];
        submissionKey: string;
        needsParticipantPermission: boolean;
        leadTimeHours: number;
    }
>();

const page = usePage();
const { t } = useTrans();
const { longDate, date } = useFormat();

const form = useForm({
    submission_key: props.submissionKey,
    accept_terms: false,
    participant_permission: false,
});

const detailsHref = computed(() =>
    bookingDetails.url({ serviceId: props.service.id }),
);
const scheduleHref = computed(() =>
    bookingSchedule.url({ serviceId: props.service.id }),
);

const modeLabel = computed(
    () =>
        ({
            home: t('At your home'),
            online: t('Online video'),
            on_site: t('On-site visit'),
            phone: t('Phone call'),
        })[props.details.mode],
);
const windowLabel = computed(
    () =>
        ({
            morning: t('Morning (6 AM – 12 PM IST)'),
            afternoon: t('Afternoon (12 PM – 4 PM IST)'),
            evening: t('Evening (4 PM – 9 PM IST)'),
        })[props.schedule.preferred_window ?? 'morning'],
);
const answerRows = computed(() =>
    props.service.intake_questions
        .map((question) => {
            const raw = props.details.answers?.[question.key] ?? '';

            return {
                key: question.key,
                label: question.label,
                value:
                    question.type === 'yes_no'
                        ? raw === 'yes'
                            ? t('Yes')
                            : raw === 'no'
                              ? t('No')
                              : ''
                        : raw,
            };
        })
        .filter((row) => row.value !== ''),
);

const certaintyLabel = (value: string) =>
    ({
        known: t('Known'),
        approximate: t('Approximate'),
        unknown: t('Unknown'),
    })[value] ?? value;
const directionLabel = (value: string | null | undefined) =>
    value
        ? ({
              n: t('North'),
              ne: t('North-east'),
              e: t('East'),
              se: t('South-east'),
              s: t('South'),
              sw: t('South-west'),
              w: t('West'),
              nw: t('North-west'),
              unknown: t('Not sure'),
          }[value] ?? value)
        : t('Not provided');
const propertyLabel = (value: string | undefined) =>
    ({
        apartment: t('Apartment'),
        independent_house: t('Independent house'),
        villa: t('Villa'),
        plot: t('Plot'),
        shop: t('Shop'),
        office: t('Office'),
    })[value ?? ''] ?? value;

const providerNoun = computed(() =>
    props.service.domain === 'pooja'
        ? t('priest')
        : props.service.domain === 'astrology'
          ? t('astrologer')
          : t('Vastu expert'),
);
const cleanFiles = computed(() =>
    props.attachments.filter((a) => a.scan_status === 'clean'),
);
const rejectedFiles = computed(() =>
    props.attachments.filter((a) => a.scan_status === 'rejected'),
);
const pausedError = computed(
    () =>
        (page.props.errors as Record<string, string>)?.domain ??
        (form.errors as Record<string, string | undefined>).domain,
);

function submit() {
    form.transform((data) => ({
        submission_key: data.submission_key,
        accept_terms: data.accept_terms,
        ...(props.needsParticipantPermission
            ? { participant_permission: data.participant_permission }
            : {}),
    })).post(submitBooking.url({ serviceId: props.service.id }), {
        preserveScroll: 'errors',
    });
}

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
</script>

<template>
    <Head
        :title="t('Review your request · :service', { service: service.title })"
    >
        <meta name="robots" content="noindex" />
    </Head>

    <WizardHeader :service="service" :draft-meta="draftMeta" :step="2" />

    <div class="container-page py-8 pb-28 lg:pb-8">
        <div
            class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-10"
        >
            <div class="flex min-w-0 flex-col gap-5">
                <ErrorSummary
                    :errors="{
                        accept_terms: errors.accept_terms,
                        participant_permission: errors.participant_permission,
                        submission_key: errors.submission_key,
                    }"
                />

                <InfoCallout
                    v-if="!service.accepting_requests || pausedError"
                    tone="warning"
                    :title="t('We could not submit this request')"
                >
                    <p class="flex items-start gap-2">
                        <PauseCircle
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            pausedError ||
                            t(
                                'This service is paused for new requests. Your details were not submitted.',
                            )
                        }}
                    </p>
                </InfoCallout>

                <SummaryCard
                    :title="t('Service and mode')"
                    :edit-href="detailsHref"
                >
                    <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-muted-foreground">
                                {{ t('Service') }}
                            </dt>
                            <dd class="font-medium">{{ service.title }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                {{ t('Mode') }}
                            </dt>
                            <dd class="font-medium">{{ modeLabel }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                {{ t('Language') }}
                            </dt>
                            <dd class="font-medium">
                                {{
                                    details.language ? t(details.language) : '—'
                                }}
                            </dd>
                        </div>
                        <div v-if="details.address">
                            <dt class="text-muted-foreground">
                                {{ t('Venue') }}
                            </dt>
                            <dd class="font-medium">
                                {{ details.address
                                }}<template v-if="resolved.city"
                                    >, {{ resolved.city.name }}</template
                                >
                                {{ details.postcode }}
                            </dd>
                        </div>
                        <div v-if="details.broad_location">
                            <dt class="text-muted-foreground">
                                {{ t('Area or locality') }}
                            </dt>
                            <dd class="font-medium">
                                {{ details.broad_location }}
                            </dd>
                        </div>
                    </dl>
                </SummaryCard>

                <SummaryCard
                    v-if="service.domain === 'pooja'"
                    :title="t('Participants and purpose')"
                    :edit-href="detailsHref"
                >
                    <ul class="flex flex-col divide-y divide-border/70 text-sm">
                        <li
                            v-for="(
                                participant, index
                            ) in details.participants ?? []"
                            :key="index"
                            class="flex flex-wrap justify-between gap-2 py-2"
                        >
                            <span class="font-medium"
                                >{{ participant.name
                                }}<span
                                    v-if="participant.relation"
                                    class="text-muted-foreground"
                                >
                                    · {{ participant.relation }}</span
                                ></span
                            >
                            <span class="text-muted-foreground"
                                >{{ t('Gotra') }}:
                                {{
                                    participant.gotra_unknown ||
                                    !participant.gotra
                                        ? t('Unknown / prefer not to say')
                                        : participant.gotra
                                }}</span
                            >
                        </li>
                    </ul>
                    <p v-if="details.purpose" class="text-sm">
                        <span class="text-muted-foreground"
                            >{{ t('Purpose') }}:</span
                        >
                        {{ details.purpose }}
                    </p>
                    <p v-if="details.tradition" class="text-sm">
                        <span class="text-muted-foreground"
                            >{{ t('Tradition') }}:</span
                        >
                        {{ details.tradition }}
                    </p>
                </SummaryCard>

                <template
                    v-if="service.domain === 'astrology' && details.participant"
                >
                    <SummaryCard
                        :title="t('Your questions')"
                        :edit-href="detailsHref"
                    >
                        <p class="text-sm">{{ details.goal }}</p>
                        <ol
                            v-if="details.questions?.length"
                            class="list-decimal pl-5 text-sm text-muted-foreground"
                        >
                            <li
                                v-for="question in details.questions"
                                :key="question"
                            >
                                {{ question }}
                            </li>
                        </ol>
                    </SummaryCard>
                    <SummaryCard
                        :title="t('Birth details (sensitive)')"
                        :edit-href="detailsHref"
                    >
                        <dl
                            class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                        >
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('Name') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ details.participant.name }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('Birth date') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        details.participant.birth_date
                                            ? date(
                                                  details.participant
                                                      .birth_date,
                                              )
                                            : '—'
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('Birth time') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ details.participant.birth_time ?? '—' }}
                                    ·
                                    {{
                                        certaintyLabel(
                                            details.participant
                                                .birth_time_certainty,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('Birthplace') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        resolved.birth_place_city ??
                                        details.participant.birth_place_text
                                    }}
                                    <span
                                        v-if="!resolved.birth_place_city"
                                        class="text-xs text-warning"
                                        >({{
                                            t('awaiting clarification')
                                        }})</span
                                    >
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-if="
                                details.participant.birth_time_certainty !==
                                'known'
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t(
                                    'With an approximate or unknown birth time the astrologer explains which parts of the reading are less certain.',
                                )
                            }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                t(
                                    'Shared only with operations and the assigned astrologer. Never shown in URLs, emails or public pages.',
                                )
                            }}
                        </p>
                    </SummaryCard>
                </template>

                <template v-if="service.domain === 'vastu'">
                    <SummaryCard
                        :title="t('Property')"
                        :edit-href="detailsHref"
                    >
                        <dl
                            class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                        >
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('Property type') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ propertyLabel(details.property_type) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('Main entrance faces') }}
                                </dt>
                                <dd class="font-medium">
                                    {{
                                        directionLabel(details.entrance_facing)
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    {{ t('North on your floor plan') }}
                                </dt>
                                <dd class="font-medium">
                                    {{ directionLabel(details.plan_north) }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-muted-foreground">
                                    {{ t('Goal') }}
                                </dt>
                                <dd class="font-medium">{{ details.goal }}</dd>
                            </div>
                        </dl>
                    </SummaryCard>
                    <SummaryCard
                        v-if="service.accepts_attachments"
                        :title="t('Floor plans')"
                        :edit-href="detailsHref"
                        :edit-label="t('Add or remove floor plans')"
                    >
                        <ul
                            v-if="attachments.length"
                            class="flex flex-col gap-2 text-sm"
                        >
                            <li
                                v-for="file in cleanFiles"
                                :key="file.id"
                                class="flex items-center gap-2"
                            >
                                <CheckCircle2
                                    class="size-4 text-success"
                                    aria-hidden="true"
                                />{{ file.name }} · {{ t('Clean') }}
                            </li>
                            <li
                                v-for="file in rejectedFiles"
                                :key="file.id"
                                class="flex items-center gap-2 text-vermilion"
                            >
                                <ShieldAlert
                                    class="size-4"
                                    aria-hidden="true"
                                />{{ file.name }} ·
                                {{ t('Rejected — will not be shared') }}
                            </li>
                            <li
                                v-for="file in attachments.filter(
                                    (a) => a.scan_status === 'pending',
                                )"
                                :key="file.id"
                                class="flex items-center gap-2 text-muted-foreground"
                            >
                                <Loader2
                                    class="size-4 animate-spin"
                                    aria-hidden="true"
                                />{{ file.name }} · {{ t('Scanning') }}
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted-foreground">
                            {{
                                t(
                                    'No floor plan attached. That is fine — you can discuss the layout on the call.',
                                )
                            }}
                        </p>
                    </SummaryCard>
                </template>

                <SummaryCard
                    :title="t('Preferred time')"
                    :edit-href="scheduleHref"
                >
                    <p class="text-sm font-medium">
                        {{
                            schedule.preferred_date
                                ? longDate(schedule.preferred_date)
                                : '—'
                        }}
                        · {{ windowLabel }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'A preference, not a confirmed time. The exact time appears in your offer.',
                            )
                        }}
                    </p>
                </SummaryCard>

                <SummaryCard
                    :title="t('Who will perform it')"
                    :edit-href="scheduleHref"
                >
                    <div v-if="resolved.provider" class="flex flex-col gap-3">
                        <ProviderCard :provider="resolved.provider" />
                        <p
                            class="flex items-start gap-2 text-sm text-muted-foreground"
                        >
                            <UserCheck
                                class="mt-0.5 size-4 shrink-0 text-gold"
                                aria-hidden="true"
                            />
                            {{
                                t(
                                    'Requested provider — operations confirms. If they are unavailable you will be offered an alternative to accept or decline.',
                                )
                            }}
                        </p>
                    </div>
                    <p
                        v-else
                        class="flex items-start gap-2 text-sm text-muted-foreground"
                    >
                        <UserCheck
                            class="mt-0.5 size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                'No preference. Operations assigns a verified :provider and names them in your offer before you pay.',
                                { provider: providerNoun },
                            )
                        }}
                    </p>
                </SummaryCard>

                <SummaryCard
                    v-if="answerRows.length"
                    :title="t('Service questions')"
                    :edit-href="detailsHref"
                >
                    <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        <div v-for="row in answerRows" :key="row.key">
                            <dt class="text-muted-foreground">
                                {{ row.label }}
                            </dt>
                            <dd class="font-medium whitespace-pre-line">
                                {{ row.value }}
                            </dd>
                        </div>
                    </dl>
                </SummaryCard>

                <SummaryCard :title="t('Contact')" :edit-href="detailsHref">
                    <p class="text-sm">
                        {{ details.contact_name }} · {{ details.contact_phone }}
                    </p>
                    <p
                        v-if="details.notes"
                        class="text-sm text-muted-foreground"
                    >
                        {{ details.notes }}
                    </p>
                </SummaryCard>

                <SummaryCard :title="t('Cancellation & refunds')">
                    <PolicyTiers :policy="service.policy" compact />
                </SummaryCard>

                <NextSteps :current="0" />
            </div>

            <aside
                class="flex flex-col gap-4 lg:sticky lg:top-32 lg:self-start"
            >
                <form
                    id="booking-review-form"
                    class="ring-gradient flex flex-col gap-4 rounded-2xl border border-border bg-card p-5"
                    novalidate
                    @submit.prevent="submit"
                >
                    <PriceBreakdown :service="service" :mode="details.mode" />

                    <label
                        id="field-accept_terms"
                        tabindex="-1"
                        class="flex cursor-pointer items-start gap-3 text-sm"
                    >
                        <input
                            v-model="form.accept_terms"
                            type="checkbox"
                            class="mt-0.5 size-4 shrink-0 accent-primary"
                            :aria-invalid="!!errors.accept_terms || undefined"
                            aria-describedby="accept_terms-error"
                        />
                        <span>
                            {{ t('I agree to the') }}
                            <Link
                                :href="
                                    localePath(
                                        page.props.locale,
                                        '/policies/terms',
                                    )
                                "
                                class="font-medium underline"
                                >{{ t('terms') }}</Link
                            >,
                            <Link
                                :href="
                                    localePath(
                                        page.props.locale,
                                        `/policies/${service.policy?.slug ?? 'cancellation-refunds'}`,
                                    )
                                "
                                class="font-medium underline"
                                >{{ t('cancellation policy') }}</Link
                            >
                            {{
                                t(
                                    'and the use of these details to arrange this service, as described in the',
                                )
                            }}
                            <Link
                                :href="
                                    localePath(
                                        page.props.locale,
                                        '/policies/privacy',
                                    )
                                "
                                class="font-medium underline"
                                >{{ t('privacy policy') }}</Link
                            >.
                        </span>
                    </label>
                    <p
                        v-if="errors.accept_terms"
                        id="accept_terms-error"
                        class="-mt-2 text-sm font-medium text-vermilion"
                    >
                        {{ errors.accept_terms }}
                    </p>

                    <template v-if="needsParticipantPermission">
                        <label
                            id="field-participant_permission"
                            tabindex="-1"
                            class="flex cursor-pointer items-start gap-3 text-sm"
                        >
                            <input
                                v-model="form.participant_permission"
                                type="checkbox"
                                class="mt-0.5 size-4 shrink-0 accent-primary"
                                :aria-invalid="
                                    !!errors.participant_permission || undefined
                                "
                            />
                            <span>{{
                                t(
                                    'I have permission from everyone named in this request to share their details for this service.',
                                )
                            }}</span>
                        </label>
                        <p
                            v-if="errors.participant_permission"
                            class="-mt-2 text-sm font-medium text-vermilion"
                        >
                            {{ errors.participant_permission }}
                        </p>
                    </template>

                    <Button
                        type="submit"
                        size="lg"
                        class="h-12 w-full"
                        :disabled="
                            form.processing || !service.accepting_requests
                        "
                    >
                        <Loader2
                            v-if="form.processing"
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        <Send v-else class="size-4" aria-hidden="true" />
                        {{
                            form.processing
                                ? t('Submitting…')
                                : t('Submit request')
                        }}
                    </Button>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Submitting twice is safe — we recognise repeated taps and create only one request.',
                            )
                        }}
                    </p>
                </form>
                <Button as-child variant="ghost" class="h-11">
                    <Link :href="scheduleHref"
                        ><ArrowLeft class="size-4" aria-hidden="true" />
                        {{ t('Back to schedule') }}</Link
                    >
                </Button>
            </aside>
        </div>
        <WizardActionBar
            v-if="service.accepting_requests"
            :service="service"
            form-id="booking-review-form"
            :label="t('Submit request')"
            :processing="form.processing"
        />
    </div>
</template>
