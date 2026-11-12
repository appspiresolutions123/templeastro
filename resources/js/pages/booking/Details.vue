<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Bookmark,
    Building,
    Building2,
    Castle,
    Home,
    Info,
    LandPlot,
    MapPin,
    PauseCircle,
    Phone,
    Store,
    Video,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import BookingSummaryAside from '@/components/booking/BookingSummaryAside.vue';
import ChoiceGroup from '@/components/booking/ChoiceGroup.vue';
import DirectionPicker from '@/components/booking/DirectionPicker.vue';
import ErrorSummary from '@/components/booking/ErrorSummary.vue';
import FloorPlanUploader from '@/components/booking/FloorPlanUploader.vue';
import FormField from '@/components/booking/FormField.vue';
import ParticipantRows from '@/components/booking/ParticipantRows.vue';
import SelectField from '@/components/booking/SelectField.vue';
import ServiceQuestions from '@/components/booking/ServiceQuestions.vue';
import TextArea from '@/components/booking/TextArea.vue';
import WizardActionBar from '@/components/booking/WizardActionBar.vue';
import WizardHeader from '@/components/booking/WizardHeader.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import { store as storeDetails } from '@/routes/booking/details';
import { signIn } from '@/routes';
import type {
    AttachmentSummary,
    CitySummary,
    DeliveryMode,
} from '@/types/domain';
import type {
    AstrologyParticipant,
    AttachmentPolicy,
    BookingDetails,
    BirthTimeCertainty,
    Direction,
    PoojaParticipant,
    SavedParticipant,
    WizardProps,
} from '@/types/services';

const props = defineProps<
    WizardProps & {
        details: BookingDetails | null;
        initialMode: DeliveryMode | null;
        serviceCities: CitySummary[];
        savedParticipants: SavedParticipant[];
        prefillParticipantId?: number | null;
        attachments: AttachmentSummary[];
        attachmentPolicy: AttachmentPolicy;
        propertyTypes: string[];
    }
>();

const page = usePage();
const { t } = useTrans();

const domain = computed(() => props.service.domain);
const user = computed(() => page.props.auth?.user ?? null);

const initial = props.details;
const defaultParticipant = (): AstrologyParticipant => ({
    name: '',
    relation: null,
    birth_date: null,
    birth_time: null,
    birth_time_certainty: 'known',
    birth_place_city_id: null,
    birth_place_text: null,
});

const form = useForm({
    mode: (initial?.mode ??
        props.initialMode ??
        (props.service.delivery_modes.length === 1
            ? props.service.delivery_modes[0]
            : null)) as DeliveryMode | null,
    contact_name: initial?.contact_name ?? user.value?.name ?? '',
    contact_phone:
        initial?.contact_phone ?? (user.value?.phone as string | null) ?? '',
    language:
        initial?.language ??
        (props.service.languages.length === 1
            ? props.service.languages[0]
            : null),
    notes: initial?.notes ?? '',
    city_id:
        initial?.city_id ??
        (page.props.city?.is_service_zone
            ? (props.serviceCities.find((c) => c.id === page.props.city?.id)
                  ?.id ?? null)
            : null),
    postcode: initial?.postcode ?? '',
    address: initial?.address ?? '',
    participants: (initial?.participants ?? [
        {
            name: user.value?.name ?? '',
            relation: t('Self'),
            gotra: null,
            gotra_unknown: false,
        },
    ]) as PoojaParticipant[],
    tradition: initial?.tradition ?? '',
    purpose: initial?.purpose ?? '',
    goal: initial?.goal ?? '',
    questions: [...(initial?.questions ?? []), '', '', ''].slice(
        0,
        3,
    ) as string[],
    participant: {
        ...defaultParticipant(),
        ...initial?.participant,
    } as AstrologyParticipant,
    for_another_adult: initial?.for_another_adult ?? false,
    participant_permission: false,
    property_type: initial?.property_type ?? null,
    broad_location: initial?.broad_location ?? '',
    entrance_facing: (initial?.entrance_facing ?? null) as Direction | null,
    plan_north: (initial?.plan_north ?? null) as Direction | null,
    answers: { ...initial?.answers } as Record<string, string>,
});

