<script setup lang="ts">
import { computed } from 'vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { WizardService } from '@/types/services';

/**
 * Clear price breakdown before submitting a request. It shows only what is known at this
 * point — the listed price — and says plainly where travel and taxes are settled (the exact
 * offer). Nothing is charged when the request is submitted.
 */
const props = defineProps<{ service: WizardService; mode: string | null }>();

const { t } = useTrans();
const { money } = useFormat();

const isFixed = computed(() => props.service.pricing_type === 'fixed');
const visits = computed(
    () => props.mode === 'home' || props.mode === 'on_site',
);

const rows = computed(() => {
    const list: { label: string; value: string; strong?: boolean }[] = [
        {
            label: isFixed.value ? t('Listed price') : t('Service price'),
            value: isFixed.value
                ? props.service.price_label
                : t('Exact quote after review'),
            strong: true,
        },
    ];

    if (visits.value) {
        list.push({
            label: t('Travel'),
            value:
                isFixed.value && props.mode === 'home'
                    ? t('Included for listed cities')
                    : t('Itemised in your offer, if any'),
        });
    }

    list.push({
        label: t('Taxes and fees'),
        value: t('Shown in your offer, if any'),
    });

    return list;
});
</script>

<template>
    <div>
        <p
            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
        >
            {{ t('Price breakdown') }}
        </p>
        <dl class="mt-2 grid gap-2 text-sm">
            <div
                v-for="row in rows"
                :key="row.label"
                class="flex items-baseline justify-between gap-3"
            >
                <dt class="text-muted-foreground">{{ row.label }}</dt>
                <dd
                    class="text-right"
                    :class="
                        row.strong
                            ? isFixed
                                ? 'text-lg font-bold'
                                : 'font-semibold text-gold'
                            : 'font-medium'
                    "
                >
                    {{ row.value }}
                </dd>
            </div>
            <div
                class="mt-1 flex items-baseline justify-between gap-3 border-t border-border pt-3"
            >
                <dt class="font-semibold">{{ t('Due now') }}</dt>
                <dd class="text-lg font-bold text-success">{{ money(0) }}</dd>
            </div>
        </dl>
        <p class="mt-1.5 text-xs text-muted-foreground">
            {{
                t(
                    'You pay only after you accept one exact, itemised offer with the confirmed provider and time.',
                )
            }}
        </p>
    </div>
</template>
