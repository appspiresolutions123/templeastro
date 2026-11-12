<script setup lang="ts">
/*
 * Partner first sign-in: replace the temporary password issued by an admin. Labels are
 * bilingual (English with Telugu below) because a new partner may not have picked a
 * language yet.
 */
import { Form, Head, Link } from '@inertiajs/vue3';
import { KeyRound, LogOut } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { translate } from '@/composables/useTrans';
import { logout } from '@/routes';
import { update } from '@/routes/password/change';

defineOptions({
    layout: {
        title: 'Choose your own password',
        description: translate('te', 'Choose your own password'),
    },
});

defineProps<{
    email: string;
    passwordRules: string;
}>();

const te = (key: string) => translate('te', key);
</script>

<template>
    <Head title="Choose your own password" />

    <div
        class="mb-5 rounded-xl border border-gold/30 bg-gold/10 px-4 py-3 text-sm"
        role="note"
    >
        <p>
            You signed in with a temporary password from the Temple Astro team.
            Set a password only you know before you continue.
        </p>
        <p class="mt-1 text-muted-foreground" lang="te">
            {{
                te(
                    'You signed in with a temporary password from the Temple Astro team. Set a password only you know before you continue.',
                )
            }}
        </p>
    </div>

    <Form
        v-bind="update.form()"
        :reset-on-success="['password', 'password_confirmation']"
        :reset-on-error="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="grid gap-5"
    >
        <p class="text-sm text-muted-foreground">
            Signed in as
            <span class="text-muted-foreground/80" lang="te"
                >({{ te('Signed in as') }})</span
            >:
            <span class="block font-medium break-all text-foreground">{{
                email
            }}</span>
        </p>

        <div class="grid gap-2">
            <Label for="password" class="flex flex-col items-start gap-0.5">
                <span>New password</span>
                <span
                    class="text-xs font-normal text-muted-foreground"
                    lang="te"
                    >{{ te('New password') }}</span
                >
            </Label>
            <PasswordInput
                id="password"
                name="password"
                autocomplete="new-password"
                class="h-11"
                autofocus
                required
                :passwordrules="passwordRules"
                :aria-invalid="!!errors.password"
                aria-describedby="password-hint password-error"
            />
            <p id="password-hint" class="text-xs text-muted-foreground">
                Use a long password you do not use anywhere else, not the
                temporary one.
                <span class="mt-0.5 block" lang="te">{{
                    te(
                        'Use a long password you do not use anywhere else, not the temporary one.',
                    )
                }}</span>
            </p>
            <InputError id="password-error" :message="errors.password" />
        </div>

        <div class="grid gap-2">
            <Label
                for="password_confirmation"
                class="flex flex-col items-start gap-0.5"
            >
                <span>Confirm new password</span>
                <span
                    class="text-xs font-normal text-muted-foreground"
                    lang="te"
                    >{{ te('Confirm new password') }}</span
                >
            </Label>
            <PasswordInput
                id="password_confirmation"
                name="password_confirmation"
                autocomplete="new-password"
                class="h-11"
                required
                :passwordrules="passwordRules"
            />
            <InputError :message="errors.password_confirmation" />
        </div>

        <p class="text-xs text-muted-foreground">
            Other devices are signed out when you save.
            <span lang="te">{{
                te('Other devices are signed out when you save.')
            }}</span>
        </p>

        <Button
            type="submit"
            class="h-auto min-h-11 w-full flex-col gap-0 py-2"
            :disabled="processing"
            data-test="change-password-button"
        >
            <span class="inline-flex items-center gap-2">
                <Spinner v-if="processing" />
                <KeyRound v-else class="size-4" aria-hidden="true" />
                Save password and continue
            </span>
            <span class="text-xs font-normal opacity-80" lang="te">{{
                te('Save password and continue')
            }}</span>
        </Button>
    </Form>

    <Link
        :href="logout()"
        as="button"
        class="mx-auto mt-5 flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground hover:underline"
    >
        <LogOut class="size-4" aria-hidden="true" />
        Sign out · <span lang="te">{{ te('Sign out') }}</span>
    </Link>
</template>
