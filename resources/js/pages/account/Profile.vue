<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { MailCheck, Terminal } from '@lucide/vue';
import { computed } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import FieldError from '@/components/account/FieldError.vue';
import NativeSelect from '@/components/account/NativeSelect.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard } from '@/routes/account';
import {
    cancel as cancelEmail,
    request as requestEmail,
    verify as verifyEmail,
} from '@/routes/account/email';
import { update } from '@/routes/account/profile';
import type { CitySummary } from '@/types/domain';

const props = defineProps<{
    profile: {
        name: string;
        email: string;
        phone: string | null;
        city_id: number | null;
        email_verified_at: string | null;
        member_since: string | null;
    };
    pendingEmail: { email: string; expires_at: string } | null;
}>();

const { t } = useTrans();
const { date, time } = useFormat();
const page = usePage();

const cities = computed(() => page.props.cities as CitySummary[]);
const devCode = computed(() =>
    props.pendingEmail ? (page.props.devLoginCode as string | null) : null,
);

const form = useForm({
    name: props.profile.name,
    phone: props.profile.phone ?? '',
    city_id: props.profile.city_id,
});
const emailForm = useForm({ new_email: '' });
const codeForm = useForm({ code: '' });

const save = () =>
    form
        .transform((data) => ({
            ...data,
            phone: data.phone || null,
            city_id: data.city_id || null,
        }))
        .put(update.url(), { preserveScroll: true });

const sendCode = () =>
    emailForm.post(requestEmail.url(), {
        preserveScroll: true,
        onSuccess: () => emailForm.reset(),
    });
const confirmCode = () =>
    codeForm.post(verifyEmail.url(), {
        preserveScroll: true,
        onFinish: () => codeForm.reset(),
    });
const cancelChange = () =>
    router.delete(cancelEmail.url(), { preserveScroll: true });
</script>

