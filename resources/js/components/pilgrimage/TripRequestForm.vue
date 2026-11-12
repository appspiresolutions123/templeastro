<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { LogIn, Minus, Plus, Send, Trash2, UserPlus } from '@lucide/vue';
import { computed, watch } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { withBasePath } from '@/lib/basePath';
import { localePath } from '@/lib/links';
import { request as requestRoute } from '@/routes/pilgrimages';
import type {
    DepartureSummary,
    PilgrimageOption,
    PoojaOption,
} from '@/types/pilgrimage';

const props = defineProps<{
    slug: string;
    durationDays: number;
    departures: DepartureSummary[];
    poojaOptions: PoojaOption[];
    needs: PilgrimageOption[];
    requester: { name: string; phone: string | null } | null;
    submissionKey: string;
}>();

const departureId = defineModel<number | null>('departure', { default: null });

const page = usePage();
const { t, locale } = useTrans();
const { money, date } = useFormat();

const open = computed(() => props.departures.filter((d) => d.is_open));

const form = useForm({
    departure_id: departureId.value ?? open.value[0]?.id ?? null,
    adults: 2,
    children: 0,
    seniors: 0,
    needs: [] as string[],
    travellers: [
        { name: props.requester?.name ?? '', age: '' as number | string },
    ],
    contact_name: props.requester?.name ?? '',
    contact_phone: props.requester?.phone ?? '',
    notes: '',
    add_pooja: false,
    pooja: {
        temple_id: (props.poojaOptions.find((o) => o.services.length)
            ?.temple_id ?? '') as number | string,
        service_id: '' as number | string,
        provider_id: '' as number | string,
        day: Math.min(2, props.durationDays) as number,
        gotra: '',
        venue: 'temple' as 'temple' | 'stay',
    },
    consent: false,
    submission_key: props.submissionKey,
});
const domainError = computed(
    () => (form.errors as Record<string, string | undefined>).domain,
);

watch(departureId, (value) => {
    if (value) {
        form.departure_id = value;
    }
});
watch(
    () => form.departure_id,
    (value) => (departureId.value = value),
);

const departure = computed(
    () => open.value.find((d) => d.id === form.departure_id) ?? null,
);
const seats = computed(
    () => Number(form.adults || 0) + Number(form.children || 0),
);
const estimate = computed(() =>
    departure.value
        ? Number(form.adults || 0) * departure.value.price_adult_minor +
          Number(form.children || 0) * departure.value.price_child_minor
        : 0,
);
const templeOption = computed(
    () =>
        props.poojaOptions.find(
            (o) => o.temple_id === Number(form.pooja.temple_id),
        ) ?? null,
);
const serviceOption = computed(
    () =>
        templeOption.value?.services.find(
            (s) => s.id === Number(form.pooja.service_id),
        ) ?? null,
);
/** Calendar date of a trip day for the chosen departure (day 1 is the departure date). */
const tripDayDate = (day: number) => {
    if (!departure.value) {
        return null;
    }

    const start = new Date(`${departure.value.starts_on}T00:00:00`);
    start.setDate(start.getDate() + day - 1);

    return date(
        `${start.getFullYear()}-${String(start.getMonth() + 1).padStart(2, '0')}-${String(start.getDate()).padStart(2, '0')}`,
        { weekday: 'short', day: 'numeric', month: 'short' },
    );
};
const venueOptions = computed(() => [
    {
        value: 'temple' as const,
        label: t('At or near the temple'),
        hint: t(
            'The priest meets your group at the temple town and confirms the exact spot — temple rules vary.',
        ),
    },
    {
        value: 'stay' as const,
        label: t('Where you stay near the temple'),
        hint: t(
            'The priest comes to your hotel or guest house. Share the address after you get the offer.',
        ),
    },
]);
const poojaAvailable = computed(() =>
    props.poojaOptions.some((o) => o.services.length),
);

const step = (field: 'adults' | 'children', delta: number) => {
    const min = field === 'adults' ? 1 : 0;
    form[field] = Math.max(min, Math.min(30, Number(form[field] || 0) + delta));
};

const addTraveller = () => form.travellers.push({ name: '', age: '' });
const removeTraveller = (index: number) => form.travellers.splice(index, 1);

const signInHref = computed(() =>
    localePath(
        locale.value,
        `/sign-in?return=${encodeURIComponent(withBasePath(page.url.split('?')[0]))}`,
    ),
);

