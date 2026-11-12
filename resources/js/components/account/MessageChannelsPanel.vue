<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    Mail,
    MessageCircle,
    MessageSquareText,
    Smartphone,
} from '@lucide/vue';
import FieldError from '@/components/account/FieldError.vue';
import ToggleSwitch from '@/components/account/ToggleSwitch.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { messaging as messagingRoute } from '@/routes/account/preferences';
import type { MessagingState } from '@/types/engagement';

const props = defineProps<{ messaging: MessagingState }>();

const { t } = useTrans();
const { date } = useFormat();

const form = useForm({
    phone: props.messaging.phone ?? '',
    sms: props.messaging.sms.enabled,
    whatsapp: props.messaging.whatsapp.enabled,
});

const save = () =>
    form
        .transform((data) => ({ ...data, phone: data.phone || null }))
        .put(messagingRoute.url(), { preserveScroll: true });
</script>

<template>
    <section
        id="messages"
        aria-labelledby="messages-heading"
        class="scroll-mt-28 rounded-2xl border border-border bg-card"
    >
        <form novalidate @submit.prevent="save">
            <div class="flex gap-3 p-5 sm:p-6">
                <MessageSquareText
                    class="mt-0.5 size-5 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                    <h2 id="messages-heading" class="text-base font-semibold">
                        {{ t('How we message you') }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            t(
                                'Service notices and the reminders you set up always come by email. You can also get them by SMS or WhatsApp — both are optional and you can stop any time.',
                            )
                        }}
                    </p>

                    <p
                        class="mt-4 flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <Mail class="size-4 text-gold" aria-hidden="true" />
                        {{ t('Email: always on for service notices') }}
                    </p>

                    <div class="mt-4 max-w-sm">
                        <Label
                            for="messaging-phone"
                            class="mb-1.5 flex items-center gap-2"
                            ><Smartphone
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            {{ t('Mobile number') }}</Label
                        >
                        <Input
                            id="messaging-phone"
                            v-model="form.phone"
                            type="tel"
                            inputmode="tel"
                            autocomplete="tel"
                            maxlength="20"
                            class="h-11 rounded-xl"
                            placeholder="+91 98480 12345"
                            :aria-invalid="!!form.errors.phone || undefined"
                            aria-describedby="messaging-phone-help messaging-phone-error"
                        />
                        <p
                            id="messaging-phone-help"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{
                                t(
                                    'The same number as in your profile. Used only for the messages you turn on here and for coordinating your bookings.',
                                )
                            }}
                        </p>
                        <FieldError
                            id="messaging-phone-error"
                            :message="form.errors.phone"
                        />
                    </div>
                </div>
            </div>

            <ul class="divide-y divide-border border-t border-border">
                <li
                    v-for="channel in [
                        {
                            key: 'sms' as const,
                            label: t('SMS (optional)'),
                            help: t(
                                'Short text messages with the key details and a link to your account.',
                            ),
                            icon: MessageSquareText,
                        },
                        {
                            key: 'whatsapp' as const,
                            label: t('WhatsApp (optional)'),
                            help: t(
                                'The same notices on WhatsApp, from the Temple Astro business number.',
                            ),
                            icon: MessageCircle,
                        },
                    ]"
                    :key="channel.key"
                    class="flex items-start justify-between gap-4 px-5 py-4 sm:px-6"
                >
                    <div class="flex gap-3">
                        <component
                            :is="channel.icon"
                            class="mt-0.5 size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        <div>
                            <Label
                                :for="`messaging-${channel.key}`"
                                class="font-semibold"
                                >{{ channel.label }}</Label
                            >
                            <p
                                :id="`messaging-${channel.key}-help`"
                                class="mt-0.5 text-sm text-muted-foreground"
                            >
                                {{ channel.help }}
                            </p>
                            <p
                                v-if="messaging[channel.key].updated_at"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{
                                    t('Last changed :date', {
                                        date: date(
                                            messaging[channel.key]
                                                .updated_at as string,
                                        ),
                                    })
                                }}
                            </p>
                        </div>
                    </div>
                    <ToggleSwitch
                        :id="`messaging-${channel.key}`"
                        v-model="form[channel.key]"
                        :described-by="`messaging-${channel.key}-help`"
                    />
                </li>
            </ul>

            <div
                class="flex flex-wrap items-center gap-3 border-t border-border px-5 py-4 sm:px-6"
            >
                <Button
                    type="submit"
                    class="h-11 rounded-xl"
                    :disabled="form.processing || !form.isDirty"
                >
                    <Spinner v-if="form.processing" />
                    {{ t('Save message choices') }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'Turning SMS or WhatsApp on records your consent. Pilot build: these channels are simulated and nothing is sent to your phone.',
                        )
                    }}
                </p>
            </div>
        </form>
    </section>
</template>