<template>
    <Head :title="t('Profile')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Profile')"
        :description="
            t('How we address you and reach you about your bookings.')
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Profile') },
        ]"
    />

    <div class="space-y-6">
        <form
            class="space-y-5 rounded-2xl border border-border bg-card p-5 sm:p-6"
            novalidate
            @submit.prevent="save"
        >
            <h2 class="text-lg font-semibold">{{ t('Your details') }}</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <Label for="name" class="mb-1.5">{{ t('Name') }}</Label>
                    <Input
                        id="name"
                        v-model="form.name"
                        autocomplete="name"
                        maxlength="80"
                        class="h-11 rounded-xl"
                        :aria-invalid="!!form.errors.name || undefined"
                        aria-describedby="name-error"
                    />
                    <FieldError id="name-error" :message="form.errors.name" />
                </div>
                <div>
                    <Label for="phone" class="mb-1.5">{{
                        t('Phone (optional)')
                    }}</Label>
                    <Input
                        id="phone"
                        v-model="form.phone"
                        type="tel"
                        autocomplete="tel"
                        inputmode="tel"
                        maxlength="20"
                        class="h-11 rounded-xl"
                        :aria-invalid="!!form.errors.phone || undefined"
                        aria-describedby="phone-help phone-error"
                    />
                    <p
                        id="phone-help"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'Used only to coordinate appointments. We do not verify it and never use it for marketing.',
                            )
                        }}
                    </p>
                    <FieldError id="phone-error" :message="form.errors.phone" />
                </div>
                <div>
                    <Label for="city" class="mb-1.5">{{
                        t('City (optional)')
                    }}</Label>
                    <NativeSelect
                        id="city"
                        v-model="form.city_id"
                        :invalid="!!form.errors.city_id"
                        aria-describedby="city-error"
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
                    <FieldError
                        id="city-error"
                        :message="form.errors.city_id"
                    />
                </div>
            </div>
            <Button
                type="submit"
                class="h-11 rounded-xl"
                :disabled="form.processing || !form.isDirty"
            >
                <Spinner v-if="form.processing" />
                {{ t('Save changes') }}
            </Button>
        </form>

        <section
            aria-labelledby="email-heading"
            class="space-y-4 rounded-2xl border border-border bg-card p-5 sm:p-6"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 id="email-heading" class="text-lg font-semibold">
                        {{ t('Sign-in email') }}
                    </h2>
                    <p class="mt-1 flex items-center gap-1.5 text-sm">
                        <MailCheck
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        <span class="font-medium">{{ profile.email }}</span>
                        <span
                            v-if="profile.email_verified_at"
                            class="text-muted-foreground"
                            >· {{ t('verified') }}</span
                        >
                    </p>
                </div>
                <p
                    v-if="profile.member_since"
                    class="text-xs text-muted-foreground"
                >
                    {{
                        t('Member since :date', {
                            date: date(profile.member_since),
                        })
                    }}
                </p>
            </div>

            <template v-if="!pendingEmail">
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'To change it, we send a code to the new address. After you confirm, we also notify your current address.',
                        )
                    }}
                </p>
                <form
                    class="flex flex-col gap-3 sm:flex-row sm:items-start"
                    novalidate
                    @submit.prevent="sendCode"
                >
                    <div class="flex-1">
                        <Label for="new_email" class="sr-only">{{
                            t('New email address')
                        }}</Label>
                        <Input
                            id="new_email"
                            v-model="emailForm.new_email"
                            type="email"
                            autocomplete="email"
                            :placeholder="t('New email address')"
                            class="h-11 rounded-xl"
                            :aria-invalid="
                                !!emailForm.errors.new_email || undefined
                            "
                            aria-describedby="new-email-error"
                        />
                        <FieldError
                            id="new-email-error"
                            :message="emailForm.errors.new_email"
                        />
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        class="h-11 rounded-xl"
                        :disabled="emailForm.processing || !emailForm.new_email"
                    >
                        <Spinner v-if="emailForm.processing" />
                        {{ t('Send code to new email') }}
                    </Button>
                </form>
            </template>

            <div
                v-else
                class="space-y-3 rounded-xl border border-gold/40 bg-gold/8 p-4"
            >
                <p class="text-sm">
                    {{
                        t(
                            'Enter the code we sent to :email. It expires at :time IST.',
                            {
                                email: pendingEmail.email,
                                time: time(pendingEmail.expires_at),
                            },
                        )
                    }}
                </p>
                <div
                    v-if="devCode"
                    class="flex items-center gap-2 rounded-lg border border-dashed border-warning/50 p-2 text-sm"
                    role="note"
                >
                    <Terminal class="size-4 text-warning" aria-hidden="true" />
                    <span
                        >{{ t('Local dev code') }}:
                        <span class="font-mono font-bold tracking-widest">{{
                            devCode
                        }}</span></span
                    >
                </div>
                <form
                    class="flex flex-col gap-3 sm:flex-row sm:items-start"
                    novalidate
                    @submit.prevent="confirmCode"
                >
                    <div>
                        <Label for="email_code" class="mb-1.5">{{
                            t('6-digit code')
                        }}</Label>
                        <Input
                            id="email_code"
                            v-model="codeForm.code"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            class="h-11 w-40 rounded-xl font-mono tracking-widest"
                            :aria-invalid="!!codeForm.errors.code || undefined"
                            aria-describedby="email-code-error"
                        />
                        <FieldError
                            id="email-code-error"
                            :message="codeForm.errors.code"
                        />
                    </div>
                    <div class="flex gap-2 sm:pt-6">
                        <Button
                            type="submit"
                            class="h-11 rounded-xl"
                            :disabled="
                                codeForm.processing ||
                                codeForm.code.length !== 6
                            "
                        >
                            <Spinner v-if="codeForm.processing" />
                            {{ t('Confirm new email') }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-11 rounded-xl"
                            @click="cancelChange"
                            >{{ t('Cancel') }}</Button
                        >
                    </div>
                </form>
            </div>
        </section>

        <InfoCallout tone="info">
            {{
                t(
                    'Lost access to your email? Contact support. For your safety we verify ownership before changing any account details.',
                )
            }}
        </InfoCallout>
    </div>
</template>
