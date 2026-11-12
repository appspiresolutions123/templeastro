<script setup lang="ts">
/*
 * One change the partner sent for approval: what it is about, its state, the admin note,
 * the proposed values (collapsed) and a withdraw action while it is pending.
 */
import { router } from '@inertiajs/vue3';
import { ChevronDown, MessageSquareWarning, Undo2 } from '@lucide/vue';
import { ref } from 'vue';
import { withdraw } from '@/actions/App/Http/Controllers/Partner/SubmissionController';
import ProposalSummary from '@/components/partner/ProposalSummary.vue';
import SubmissionBadge from '@/components/partner/SubmissionBadge.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import { usePartner } from '@/components/partner/usePartner';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { SubmissionRow } from '@/types/partner';

const props = withDefaults(
    defineProps<{ request: SubmissionRow; showSubject?: boolean }>(),
    { showSubject: true },
);

const { t } = useTrans();
const { dateTime, relative } = useFormat();
const { subjectLabel } = usePartner();
const confirm = useConfirm();
const withdrawing = ref(false);

const withdrawRequest = async () => {
    const confirmed = await confirm({
        title: t('Withdraw this request?'),
        description: t(
            'The Temple Astro team will stop reviewing it. You can send a new request at any time.',
        ),
        confirmLabel: t('Withdraw request'),
    });

    if (confirmed) {
        router.post(
            withdraw.url(props.request.id),
            {},
            {
                preserveScroll: true,
                onStart: () => (withdrawing.value = true),
                onFinish: () => (withdrawing.value = false),
            },
        );
    }
};
</script>

<template>
    <article class="grid gap-3 p-4 sm:px-5">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="font-medium">
                    <template v-if="showSubject"
                        >{{
                            request.action === 'create' ? t('New') : t('Change')
                        }}
                        · {{ subjectLabel(request.subject_type) }}</template
                    >
                    <span
                        v-if="request.subject_title"
                        :class="showSubject ? 'text-muted-foreground' : ''"
                        ><template v-if="showSubject"> · </template
                        >{{ request.subject_title }}</span
                    >
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    <time
                        :datetime="request.created_at ?? undefined"
                        :title="dateTime(request.created_at)"
                        >{{
                            t('Sent :date', {
                                date: relative(request.created_at),
                            })
                        }}</time
                    ><template v-if="request.reviewed_at">
                        ·
                        {{
                            t('Reviewed :date', {
                                date: relative(request.reviewed_at),
                            })
                        }}</template
                    >
                </p>
            </div>
            <SubmissionBadge :status="request.status" />
        </div>
        <p
            v-if="request.review_note"
            class="flex gap-2 rounded-lg px-3 py-2 text-sm"
            :class="
                request.status === 'rejected'
                    ? 'bg-vermilion/10 ring-1 ring-vermilion/25'
                    : 'bg-muted/50'
            "
        >
            <MessageSquareWarning
                class="mt-0.5 size-4 shrink-0 text-vermilion"
                aria-hidden="true"
            />
            <span
                ><span class="font-medium">{{ t('Admin note') }}:</span>
                {{ request.review_note }}</span
            >
        </p>
        <div class="flex flex-wrap items-center gap-2">
            <details class="group min-w-0 flex-1 text-sm">
                <summary
                    class="inline-flex cursor-pointer list-none items-center gap-1 rounded text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                >
                    <ChevronDown
                        class="size-4 transition group-open:rotate-180"
                        aria-hidden="true"
                    />
                    {{ t('Show what you sent') }}
                </summary>
                <div class="mt-2 rounded-xl bg-muted/30 p-3">
                    <ProposalSummary :data="request.data" />
                </div>
            </details>
            <Button
                v-if="request.can_withdraw"
                variant="ghost"
                size="sm"
                class="text-muted-foreground hover:text-vermilion"
                :disabled="withdrawing"
                @click="withdrawRequest"
                ><Undo2 aria-hidden="true" /> {{ t('Withdraw') }}</Button
            >
        </div>
    </article>
</template>
