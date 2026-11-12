<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { BellPlus, BellRing, PauseCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldError from '@/components/account/FieldError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/composables/useTrans';
import { withBasePath } from '@/lib/basePath';
import { localePath } from '@/lib/links';
import { store } from '@/routes/account/reminders';
import type { ReminderLead, ReminderStatus } from '@/types/engagement';

const props = withDefaults(
    defineProps<{
        kind: 'festival' | 'panchangam';
        reminder: ReminderStatus | null;
        festivalSlug?: string | null;
        citySlug?: string | null;
        subjectName: string;
        disabled?: boolean;
    }>(),
    { festivalSlug: null, citySlug: null, disabled: false },
);

const page = usePage();
const { t, locale } = useTrans();

const open = ref(false);
const signedIn = computed(() => page.props.auth?.user != null);
const signInUrl = computed(() =>
    localePath(
        locale.value,
        `/sign-in?return=${encodeURIComponent(withBasePath(page.url))}`,
    ),
);
const manageUrl = computed(() =>
    localePath(locale.value, '/account/preferences#reminders'),
);

const form = useForm<{
    kind: string;
    festival: string | null;
    city: string | null;
    lead: ReminderLead;
    consent: boolean;
}>({
    kind: props.kind,
    festival: props.festivalSlug,
    city: props.citySlug,
    lead: props.kind === 'festival' ? 'day_before' : 'morning_of',
    consent: false,
});

const submit = () =>
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset('consent');
        },
    });

const headline = computed(() =>
    props.kind === 'festival'
        ? t('Get an email reminder for :name', { name: props.subjectName })
        : t('Get the daily Panchangam for :city by email', {
              city: props.subjectName,
          }),
);
</script>

<template>
    <div class="rounded-2xl border border-border bg-card p-5">
        <div class="flex items-start gap-3">
            <BellRing
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold">{{ headline }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        kind === 'festival'
                            ? t(
                                  'Optional. We email you the day before or on the morning of the next reviewed date.',
                              )
                            : t(
                                  'Optional. Each morning we email tithi, nakshatra, sunrise and Rahu kalam when a reviewed record is published.',
                              )
                    }}
                </p>
            </div>
        </div>

        <div class="mt-4">
            <template v-if="!signedIn">
                <Link
                    :href="signInUrl"
                    class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                >
                    <BellPlus class="size-4" aria-hidden="true" />
                    {{ t('Sign in to set a reminder') }}
                </Link>
            </template>

            <template v-else-if="reminder">
                <p
                    class="inline-flex items-center gap-2 text-sm font-medium"
                    :class="
                        reminder.active
                            ? 'text-success'
                            : 'text-muted-foreground'
                    "
                    role="status"
                >
                    <BellRing
                        v-if="reminder.active"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <PauseCircle v-else class="size-4" aria-hidden="true" />
                    {{
                        reminder.active
                            ? t('Reminder is on')
                            : t('Reminder is paused')
                    }}
                </p>
                <Link
                    :href="manageUrl"
                    class="mt-2 block text-sm text-info underline"
                    >{{ t('Manage reminders') }}</Link
                >
            </template>

            <template v-else-if="disabled">
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Reminders open once the next reviewed date is published.',
                        )
                    }}
                </p>
            </template>

            <template v-else>
                <Button
                    v-if="!open"
                    type="button"
                    class="h-11 rounded-xl"
                    :aria-expanded="open"
                    @click="open = true"
                >
                    <BellPlus class="size-4" aria-hidden="true" />
                    {{ t('Remind me') }}
                </Button>

                <form
                    v-else
                    class="grid gap-3"
                    novalidate
                    @submit.prevent="submit"
                >
                    <fieldset v-if="kind === 'festival'">
                        <legend class="mb-1.5 text-sm font-medium">
                            {{ t('When should we email you?') }}
                        </legend>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="option in [
                                    {
                                        value: 'day_before',
                                        label: t('The day before'),
                                    },
                                    {
                                        value: 'morning_of',
                                        label: t('On the morning'),
                                    },
                                ]"
                                :key="option.value"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border border-border px-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary/10"
                            >
                                <input
                                    v-model="form.lead"
                                    type="radio"
                                    name="lead"
                                    :value="option.value"
                                    class="accent-primary"
                                />
                                {{ option.label }}
                            </label>
                        </div>
                    </fieldset>

                    <label class="flex items-start gap-2 text-sm">
                        <input
                            v-model="form.consent"
                            type="checkbox"
                            class="mt-0.5 size-4 rounded border-input accent-primary"
                            aria-describedby="reminder-consent-help"
                        />
                        <span>{{
                            t(
                                'I agree to receive these reminder emails. I can pause or delete them any time in my account.',
                            )
                        }}</span>
                    </label>
                    <p
                        id="reminder-consent-help"
                        class="text-xs text-muted-foreground"
                    >
                        {{
                            t(
                                'Reminders are separate from booking notices and offers. We record your consent and never share it.',
                            )
                        }}
                    </p>
                    <FieldError
                        id="reminder-consent-error"
                        :message="form.errors.consent"
                    />
                    <FieldError
                        id="reminder-domain-error"
                        :message="
                            (form.errors as Record<string, string>).domain
                        "
                    />

                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            class="h-11 rounded-xl"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="form.processing" />
                            {{ t('Turn on reminder') }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="h-11 rounded-xl"
                            @click="open = false"
                        >
                            {{ t('Cancel') }}
                        </Button>
                    </div>
                </form>
            </template>
        </div>
    </div>
</template>
