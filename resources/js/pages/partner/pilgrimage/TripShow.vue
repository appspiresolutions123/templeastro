<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, Lock, Phone, Send, Users } from '@lucide/vue';
import { ref } from 'vue';
import {
    acknowledge,
    offer,
} from '@/actions/App/Http/Controllers/Partner/Pilgrimage/TripController';
import Panel from '@/components/admin/ops/Panel.vue';
import DarshanNotice from '@/components/pilgrimage/DarshanNotice.vue';
import OfferForm from '@/components/pilgrimage/OfferForm.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { OperatorTripDetail } from '@/types/pilgrimage';

const props = defineProps<{ trip: OperatorTripDetail }>();

const { t } = useTrans();
const { date, dateTime } = useFormat();

const acknowledging = ref(false);
const ack = () =>
    router.post(
        acknowledge.url(props.trip.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (acknowledging.value = true),
            onFinish: () => (acknowledging.value = false),
        },
    );

const goToOffer = () =>
    document
        .getElementById('offer')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
</script>

<template>
    <Head :title="trip.reference" />

    <div class="flex flex-col gap-6">
        <div>
            <Button variant="ghost" size="sm" as-child>
                <Link href="/partner/trips"
                    ><ArrowLeft aria-hidden="true" />
                    {{ t('Trip requests') }}</Link
                >
            </Button>
        </div>
        <PartnerPageHeader
            :eyebrow="trip.reference"
            :title="trip.package"
            :description="t('Departure :date', { date: date(trip.departure) })"
        >
            <template #actions>
                <StatusBadge
                    class="self-center"
                    :tone="trip.tone"
                    :label="trip.status_label"
                />
                <Button v-if="trip.can_offer" @click="goToOffer"
                    ><Send aria-hidden="true" />
                    {{
                        trip.latest_offer
                            ? t('Revise the offer')
                            : t('Send the exact offer')
                    }}</Button
                >
                <Button
                    v-if="trip.can_acknowledge"
                    :disabled="acknowledging"
                    @click="ack"
                    ><CheckCircle2 aria-hidden="true" />
                    {{ t('Acknowledge trip') }}</Button
                >
            </template>
        </PartnerPageHeader>

        <InfoCallout
            v-if="trip.can_acknowledge"
            tone="gold"
            :title="t('Please acknowledge this confirmed trip')"
        >
            <p>
                {{
                    t(
                        'The devotee has paid. Acknowledge so the Temple Astro team knows you will run it.',
                    )
                }}
            </p>
        </InfoCallout>
        <p
            v-else-if="trip.acknowledged_at"
            class="flex items-center gap-2 text-sm text-success"
        >
            <CheckCircle2 class="inline size-4" aria-hidden="true" />
            {{
                t('You acknowledged this trip on :date.', {
                    date: dateTime(trip.acknowledged_at),
                })
            }}
        </p>

        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <div class="flex min-w-0 flex-col gap-6">
                <Panel :title="t('Group')">
                    <dl class="grid gap-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Adults') }}
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.adults }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Children') }}
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.children }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Senior citizens (among the adults)') }}
                            </dt>
                            <dd class="text-lg font-semibold">
                                {{ trip.seniors }}
                            </dd>
                        </div>
                        <div class="sm:col-span-3" v-if="trip.needs.length">
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Care needs') }}
                            </dt>
                            <dd>{{ trip.needs.join(' · ') }}</dd>
                        </div>
                        <div class="sm:col-span-3" v-if="trip.notes">
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Notes from the devotee') }}
                            </dt>
                            <dd class="whitespace-pre-line">
                                {{ trip.notes }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="trip.pooja_note"
                        class="mt-4 rounded-lg bg-gold/10 px-3 py-2 text-sm"
                    >
                        {{ trip.pooja_note }}
                    </p>
                </Panel>

                <Panel :title="t('Travellers')">
                    <template v-if="trip.details_shared">
                        <p class="flex items-center gap-2 text-sm">
                            <Users
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{
                                t('Lead traveller: :name', {
                                    name: trip.contact_first_name ?? '—',
                                })
                            }}
                        </p>
                        <p
                            v-if="trip.contact_phone"
                            class="mt-1 flex items-center gap-2 text-sm"
                        >
                            <Phone
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            <a
                                :href="`tel:${trip.contact_phone}`"
                                class="underline"
                                >{{ trip.contact_phone }}</a
                            >
                        </p>
                        <p
                            v-else-if="trip.phone_hidden_reason"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ trip.phone_hidden_reason }}
                        </p>
                        <ul
                            v-if="trip.travellers.length"
                            class="mt-3 grid gap-1 text-sm"
                        >
                            <li
                                v-for="(traveller, index) in trip.travellers"
                                :key="index"
                            >
                                {{ index + 1 }}. {{ traveller.name
                                }}<template v-if="traveller.age !== null">
                                    ({{ traveller.age }})</template
                                >
                            </li>
                        </ul>
                    </template>
                    <p
                        v-else
                        class="flex items-start gap-2 text-sm text-muted-foreground"
                    >
                        <Lock
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                'Names and contact details are shared once the devotee pays and the trip is confirmed.',
                            )
                        }}
                    </p>
                </Panel>

                <Panel
                    v-if="trip.can_offer"
                    id="offer"
                    :title="
                        trip.latest_offer
                            ? t('Revise the offer')
                            : t('Send the exact offer')
                    "
                    :description="
                        t(
                            'The devotee sees each line and pays the total through Temple Astro.',
                        )
                    "
                >
                    <OfferForm
                        :suggestion="trip.suggestion"
                        :action="offer.url(trip.id)"
                        :revising="!!trip.latest_offer"
                    />
                </Panel>
            </div>

            <div class="flex flex-col gap-6">
                <Panel v-if="trip.departure_detail" :title="t('Departure')">
                    <dl class="grid gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Date') }}
                            </dt>
                            <dd>
                                {{ date(trip.departure_detail.starts_on) }} ·
                                {{ trip.departure_detail.reporting_time }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Boarding') }}
                            </dt>
                            <dd>
                                {{ trip.departure_detail.departure_city
                                }}<template
                                    v-if="trip.departure_detail.boarding_point"
                                >
                                    ·
                                    {{
                                        trip.departure_detail.boarding_point
                                    }}</template
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                {{ t('Seats left') }}
                            </dt>
                            <dd>
                                {{ trip.departure_detail.seats_left }} /
                                {{ trip.departure_detail.seats_total }}
                            </dd>
                        </div>
                    </dl>
                </Panel>
                <Panel
                    v-if="trip.latest_offer"
                    :title="
                        t('Latest offer (v:version)', {
                            version: trip.latest_offer.version,
                        })
                    "
                >
                    <ul class="grid gap-1 text-sm">
                        <li
                            v-for="line in trip.latest_offer.lines"
                            :key="line.label"
                            class="flex justify-between"
                        >
                            <span>{{ line.label }}</span
                            ><span>{{ line.formatted }}</span>
                        </li>
                        <li
                            class="mt-1 flex justify-between border-t border-border pt-1 font-semibold"
                        >
                            <span>{{ t('Total') }}</span
                            ><span>{{ trip.latest_offer.total }}</span>
                        </li>
                    </ul>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{
                            trip.latest_offer.is_expired
                                ? t('Expired')
                                : t('Valid until :date', {
                                      date: dateTime(
                                          trip.latest_offer.expires_at,
                                      ),
                                  })
                        }}
                    </p>
                </Panel>
                <DarshanNotice compact />
            </div>
        </div>
    </div>
</template>
