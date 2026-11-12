<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, RotateCcw, Send } from '@lucide/vue';
import { computed, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import { confirmAction } from '@/components/account/confirm';
import FieldError from '@/components/account/FieldError.vue';
import { caseTone } from '@/components/account/helpers';
import TextArea from '@/components/account/TextArea.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard, support } from '@/routes/account';
import { show as bookingShow } from '@/routes/account/bookings';
import { reopen, reply, resolve } from '@/routes/account/support';
import type { CaseMessageItem, SupportCaseSummary } from '@/types/account';

const props = defineProps<{
    supportCase: SupportCaseSummary & {
        booking: { id: string; reference: string; title: string | null } | null;
        resolved_at: string | null;
        can_reply: boolean;
        can_reopen: boolean;
        can_resolve: boolean;
    };
    messages: CaseMessageItem[];
}>();

const { t } = useTrans();
const { dateTime } = useFormat();
const page = usePage();

const replyForm = useForm({ body: '' });
const reopenForm = useForm({ body: '' });

const reopenError = computed(
    () => (page.props.errors as Record<string, string>)?.reopen,
);

const sendReply = () =>
    replyForm.post(reply.url({ case: props.supportCase.id }), {
        preserveScroll: true,
        onSuccess: () => replyForm.reset(),
    });
const resolving = ref(false);
const markResolved = async () => {
    const confirmed = await confirmAction({
        title: t('Mark this case as resolved?'),
        description: t(
            'Our team stops working on it. You can reopen it if you need more help.',
        ),
        confirmLabel: t('Mark as resolved'),
        destructive: false,
    });

    if (!confirmed) {
        return;
    }

    resolving.value = true;
    router.post(
        resolve.url({ case: props.supportCase.id }),
        {},
        {
            preserveScroll: true,
            onFinish: () => (resolving.value = false),
        },
    );
};

const sendReopen = () =>
    reopenForm.post(reopen.url({ case: props.supportCase.id }), {
        preserveScroll: true,
        onSuccess: () => reopenForm.reset(),
    });
</script>

<template>
    <Head :title="t('Case :reference', { reference: supportCase.reference })">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="supportCase.subject"
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('Support'), href: support.url() },
            { label: supportCase.reference },
        ]"
    >
        <template v-if="supportCase.can_resolve" #actions>
            <Button
                variant="outline"
                class="h-11 rounded-xl"
                :disabled="resolving"
                @click="markResolved"
            >
                <Spinner v-if="resolving" />
                <CheckCircle2
                    v-else
                    class="size-4 text-success"
                    aria-hidden="true"
                />
                {{ t('Mark as resolved') }}
            </Button>
        </template>
        <template #meta>
            <div
                class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
            >
                <StatusBadge
                    :tone="caseTone(supportCase.status)"
                    :label="supportCase.status_label"
                />
                <span class="font-mono">{{ supportCase.reference }}</span>
                <span>· {{ supportCase.category_label }}</span>
                <span
                    >·
                    {{
                        t('Opened :date', {
                            date: dateTime(supportCase.created_at),
                        })
                    }}</span
                >
            </div>
            <p v-if="supportCase.booking" class="mt-2 text-sm">
                {{ t('About booking') }}
                <Link
                    :href="bookingShow.url({ booking: supportCase.booking.id })"
                    class="font-medium text-primary hover:underline"
                >
                    {{ supportCase.booking.reference }} ·
                    {{ supportCase.booking.title }}
                </Link>
            </p>
        </template>
    </AccountHeader>

    <div class="mx-auto max-w-3xl space-y-6">
        <ol class="space-y-4" :aria-label="t('Conversation')">
            <li
                v-for="message in messages"
                :key="message.id"
                class="flex"
                :class="message.mine ? 'justify-end' : 'justify-start'"
            >
                <div
                    class="max-w-[90%] rounded-2xl border p-4 sm:max-w-[80%]"
                    :class="
                        message.mine
                            ? 'rounded-br-md border-primary/30 bg-primary/10'
                            : 'rounded-bl-md border-border bg-card'
                    "
                >
                    <p
                        class="mb-1 text-xs font-semibold"
                        :class="message.mine ? 'text-primary' : 'text-gold'"
                    >
                        {{ message.author }}
                    </p>
                    <p class="text-sm break-words whitespace-pre-line">
                        {{ message.body }}
                    </p>
                    <time
                        class="mt-2 block text-xs text-muted-foreground"
                        :datetime="message.created_at ?? undefined"
                        >{{ dateTime(message.created_at) }} IST</time
                    >
                </div>
            </li>
        </ol>

        <form
            v-if="supportCase.can_reply"
            class="space-y-3 rounded-2xl border border-border bg-card p-5"
            novalidate
            @submit.prevent="sendReply"
        >
            <Label for="reply">{{ t('Your reply') }}</Label>
            <TextArea
                id="reply"
                v-model="replyForm.body"
                rows="4"
                maxlength="5000"
                :invalid="!!replyForm.errors.body"
                aria-describedby="reply-error"
            />
            <FieldError id="reply-error" :message="replyForm.errors.body" />
            <Button
                type="submit"
                class="h-11 rounded-xl"
                :disabled="
                    replyForm.processing || replyForm.body.trim().length < 2
                "
            >
                <Spinner v-if="replyForm.processing" />
                <Send v-else class="size-4" aria-hidden="true" />
                {{ t('Send reply') }}
            </Button>
        </form>

        <section
            v-else-if="supportCase.can_reopen"
            class="space-y-3 rounded-2xl border border-border bg-card p-5"
        >
            <InfoCallout tone="success" :title="t('This case is resolved')">
                {{
                    t(
                        'If the problem is not fixed, reopen the case and tell us what is still wrong.',
                    )
                }}
            </InfoCallout>
            <form class="space-y-3" novalidate @submit.prevent="sendReopen">
                <Label for="reopen">{{
                    t('What is still not right? (optional)')
                }}</Label>
                <TextArea
                    id="reopen"
                    v-model="reopenForm.body"
                    rows="3"
                    maxlength="5000"
                    aria-describedby="reopen-error"
                />
                <FieldError
                    id="reopen-error"
                    :message="reopenError ?? reopenForm.errors.body"
                />
                <Button
                    type="submit"
                    variant="outline"
                    class="h-11 rounded-xl"
                    :disabled="reopenForm.processing"
                >
                    <Spinner v-if="reopenForm.processing" />
                    <RotateCcw v-else class="size-4" aria-hidden="true" />
                    {{ t('Reopen case') }}
                </Button>
            </form>
        </section>

        <InfoCallout v-else tone="info" :title="t('This case is closed')">
            {{
                t(
                    'Closed cases cannot be reopened. Open a new case and mention this reference if you need more help.',
                )
            }}
            <Link :href="support.url({}, { query: { new: 1 } })">{{
                t('Open a new case')
            }}</Link>
        </InfoCallout>
    </div>
</template>
