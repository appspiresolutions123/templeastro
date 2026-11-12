<script setup lang="ts">
/*
 * Shows a partner's temporary password once, from the `partnerCredentials` flash set by
 * PartnerAccessController. Closing the dialog discards it; it cannot be shown again.
 */
import { usePage } from '@inertiajs/vue3';
import { Check, Copy, ShieldAlert } from '@lucide/vue';
import { ref, watch } from 'vue';
import type { PartnerCredentials } from '@/components/admin/ops/providers/types';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const page = usePage();
const open = ref(false);
const credentials = ref<PartnerCredentials | null>(null);
const copied = ref(false);

watch(
    () =>
        (page.flash as Record<string, unknown> | undefined)
            ?.partnerCredentials as PartnerCredentials | undefined,
    (value) => {
        if (value?.password) {
            credentials.value = value;
            copied.value = false;
            open.value = true;
        }
    },
    { immediate: true },
);

watch(open, (value) => {
    if (!value) {
        credentials.value = null;
    }
});

const copy = async () => {
    if (!credentials.value) {
        return;
    }

    try {
        await navigator.clipboard.writeText(
            `Sign in: ${credentials.value.login_url}\nEmail: ${credentials.value.email}\nTemporary password: ${credentials.value.password}\nYou will be asked to choose your own password after signing in.`,
        );
        copied.value = true;
    } catch {
        copied.value = false;
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Temporary password</DialogTitle>
                <DialogDescription>
                    Share these details with {{ credentials?.name }} over a
                    trusted channel. This is the only time the password is
                    shown.
                </DialogDescription>
            </DialogHeader>
            <dl v-if="credentials" class="grid gap-3 text-sm">
                <div>
                    <dt
                        class="text-xs tracking-wide text-muted-foreground uppercase"
                    >
                        Sign-in page
                    </dt>
                    <dd class="mt-0.5 break-all">
                        {{ credentials.login_url }}
                    </dd>
                </div>
                <div>
                    <dt
                        class="text-xs tracking-wide text-muted-foreground uppercase"
                    >
                        Email
                    </dt>
                    <dd class="mt-0.5 break-all">{{ credentials.email }}</dd>
                </div>
                <div>
                    <dt
                        class="text-xs tracking-wide text-muted-foreground uppercase"
                    >
                        Temporary password
                    </dt>
                    <dd
                        class="mt-0.5 rounded-md border border-border bg-muted/50 px-3 py-2 font-mono text-base tracking-wider select-all"
                        data-testid="partner-temporary-password"
                    >
                        {{ credentials.password }}
                    </dd>
                </div>
            </dl>
            <p class="flex items-start gap-2 text-xs text-muted-foreground">
                <ShieldAlert
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                At the first sign-in the partner must replace this temporary
                password with their own (the screen is in English and Telugu). A
                password-reset link was also written to the application log.
            </p>
            <DialogFooter class="gap-2">
                <Button type="button" variant="outline" @click="copy">
                    <Check v-if="copied" aria-hidden="true" />
                    <Copy v-else aria-hidden="true" />
                    {{ copied ? 'Copied' : 'Copy details' }}
                </Button>
                <Button type="button" @click="open = false">Done</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