const send = () => {
    form.transform((data) => ({
        ...data,
        pooja: data.add_pooja
            ? {
                  ...data.pooja,
                  provider_id:
                      data.pooja.provider_id === ''
                          ? null
                          : data.pooja.provider_id,
              }
            : null,
    })).post(requestRoute.url({ locale: locale.value, slug: props.slug }), {
        preserveScroll: true,
    });
};
</script>

<template>
    <div
        id="request"
        class="scroll-mt-28 rounded-2xl border border-gold/30 bg-card p-5 shadow-lg shadow-black/20"
    >
        <h2 class="text-lg font-bold">{{ t('Request this trip') }}</h2>
        <p class="mt-1 text-sm text-muted-foreground">
            {{
                t(
                    'No payment now. The operator confirms seats and sends an exact offer; you pay only after accepting it.',
                )
            }}
        </p>

        <div
            v-if="!open.length"
            class="mt-4 rounded-xl bg-muted/50 p-4 text-sm"
        >
            {{ t('No departures are open right now. Please check back soon.') }}
        </div>

        <div v-else-if="!requester" class="mt-4 grid gap-3">
            <p class="text-sm">
                {{
                    t(
                        'Sign in to request a departure and track the offer in your bookings.',
                    )
                }}
            </p>
            <Link
                :href="signInHref"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-primary px-4 font-semibold text-primary-foreground"
            >
                <LogIn class="size-4" aria-hidden="true" />
                {{ t('Sign in to request') }}
            </Link>
        </div>

        <form v-else class="mt-4 grid gap-4" novalidate @submit.prevent="send">
            <div class="grid gap-1.5">
                <label for="trip-departure" class="text-sm font-medium">{{
                    t('Departure')
                }}</label>
                <select
                    id="trip-departure"
                    v-model="form.departure_id"
                    class="ta-input"
                >
                    <option v-for="d in open" :key="d.id" :value="d.id">
                        {{ date(d.starts_on) }} · {{ d.departure_city ?? '' }} ·
                        {{ t(':count seats left', { count: d.seats_left }) }}
                    </option>
                </select>
                <p
                    v-if="form.errors.departure_id"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ form.errors.departure_id }}
                </p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div
                    v-for="field in ['adults', 'children'] as const"
                    :key="field"
                    class="grid gap-1.5"
                >
                    <span
                        :id="`trip-${field}-label`"
                        class="text-sm font-medium"
                        >{{
                            field === 'adults'
                                ? t('Adults')
                                : t('Children (5–11)')
                        }}</span
                    >
                    <div
                        class="flex items-center gap-1"
                        role="group"
                        :aria-labelledby="`trip-${field}-label`"
                    >
                        <button
                            type="button"
                            class="grid size-10 place-items-center rounded-lg border border-border"
                            :aria-label="t('Fewer')"
                            @click="step(field, -1)"
                        >
                            <Minus class="size-4" aria-hidden="true" />
                        </button>
                        <input
                            v-model.number="form[field]"
                            type="number"
                            min="0"
                            max="30"
                            class="ta-input h-10 text-center"
                            :aria-labelledby="`trip-${field}-label`"
                        />
                        <button
                            type="button"
                            class="grid size-10 place-items-center rounded-lg border border-border"
                            :aria-label="t('More')"
                            @click="step(field, 1)"
                        >
                            <Plus class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                    <p
                        v-if="form.errors[field]"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        {{ form.errors[field] }}
                    </p>
                </div>
            </div>

            <div class="grid gap-1.5">
                <label for="trip-seniors" class="text-sm font-medium">{{
                    t('Of the adults, senior citizens (60+)')
                }}</label>
                <input
                    id="trip-seniors"
                    v-model.number="form.seniors"
                    type="number"
                    min="0"
                    :max="form.adults"
                    class="ta-input"
                />
                <p
                    v-if="form.errors.seniors"
                    class="text-sm text-vermilion"
                    role="alert"
                >
                    {{ form.errors.seniors }}
                </p>
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">
                    {{ t('Care needs (optional)') }}
                </legend>
                <label
                    v-for="need in needs"
                    :key="need.value"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.needs"
                        type="checkbox"
                        :value="need.value"
                        class="size-4 accent-gold"
                    />
                    {{ need.label }}
                </label>
            </fieldset>

            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">
                    {{ t('Travellers') }}
                </legend>
                <p class="-mt-1 text-xs text-muted-foreground">
                    {{
                        t(
                            'Names and ages are shared with the operator only after your trip is confirmed.',
                        )
                    }}
                </p>
                <div
                    v-for="(traveller, index) in form.travellers"
                    :key="index"
                    class="flex items-center gap-2"
                >
                    <label :for="`traveller-${index}`" class="sr-only">{{
                        t('Traveller :number name', { number: index + 1 })
                    }}</label>
                    <input
                        :id="`traveller-${index}`"
                        v-model="traveller.name"
                        class="ta-input flex-1"
                        maxlength="120"
                        :placeholder="t('Full name')"
                    />
                    <label :for="`traveller-age-${index}`" class="sr-only">{{
                        t('Age')
                    }}</label>
                    <input
                        :id="`traveller-age-${index}`"
                        v-model="traveller.age"
                        type="number"
                        min="0"
                        max="110"
                        class="ta-input w-20"
                        :placeholder="t('Age')"
                    />
                    <button
                        type="button"
                        class="grid size-10 shrink-0 place-items-center rounded-lg text-muted-foreground hover:text-foreground"
                        :aria-label="t('Remove traveller')"
                        @click="removeTraveller(index)"
                    >
                        <Trash2 class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <button
                    v-if="form.travellers.length < seats"
                    type="button"
                    class="inline-flex items-center gap-1.5 justify-self-start text-sm font-medium text-gold"
                    @click="addTraveller"
                >
                    <UserPlus class="size-4" aria-hidden="true" />
                    {{ t('Add traveller') }}
                </button>
            </fieldset>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <label for="trip-contact" class="text-sm font-medium">{{
                        t('Lead traveller')
                    }}</label>
                    <input
                        id="trip-contact"
                        v-model="form.contact_name"
                        class="ta-input"
                        maxlength="120"
                        autocomplete="name"
                    />
                    <p
                        v-if="form.errors.contact_name"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        {{ form.errors.contact_name }}
                    </p>
                </div>
                <div class="grid gap-1.5">
                    <label for="trip-phone" class="text-sm font-medium">{{
                        t('Mobile number')
                    }}</label>
                    <input
                        id="trip-phone"
                        v-model="form.contact_phone"
                        class="ta-input"
                        type="tel"
                        autocomplete="tel"
                    />
                    <p
                        v-if="form.errors.contact_phone"
                        class="text-sm text-vermilion"
                        role="alert"
                    >
                        {{ form.errors.contact_phone }}
                    </p>
                </div>
            </div>

            <div
                v-if="poojaAvailable"
                class="grid gap-3 rounded-xl border border-border p-3"
            >
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input
                        v-model="form.add_pooja"
                        type="checkbox"
                        class="size-4 accent-gold"
                    />
                    {{ t('Add a pooja at the temple') }}
                </label>
                <template v-if="form.add_pooja">
                    <p class="text-xs text-muted-foreground">
                        {{
                            t(
                                'A verified priest performs it near the temple. It is a separate linked booking with its own offer and payment.',
                            )
                        }}
                    </p>
                    <div class="grid gap-1.5">
                        <label for="pooja-temple" class="text-sm font-medium">{{
                            t('Temple')
                        }}</label>
                        <select
                            id="pooja-temple"
                            v-model="form.pooja.temple_id"
                            class="ta-input"
                            @change="form.pooja.service_id = ''"
                        >
                            <option
                                v-for="option in poojaOptions.filter(
                                    (o) => o.services.length,
                                )"
                                :key="option.temple_id"
                                :value="option.temple_id"
                            >
                                {{ option.temple }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-1.5">
                        <label
                            for="pooja-service"
                            class="text-sm font-medium"
                            >{{ t('Pooja') }}</label
                        >
                        <select
                            id="pooja-service"
                            v-model="form.pooja.service_id"
                            class="ta-input"
                            @change="form.pooja.provider_id = ''"
                        >
                            <option value="">{{ t('Choose a pooja') }}</option>
                            <option
                                v-for="service in templeOption?.services ?? []"
                                :key="service.id"
                                :value="service.id"
                            >
                                {{ service.title }} · {{ service.price_label }}
                            </option>
                        </select>
                        <p
                            v-if="form.errors['pooja.service_id']"
                            class="text-sm text-vermilion"
                            role="alert"
                        >
                            {{ form.errors['pooja.service_id'] }}
                        </p>
                    </div>
                    <fieldset class="grid gap-2">
                        <legend class="mb-1.5 text-sm font-medium">
                            {{ t('Where should the pooja happen?') }}
                        </legend>
                        <label
                            v-for="venue in venueOptions"
                            :key="venue.value"
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition focus-within:ring-[3px] focus-within:ring-ring/50"
                            :class="
                                form.pooja.venue === venue.value
                                    ? 'border-gold/60 bg-gold/8'
                                    : 'border-border hover:border-primary/40'
                            "
                        >
                            <input
                                v-model="form.pooja.venue"
                                type="radio"
                                name="pooja-venue"
                                :value="venue.value"
                                class="mt-0.5 size-4 accent-gold"
                            />
                            <span class="grid gap-0.5">
                                <span class="text-sm font-medium">{{
                                    venue.label
                                }}</span>
                                <span class="text-xs text-muted-foreground">{{
                                    venue.hint
                                }}</span>
                            </span>
                        </label>
                        <p class="text-xs text-muted-foreground">
                            {{
                                t(
                                    'Trip poojas are never performed at your home address. The priest’s offer confirms the place, time and price before you pay.',
                                )
                            }}
                        </p>
                    </fieldset>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <label
                                for="pooja-priest"
                                class="text-sm font-medium"
                                >{{ t('Priest') }}</label
                            >
                            <select
                                id="pooja-priest"
                                v-model="form.pooja.provider_id"
                                class="ta-input"
                            >
                                <option value="">
                                    {{ t('Let Temple Astro choose') }}
                                </option>
                                <option
                                    v-for="priest in serviceOption?.priests ??
                                    []"
                                    :key="priest.id"
                                    :value="priest.id"
                                >
                                    {{ priest.name }}
                                </option>
                            </select>
                        </div>
                        <div class="grid gap-1.5">
                            <label
                                for="pooja-day"
                                class="text-sm font-medium"
                                >{{ t('On day') }}</label
                            >
                            <select
                                id="pooja-day"
                                v-model.number="form.pooja.day"
                                class="ta-input"
                            >
                                <option
                                    v-for="day in durationDays"
                                    :key="day"
                                    :value="day"
                                >
                                    {{ t('Day :day', { day })
                                    }}<template v-if="tripDayDate(day)">
                                        · {{ tripDayDate(day) }}</template
                                    >
                                </option>
                            </select>
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <label for="pooja-gotra" class="text-sm font-medium">{{
                            t('Gotra (optional)')
                        }}</label>
                        <input
                            id="pooja-gotra"
                            v-model="form.pooja.gotra"
                            class="ta-input"
                            maxlength="80"
                        />
                    </div>
                </template>
            </div>

            <div class="grid gap-1.5">
                <label for="trip-notes" class="text-sm font-medium">{{
                    t('Anything the operator should know?')
                }}</label>
                <textarea
                    id="trip-notes"
                    v-model="form.notes"
                    rows="3"
                    maxlength="1500"
                    class="ta-input py-2"
                />
            </div>

            <label class="flex items-start gap-2 text-sm">
                <input
                    v-model="form.consent"
                    type="checkbox"
                    class="mt-0.5 size-4 accent-gold"
                />
                <span>{{
                    t(
                        'I may share these travellers’ details for this trip, and I understand darshan and seva tickets are booked separately on the temple’s official channel.',
                    )
                }}</span>
            </label>
            <p
                v-if="form.errors.consent"
                class="-mt-2 text-sm text-vermilion"
                role="alert"
            >
                {{ form.errors.consent }}
            </p>

            <div class="rounded-xl bg-muted/40 p-3 text-sm" aria-live="polite">
                <div class="flex items-center justify-between">
                    <span>{{
                        t('Estimated fare (:seats seats)', { seats })
                    }}</span>
                    <span class="text-lg font-bold text-gold">{{
                        money(estimate)
                    }}</span>
                </div>
                <p
                    v-if="form.add_pooja && serviceOption"
                    class="mt-2 flex items-center justify-between gap-3 border-t border-border/60 pt-2"
                >
                    <span class="min-w-0"
                        >{{ t('Pooja (separate offer)') }}:
                        {{ serviceOption.title }}</span
                    >
                    <span class="shrink-0 font-semibold">{{
                        serviceOption.price_label
                    }}</span>
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ t('Taxes and any pooja are added in the exact offer.') }}
                </p>
            </div>

            <p
                v-if="domainError"
                class="rounded-lg bg-vermilion/10 p-3 text-sm text-vermilion"
                role="alert"
            >
                {{ domainError }}
            </p>

            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-primary px-4 font-semibold text-primary-foreground disabled:opacity-60"
            >
                <Spinner v-if="form.processing" />
                <Send v-else class="size-4" aria-hidden="true" />
                {{ t('Send trip request') }}
            </button>
        </form>
    </div>
</template>
