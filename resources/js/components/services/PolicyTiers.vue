<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ExternalLink, ScrollText } from '@lucide/vue';
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';
import type { PolicySummary } from '@/types/services';

const props = withDefaults(
    defineProps<{ policy: PolicySummary | null; compact?: boolean }>(),
    { compact: false },
);

const page = usePage();
const { t } = useTrans();
const { date } = useFormat();

const rows = computed(() => {
    if (!props.policy) {
        return [];
    }

    const tiers = [...props.policy.tiers].sort(
        (a, b) => b.hours_before - a.hours_before,
    );

    const out = tiers.map((tier, index) => ({
        when:
            index === 0
                ? t(':hours hours or more before the start', {
                      hours: tier.hours_before,
                  })
                : tier.hours_before === 0
                  ? t('Less than :hours hours before the start', {
                        hours: tiers[index - 1].hours_before,
                    })
                  : t(':from–:to hours before the start', {
                        from: tier.hours_before,
                        to: tiers[index - 1].hours_before,
                    }),
        refund: tier.refund_percent,
    }));

    const last = tiers[tiers.length - 1];

    if (last && last.hours_before > 0 && last.refund_percent > 0) {
        out.push({
            when: t('Less than :hours hours before the start', {
                hours: last.hours_before,
            }),
            refund: 0,
        });
    }

    return out;
});
</script>

<template>
    <div class="flex flex-col gap-3">
        <template v-if="policy">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="flex items-center gap-2 text-sm font-semibold">
                    <ScrollText class="size-4 text-gold" aria-hidden="true" />
                    {{ policy.title }} ·
                    {{ t('version :version', { version: policy.version }) }}
                </p>
                <p
                    v-if="policy.effective_at && !compact"
                    class="text-xs text-muted-foreground"
                >
                    {{
                        t('Effective :date', {
                            date: date(policy.effective_at),
                        })
                    }}
                </p>
            </div>
            <table class="w-full text-sm">
                <caption class="sr-only">
                    {{
                        t('Refund if you cancel a confirmed, paid booking')
                    }}
                </caption>
                <thead class="sr-only">
                    <tr>
                        <th scope="col">{{ t('When you cancel') }}</th>
                        <th scope="col">{{ t('Refund') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/70">
                    <tr v-for="row in rows" :key="row.when">
                        <td class="py-2 pr-3 text-muted-foreground">
                            {{ row.when }}
                        </td>
                        <td
                            class="py-2 text-right font-semibold whitespace-nowrap"
                            :class="
                                row.refund > 0
                                    ? 'text-success'
                                    : 'text-foreground'
                            "
                        >
                            {{
                                row.refund > 0
                                    ? t(':percent% refund', {
                                          percent: row.refund,
                                      })
                                    : t('No refund')
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="text-xs text-muted-foreground">
                {{
                    t(
                        'If the provider cancels or cannot attend, you choose an alternative or a refund under this policy. Unpaid requests can be withdrawn without any charge.',
                    )
                }}
            </p>
            <Link
                :href="
                    localePath(page.props.locale, `/policies/${policy.slug}`)
                "
                class="inline-flex w-fit items-center gap-1 text-sm font-medium text-info hover:underline"
            >
                {{ t('Read the full policy') }}
                <ExternalLink class="size-3.5" aria-hidden="true" />
            </Link>
        </template>
        <p v-else class="text-sm text-muted-foreground">
            {{
                t(
                    'The cancellation policy is confirmed with your exact offer, before any payment.',
                )
            }}
        </p>
    </div>
</template>