const eligibilityLines = computed(() => {
    const rules = props.service.eligibility;

    if (!rules) {
        return [];
    }

    return [
        rules.min_participants && rules.max_participants
            ? t('For :min to :max participants.', {
                  min: rules.min_participants,
                  max: rules.max_participants,
              })
            : rules.max_participants
              ? t('For up to :max participants.', {
                    max: rules.max_participants,
                })
              : rules.min_participants
                ? t('For at least :min participants.', {
                      min: rules.min_participants,
                  })
                : null,
        rules.adults_only
            ? t('Adults only: everyone taking part must be 18 or older.')
            : null,
        rules.notes,
    ].filter((line): line is string => !!line);
});

const needsAddress = computed(
    () => form.mode === 'home' || form.mode === 'on_site',
);
const supportsOnline = computed(() =>
    props.service.delivery_modes.includes('online'),
);

const modeOptions = computed(() =>
    props.service.delivery_modes.map((mode) => ({
        value: mode,
        ...{
            home: {
                label: t('At your home'),
                description: t(
                    'A verified priest visits your home in a service zone.',
                ),
                icon: Home,
            },
            online: {
                label: t('Online video'),
                description: t(
                    'Join by video from anywhere. Link shared after confirmation.',
                ),
                icon: Video,
            },
            on_site: {
                label: t('On-site visit'),
                description: t(
                    'The expert visits the property in a supported city.',
                ),
                icon: MapPin,
            },
            phone: {
                label: t('Phone call'),
                description: t('The expert calls you at the confirmed time.'),
                icon: Phone,
            },
        }[mode],
    })),
);

const propertyIcons: Record<string, typeof Home> = {
    apartment: Building,
    independent_house: Home,
    villa: Castle,
    plot: LandPlot,
    shop: Store,
    office: Building2,
};
const propertyLabels = computed<Record<string, string>>(() => ({
    apartment: t('Apartment'),
    independent_house: t('Independent house'),
    villa: t('Villa'),
    plot: t('Plot'),
    shop: t('Shop'),
    office: t('Office'),
}));

const certaintyOptions = computed(() => [
    {
        value: 'known',
        label: t('Known'),
        description: t('From a birth certificate or family record.'),
    },
    {
        value: 'approximate',
        label: t('Approximate'),
        description: t('Within an hour or so.'),
    },
    {
        value: 'unknown',
        label: t('Unknown'),
        description: t('That is fine — the astrologer explains any limits.'),
    },
]);

const allCities = computed(() =>
    (page.props.cities as CitySummary[]).map((c) => ({
        value: c.id,
        label: `${c.name}, ${c.state}`,
    })),
);
const birthPlaceMode = computed({
    get: () =>
        form.participant.birth_place_city_id
            ? 'city'
            : form.participant.birth_place_text !== null
              ? 'text'
              : 'city',
    set: (value: string) => {
        if (value === 'text') {
            form.participant.birth_place_city_id = null;
            form.participant.birth_place_text =
                form.participant.birth_place_text ?? '';
        } else {
            form.participant.birth_place_text = null;
        }
    },
});

const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
}).format(new Date());

const selectedSaved = computed({
    get: () => null as number | null,
    set: (id: number | null) => {
        const person = props.savedParticipants.find((p) => p.id === id);

        if (!person) {
            return;
        }

        form.participant = {
            name: person.name,
            relation: person.relation,
            birth_date: person.birth_date,
            birth_time: person.birth_time,
            birth_time_certainty:
                person.birth_time_certainty ??
                (person.birth_time ? 'known' : 'unknown'),
            birth_place_city_id:
                (page.props.cities as CitySummary[]).find(
                    (c) => c.name === person.birth_place,
                )?.id ?? null,
            birth_place_text: (page.props.cities as CitySummary[]).some(
                (c) => c.name === person.birth_place,
            )
                ? null
                : person.birth_place,
        };
    },
});

