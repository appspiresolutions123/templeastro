<script setup lang="ts">
/*
 * Partner passkeys: sign in with the phone's fingerprint, face or screen lock instead of typing a
 * password. Lists registered passkeys, adds one (WebAuthn via @laravel/passkeys) and removes one.
 */
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { router } from '@inertiajs/vue3';
import { Fingerprint, KeyRound, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import {
    destroy,
    index as registrationOptions,
    store,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import FormField from '@/components/admin/ops/FormField.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';

export type PartnerPasskey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at: string | null;
    last_used_at: string | null;
};

defineProps<{ passkeys: PartnerPasskey[] }>();

const { t } = useTrans();
const { date } = useFormat();
const ask = useConfirm();

/** A starting name such as "Chrome on Android", which the partner can change. */
const suggestedName = () => {
    const ua = navigator.userAgent;
    const browser = [
        { pattern: /Edg/, name: 'Edge' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;
    const device = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, device].filter(Boolean).join(' · ');
};

const adding = ref(false);
const name = ref('');
const removing = ref<number | null>(null);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    routes: { options: registrationOptions.url(), submit: store.url() },
    onSuccess: () => {
        adding.value = false;
        name.value = '';
        router.reload({ only: ['passkeys'] });
    },
});

const startAdding = () => {
    name.value = suggestedName();
    adding.value = true;
};

const save = async () => {
    if (name.value.trim()) {
        await register(name.value.trim());
    }
};

const remove = async (passkey: PartnerPasskey) => {
    if (
        !(await ask({
            title: t('Remove the passkey ":name"?', { name: passkey.name }),
            description: t(
                'You will no longer be able to sign in with it. Your password still works.',
            ),
            confirmLabel: t('Remove'),
        }))
    ) {
        return;
    }

    router.delete(destroy.url(passkey.id), {
        preserveScroll: true,
        onStart: () => (removing.value = passkey.id),
        onFinish: () => (removing.value = null),
    });
};
</script>

<template>
    <div class="grid gap-4">
        <ul
            v-if="passkeys.length"
            class="divide-y divide-border overflow-hidden rounded-xl border border-border"
        >
            <li
                v-for="passkey in passkeys"
                :key="passkey.id"
                class="flex items-center gap-3 px-4 py-3"
            >
                <span
                    class="grid size-9 shrink-0 place-items-center rounded-xl bg-muted"
                    aria-hidden="true"
                >
                    <KeyRound class="size-4 text-muted-foreground" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium">
                        {{ passkey.name }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t('Added :date', {
                                date: date(passkey.created_at),
                            })
                        }}
                        <template v-if="passkey.last_used_at">
                            ·
                            {{
                                t('Last used :date', {
                                    date: date(passkey.last_used_at),
                                })
                            }}</template
                        >
                    </p>
                </div>
                <Button
                    variant="ghost"
                    size="sm"
                    class="text-vermilion"
                    :disabled="removing === passkey.id"
                    @click="remove(passkey)"
                >
                    <Spinner v-if="removing === passkey.id" />
                    <Trash2 v-else aria-hidden="true" />
                    <span class="sr-only sm:not-sr-only">{{
                        t('Remove')
                    }}</span>
                </Button>
            </li>
        </ul>
        <p
            v-else
            class="flex items-center gap-2 rounded-xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
        >
            <Fingerprint class="size-4 shrink-0" aria-hidden="true" />
            {{ t('No passkeys yet.') }}
        </p>

        <p v-if="!isSupported" class="text-sm text-muted-foreground">
            {{
                t(
                    'This browser cannot create passkeys. Try the latest Chrome, Safari or Edge on your phone or computer.',
                )
            }}
        </p>

        <form
            v-else-if="adding"
            class="grid gap-3 rounded-xl border border-border bg-muted/20 p-4"
            novalidate
            @submit.prevent="save"
        >
            <FormField
                id="partner-passkey-name"
                :label="t('Name for this passkey')"
                :hint="
                    t(
                        'So you can recognise it later, e.g. My phone or Office laptop.',
                    )
                "
                required
                :error="error ? t(error) : undefined"
            >
                <Input
                    id="partner-passkey-name"
                    v-model="name"
                    maxlength="60"
                    autocomplete="off"
                />
            </FormField>
            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="isLoading || !name.trim()">
                    <Spinner v-if="isLoading" />
                    <Fingerprint v-else aria-hidden="true" />
                    {{ t('Create passkey') }}
                </Button>
                <Button type="button" variant="ghost" @click="adding = false">{{
                    t('Cancel')
                }}</Button>
            </div>
            <p class="text-xs text-muted-foreground">
                {{
                    t(
                        'Your browser will ask you to confirm with your fingerprint, face or screen lock.',
                    )
                }}
            </p>
        </form>

        <div v-else>
            <Button variant="outline" @click="startAdding">
                <Plus aria-hidden="true" /> {{ t('Add a passkey') }}
            </Button>
        </div>
    </div>
</template>