/* One-tap prefill from My family (`?for=` on the booking link). */
const prefilledPerson =
    !initial && props.prefillParticipantId
        ? (props.savedParticipants.find(
              (p) => p.id === props.prefillParticipantId,
          ) ?? null)
        : null;

if (prefilledPerson) {
    if (domain.value === 'astrology') {
        selectedSaved.value = prefilledPerson.id;
        form.for_another_adult = prefilledPerson.relation !== 'Self';
    } else if (domain.value === 'pooja') {
        const knownGotra =
            prefilledPerson.gotra && prefilledPerson.gotra !== 'Unknown'
                ? prefilledPerson.gotra
                : null;

        form.participants = [
            {
                name: prefilledPerson.name,
                relation: prefilledPerson.relation,
                gotra: knownGotra,
                gotra_unknown: knownGotra === null,
            },
        ];
    }
}

watch(
    () => form.participant.birth_time_certainty,
    (value: BirthTimeCertainty) => {
        if (value === 'unknown') {
            form.participant.birth_time = null;
        }
    },
);

function switchToOnline() {
    form.mode = 'online';
    form.clearErrors('postcode', 'city_id', 'address');
}

function submit(after: 'sign-in' | 'later' | null = null) {
    form.transform((data) => {
        const extra = after ? { after } : {};
        const common = {
            mode: data.mode,
            contact_name: data.contact_name,
            contact_phone: data.contact_phone,
            language: data.language,
            notes: data.notes || null,
            city_id: data.city_id,
            postcode: needsAddress.value ? data.postcode : null,
            address: needsAddress.value ? data.address : null,
            answers: data.answers,
        };

        if (domain.value === 'pooja') {
            return {
                ...extra,
                ...common,
                participants: data.participants,
                tradition: data.tradition || null,
                purpose: data.purpose || null,
            };
        }

        if (domain.value === 'astrology') {
            return {
                ...extra,
                ...common,
                city_id: null,
                goal: data.goal,
                questions: data.questions.filter((q) => q.trim() !== ''),
                participant: data.participant,
                for_another_adult: data.for_another_adult,
                ...(data.for_another_adult
                    ? { participant_permission: data.participant_permission }
                    : {}),
            };
        }

        return {
            ...extra,
            ...common,
            city_id: needsAddress.value ? data.city_id : null,
            property_type: data.property_type,
            broad_location: data.broad_location,
            goal: data.goal,
            entrance_facing: data.entrance_facing,
            plan_north: data.plan_north,
        };
    }).post(storeDetails.url({ serviceId: props.service.id }), {
        preserveScroll: 'errors',
    });
}

const signInForUpload = computed(() =>
    signIn.url(undefined, {
        query: {
            return: `/${page.props.locale}/book/${props.service.id}/details`,
        },
    }),
);
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

/** Inline validation: a field's error clears as soon as the person edits it. */
function clearFieldError(event: Event) {
    const id = (event.target as HTMLElement | null)?.id ?? '';

    if (id.startsWith('field-')) {
        form.clearErrors(id.slice(6).replace(/-/g, '.') as never);
    }
}

const summaryRows = computed(() => [
    {
        label: t('Mode'),
        value: modeOptions.value.find((option) => option.value === form.mode)
            ?.label,
    },
    {
        label: t('Language'),
        value: form.language ? t(form.language) : null,
    },
    {
        label: t('City'),
        value: needsAddress.value
            ? props.serviceCities.find((city) => city.id === form.city_id)?.name
            : null,
    },
]);
</script>

<template>
    <Head :title="t('Request details · :service', { service: service.title })">
        <meta name="robots" content="noindex" />
    </Head>

    <WizardHeader :service="service" :draft-meta="draftMeta" :step="0" />

    <div class="container-page py-8 pb-28 lg:pb-8">
        <EmptyState
            v-if="!service.accepting_requests"
            :title="t('This service is paused for new requests')"
            :description="
                t(
                    'You cannot submit a new request right now. Existing bookings are not affected.',
                )
            "
            :icon="PauseCircle"
        >
            <Button as-child variant="outline"
                ><Link :href="service.detail_url">{{
                    t('Back to offer')
                }}</Link></Button
            >
        </EmptyState>

        <div
            v-else
            class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-10"
        >
            <BookingSummaryAside :service="service" :rows="summaryRows" />
            <form
                id="booking-details-form"
                class="flex min-w-0 flex-col gap-8 lg:col-start-1 lg:row-start-1"
                novalidate
                @submit.prevent="submit()"
                @input="clearFieldError"
                @change="clearFieldError"
            >
                <ErrorSummary :errors="errors" />
                <InfoCallout v-if="errors.domain" tone="danger">{{
                    errors.domain
                }}</InfoCallout>
                <InfoCallout v-if="prefilledPerson" tone="success">{{
                    t(
                        'Details for :name filled in from My family. Check them before continuing.',
                        {
                            name: prefilledPerson.name,
                        },
                    )
                }}</InfoCallout>
                <InfoCallout
                    v-if="eligibilityLines.length"
                    tone="gold"
                    :title="t('Who this service is for')"
                >
                    <ul class="grid gap-1">
                        <li v-for="line in eligibilityLines" :key="line">
                            {{ line }}
                        </li>
                    </ul>
                </InfoCallout>

                <section
                    class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                >
                    <h2 class="text-lg font-semibold">
                        {{ t('How would you like it?') }}
                    </h2>
                    <ChoiceGroup
                        v-if="modeOptions.length"
                        v-model="form.mode"
                        name="mode"
                        :legend="t('Mode')"
                        :options="modeOptions"
                        :error="errors.mode"
                        @update:model-value="form.clearErrors('postcode')"
                    />
                    <FormField
                        v-if="service.languages.length"
                        id="field-language"
                        :label="
                            domain === 'pooja'
                                ? t('Ritual language')
                                : t('Consultation language')
                        "
                        :hint="
                            t('Why we ask: so we assign someone who speaks it.')
                        "
                        :error="errors.language"
                        v-slot="{ describedBy, invalid }"
                    >
                        <SelectField
                            id="field-language"
                            v-model="form.language"
                            :options="
                                service.languages.map((l) => ({
                                    value: l,
                                    label: t(l),
                                }))
                            "
                            :placeholder="t('Choose a language')"
                            :described-by="describedBy"
                            :invalid="invalid"
                        />
                    </FormField>
                </section>

                <section
                    v-if="
                        domain === 'pooja' ? needsAddress : domain === 'vastu'
                    "
                    class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                >
                    <div>
                        <h2 class="text-lg font-semibold">
                            {{
                                domain === 'pooja'
                                    ? t('Venue')
                                    : t('Property location')
                            }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{
                                needsAddress
                                    ? t(
                                          'We check the PIN code first. The full address is shared only with the assigned provider after confirmation.',
                                      )
                                    : t(
                                          'A broad location is enough for online reviews — no full address needed.',
                                      )
                            }}
                        </p>
                    </div>
                    <FormField
                        v-if="domain === 'vastu'"
                        id="field-broad_location"
                        :label="t('Area or locality and city')"
                        :hint="t('For example: Gachibowli, Hyderabad.')"
                        :error="errors.broad_location"
                        v-slot="{ describedBy, invalid }"
                    >
                        <Input
                            id="field-broad_location"
                            v-model="form.broad_location"
                            class="h-11"
                            autocomplete="address-level2"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                        />
                    </FormField>
                    <template v-if="needsAddress">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField
                                id="field-city_id"
                                :label="t('City')"
                                :error="errors.city_id"
                                v-slot="{ describedBy, invalid }"
                            >
                                <SelectField
                                    id="field-city_id"
                                    v-model="form.city_id"
                                    :options="
                                        serviceCities.map((c) => ({
                                            value: c.id,
                                            label: c.name,
                                        }))
                                    "
                                    :placeholder="t('Choose a city')"
                                    :described-by="describedBy"
                                    :invalid="invalid"
                                />
                            </FormField>
                            <FormField
                                id="field-postcode"
                                :label="t('PIN code')"
                                :error="errors.postcode"
                                v-slot="{ describedBy, invalid }"
                            >
                                <Input
                                    id="field-postcode"
                                    v-model="form.postcode"
                                    class="h-11"
                                    inputmode="numeric"
                                    maxlength="6"
                                    autocomplete="postal-code"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </FormField>
                        </div>
                        <div
                            v-if="errors.postcode && supportsOnline"
                            class="flex flex-col gap-3 rounded-xl border border-info/30 bg-primary/5 p-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'This offer is also available online. Your other details stay as entered.',
                                    )
                                }}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                class="h-11 shrink-0"
                                @click="switchToOnline"
                                ><Video class="size-4" aria-hidden="true" />
                                {{ t('Switch to online') }}</Button
                            >
                        </div>
                        <FormField
                            id="field-address"
                            :label="t('Full address')"
                            :hint="t('House number, street, landmark.')"
                            :error="errors.address"
                            v-slot="{ describedBy, invalid }"
                        >
                            <TextArea
                                id="field-address"
                                v-model="form.address"
                                :rows="2"
                                :maxlength="500"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </FormField>
                    </template>
                </section>

                <!-- Pooja -->
                <template v-if="domain === 'pooja'">
                    <section
                        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    >
                        <div>
                            <h2 class="text-lg font-semibold">
                                {{ t('Participants') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'Names are used in the sankalpam. We never ask for caste.',
                                    )
                                }}
                            </p>
                        </div>
                        <ParticipantRows
                            v-model="form.participants"
                            :errors="errors"
                            :saved="savedParticipants"
                        />
                    </section>
                    <section
                        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    >
                        <h2 class="text-lg font-semibold">
                            {{ t('Purpose and preferences') }}
                        </h2>
                        <FormField
                            id="field-purpose"
                            :label="t('Occasion or purpose')"
                            optional
                            :error="errors.purpose"
                            v-slot="{ describedBy, invalid }"
                        >
                            <TextArea
                                id="field-purpose"
                                v-model="form.purpose"
                                :rows="2"
                                :maxlength="500"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </FormField>
                        <FormField
                            v-if="service.tradition"
                            id="field-tradition"
                            :label="t('Family tradition')"
                            optional
                            :hint="
                                t(
                                    'Only if your family follows a specific practice (e.g. Smarta, Sri Vaishnava). Leave blank if unsure.',
                                )
                            "
                            :error="errors.tradition"
                            v-slot="{ describedBy, invalid }"
                        >
                            <Input
                                id="field-tradition"
                                v-model="form.tradition"
                                class="h-11"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid"
                            />
                        </FormField>
                    </section>
                </template>

                <!-- Astrology -->
                <template v-if="domain === 'astrology'">
                    <section
                        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    >
                        <h2 class="text-lg font-semibold">
                            {{ t('Your questions') }}
                        </h2>
                        <FormField
                            id="field-goal"
                            :label="t('What would you like guidance on?')"
                            :hint="
                                t(
                                    'Why we ask: it helps the astrologer prepare for your session.',
                                )
                            "
                            :error="errors.goal"
                            v-slot="{ describedBy, invalid }"
                        >
                            <TextArea
                                id="field-goal"
                                v-model="form.goal"
                                :rows="3"
                                :maxlength="500"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </FormField>
                        <fieldset class="flex flex-col gap-3">
                            <legend class="mb-1 text-sm font-medium">
                                {{ t('Up to three specific questions') }}
                                <span class="font-normal text-muted-foreground"
                                    >({{ t('optional') }})</span
                                >
                            </legend>
                            <FormField
                                v-for="(_, index) in form.questions"
                                :id="`field-questions-${index}`"
                                :key="index"
                                :label="t('Question :n', { n: index + 1 })"
                                :error="errors[`questions.${index}`]"
                                v-slot="{ describedBy, invalid }"
                            >
                                <Input
                                    :id="`field-questions-${index}`"
                                    v-model="form.questions[index]"
                                    class="h-11"
                                    maxlength="300"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </FormField>
                        </fieldset>
                    </section>

                    <section
                        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    >
                        <div>
                            <h2 class="text-lg font-semibold">
                                {{ t('Birth details') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'Why we ask: a human astrologer reads the chart from these details. Temple Astro does not generate charts or predictions. Only the assigned astrologer and operations see them.',
                                    )
                                }}
                            </p>
                        </div>
                        <FormField
                            v-if="savedParticipants.length"
                            id="field-saved"
                            :label="t('Use a saved person')"
                            optional
                            v-slot="{ describedBy }"
                        >
                            <SelectField
                                id="field-saved"
                                v-model="selectedSaved"
                                :options="
                                    savedParticipants.map((p) => ({
                                        value: p.id,
                                        label: p.relation
                                            ? `${p.name} (${p.relation})`
                                            : p.name,
                                    }))
                                "
                                :placeholder="t('Choose…')"
                                :described-by="describedBy"
                            />
                        </FormField>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField
                                id="field-participant-name"
                                :label="t('Name or preferred name')"
                                :error="errors['participant.name']"
                                v-slot="{ describedBy, invalid }"
                            >
                                <Input
                                    id="field-participant-name"
                                    v-model="form.participant.name"
                                    class="h-11"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </FormField>
                            <FormField
                                id="field-participant-birth_date"
                                :label="t('Birth date')"
                                :error="errors['participant.birth_date']"
                                v-slot="{ describedBy, invalid }"
                            >
                                <Input
                                    id="field-participant-birth_date"
                                    v-model="
                                        form.participant.birth_date as string
                                    "
                                    type="date"
                                    :max="today"
                                    min="1900-01-02"
                                    class="h-11"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </FormField>
                        </div>
                        <ChoiceGroup
                            v-model="form.participant.birth_time_certainty"
                            name="participant.birth_time_certainty"
                            :legend="t('How sure are you of the birth time?')"
                            :options="certaintyOptions"
                            :error="errors['participant.birth_time_certainty']"
                            columns="sm:grid-cols-3"
                        />
                        <FormField
                            v-if="
                                form.participant.birth_time_certainty !==
                                'unknown'
                            "
                            id="field-participant-birth_time"
                            :label="
                                form.participant.birth_time_certainty ===
                                'approximate'
                                    ? t('Approximate birth time')
                                    : t('Birth time')
                            "
                            :hint="t('Local time at the place of birth.')"
                            :error="errors['participant.birth_time']"
                            class="sm:max-w-xs"
                            v-slot="{ describedBy, invalid }"
                        >
                            <Input
                                id="field-participant-birth_time"
                                v-model="form.participant.birth_time as string"
                                type="time"
                                class="h-11"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid"
                            />
                        </FormField>
                        <fieldset class="flex flex-col gap-3">
                            <legend class="mb-1 text-sm font-medium">
                                {{ t('Birthplace') }}
                            </legend>
                            <div class="flex flex-wrap gap-4 text-sm">
                                <label class="flex min-h-10 items-center gap-2"
                                    ><input
                                        v-model="birthPlaceMode"
                                        type="radio"
                                        value="city"
                                        class="size-4 accent-primary"
                                    />
                                    {{ t('Choose a city') }}</label
                                >
                                <label class="flex min-h-10 items-center gap-2"
                                    ><input
                                        v-model="birthPlaceMode"
                                        type="radio"
                                        value="text"
                                        class="size-4 accent-primary"
                                    />
                                    {{ t('Type another place') }}</label
                                >
                            </div>
                            <FormField
                                v-if="birthPlaceMode === 'city'"
                                id="field-participant-birth_place_city_id"
                                :label="t('Birth city')"
                                :error="
                                    errors['participant.birth_place_city_id'] ||
                                    errors['participant.birth_place_text']
                                "
                                v-slot="{ describedBy, invalid }"
                            >
                                <SelectField
                                    id="field-participant-birth_place_city_id"
                                    v-model="
                                        form.participant.birth_place_city_id
                                    "
                                    :options="allCities"
                                    :placeholder="t('Choose a city')"
                                    :described-by="describedBy"
                                    :invalid="invalid"
                                />
                            </FormField>
                            <FormField
                                v-else
                                id="field-participant-birth_place_text"
                                :label="t('Place of birth')"
                                :hint="
                                    t(
                                        'Town, district and country. Operations will confirm it with you if needed (awaiting clarification).',
                                    )
                                "
                                :error="errors['participant.birth_place_text']"
                                v-slot="{ describedBy, invalid }"
                            >
                                <Input
                                    id="field-participant-birth_place_text"
                                    v-model="
                                        form.participant
                                            .birth_place_text as string
                                    "
                                    class="h-11"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid"
                                />
                            </FormField>
                        </fieldset>
                        <div
                            class="flex flex-col gap-3 rounded-xl border border-border bg-background/50 p-4"
                        >
                            <label
                                class="flex min-h-10 cursor-pointer items-start gap-3 text-sm"
                            >
                                <input
                                    v-model="form.for_another_adult"
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-primary"
                                />
                                <span>{{
                                    t('I am booking for another adult')
                                }}</span>
                            </label>
                            <label
                                v-if="form.for_another_adult"
                                id="field-participant_permission"
                                tabindex="-1"
                                class="flex min-h-10 cursor-pointer items-start gap-3 text-sm"
                            >
                                <input
                                    v-model="form.participant_permission"
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-primary"
                                    :aria-invalid="
                                        !!errors.participant_permission ||
                                        undefined
                                    "
                                />
                                <span>{{
                                    t(
                                        'I have their permission to share their birth details for this consultation.',
                                    )
                                }}</span>
                            </label>
                            <p
                                v-if="errors.participant_permission"
                                class="text-sm font-medium text-vermilion"
                            >
                                {{ errors.participant_permission }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        'Bookings are for adults only. Details are kept with this request and not saved to a profile unless you choose to in your account.',
                                    )
                                }}
                            </p>
                        </div>
                    </section>
                </template>

                <!-- Vastu -->
                <template v-if="domain === 'vastu'">
                    <section
                        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    >
                        <h2 class="text-lg font-semibold">
                            {{ t('About the property') }}
                        </h2>
                        <ChoiceGroup
                            v-model="form.property_type"
                            name="property_type"
                            :legend="t('Property type')"
                            :options="
                                propertyTypes.map((type) => ({
                                    value: type,
                                    label: propertyLabels[type] ?? type,
                                    icon: propertyIcons[type],
                                }))
                            "
                            :error="errors.property_type"
                            columns="grid-cols-2 sm:grid-cols-3"
                        />
                        <FormField
                            id="field-goal"
                            :label="t('What would you like to achieve?')"
                            :hint="
                                t(
                                    'For example: review before buying, planning a renovation, setting up a new office.',
                                )
                            "
                            :error="errors.goal"
                            v-slot="{ describedBy, invalid }"
                        >
                            <TextArea
                                id="field-goal"
                                v-model="form.goal"
                                :rows="3"
                                :maxlength="500"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </FormField>
                        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                            <DirectionPicker
                                v-model="form.entrance_facing"
                                name="entrance_facing"
                                :legend="t('Main entrance faces')"
                                :hint="
                                    t(
                                        'Standing inside, looking out through the main door.',
                                    )
                                "
                                :error="errors.entrance_facing"
                            />
                            <DirectionPicker
                                v-model="form.plan_north"
                                name="plan_north"
                                :legend="t('North on your floor plan')"
                                :hint="
                                    t(
                                        'Which side of the drawing the north arrow points to.',
                                    )
                                "
                                :error="errors.plan_north"
                            />
                        </div>
                    </section>
                    <section
                        v-if="service.accepts_attachments"
                        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                    >
                        <div>
                            <h2 class="text-lg font-semibold">
                                {{ t('Floor plans') }}
                                <span
                                    class="text-sm font-normal text-muted-foreground"
                                    >({{ t('optional') }})</span
                                >
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t(
                                        'Each file is checked for type and scanned for safety before it can be shared.',
                                    )
                                }}
                            </p>
                        </div>
                        <FloorPlanUploader
                            :service-id="service.id"
                            :attachments="attachments"
                            :policy="attachmentPolicy"
                            :sign-in-url="signInForUpload"
                            save-before-sign-in
                            @sign-in="submit('sign-in')"
                        />
                    </section>
                </template>

                <ServiceQuestions
                    v-if="service.intake_questions.length"
                    v-model="form.answers"
                    :questions="service.intake_questions"
                    :errors="errors"
                />

                <section
                    class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
                >
                    <div>
                        <h2 class="text-lg font-semibold">
                            {{ t('Contact for this booking') }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{
                                t(
                                    'Used only to coordinate this request. No marketing.',
                                )
                            }}
                        </p>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <FormField
                            id="field-contact_name"
                            :label="t('Contact name')"
                            :error="errors.contact_name"
                            v-slot="{ describedBy, invalid }"
                        >
                            <Input
                                id="field-contact_name"
                                v-model="form.contact_name"
                                class="h-11"
                                autocomplete="name"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid"
                            />
                        </FormField>
                        <FormField
                            id="field-contact_phone"
                            :label="t('Phone number')"
                            :error="errors.contact_phone"
                            v-slot="{ describedBy, invalid }"
                        >
                            <Input
                                id="field-contact_phone"
                                v-model="form.contact_phone"
                                type="tel"
                                class="h-11"
                                autocomplete="tel"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid"
                            />
                        </FormField>
                    </div>
                    <FormField
                        id="field-notes"
                        :label="t('Anything else we should know?')"
                        optional
                        :error="errors.notes"
                        v-slot="{ describedBy, invalid }"
                    >
                        <TextArea
                            id="field-notes"
                            v-model="form.notes"
                            :rows="2"
                            :maxlength="1000"
                            :described-by="describedBy"
                            :invalid="invalid"
                        />
                    </FormField>
                </section>

                <div
                    class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p
                        class="flex items-start gap-2 text-xs text-muted-foreground"
                    >
                        <Info
                            class="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                'Nothing is submitted yet. You will review everything before sending the request.',
                            )
                        }}
                    </p>
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="lg"
                            class="h-12"
                            :disabled="form.processing"
                            @click="submit('later')"
                        >
                            <Bookmark class="size-4" aria-hidden="true" />
                            {{ t('Save and finish later') }}
                        </Button>
                        <Button
                            type="submit"
                            size="lg"
                            class="hidden h-12 sm:min-w-56 lg:inline-flex"
                            :disabled="form.processing"
                        >
                            {{ t('Save and choose a time') }}
                            <ArrowRight class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            </form>
        </div>
        <WizardActionBar
            v-if="service.accepting_requests"
            :service="service"
            form-id="booking-details-form"
            :label="t('Choose a time')"
            :processing="form.processing"
        />
    </div>
</template>
