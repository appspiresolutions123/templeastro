<script setup lang="ts">
import { ArrowRight, Loader2 } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';
import type { WizardService } from '@/types/services';

/**
 * Sticky bottom bar on small screens: the price stays in view and the primary action
 * submits the step's form (by id) from anywhere on the page.
 */
defineProps<{
    service: WizardService;
    formId: string;
    label: string;
    processing?: boolean;
}>();

const { t } = useTrans();
</script>

<template>
    <div
        class="fixed inset-x-0 bottom-0 z-30 border-t border-border/70 pb-[env(safe-area-inset-bottom)] glass lg:hidden"
    >
        <div
            class="container-page flex items-center justify-between gap-3 py-3"
        >
            <div class="min-w-0">
                <p
                    class="text-[11px] tracking-wide text-muted-foreground uppercase"
                >
                    {{
                        service.pricing_type === 'fixed'
                            ? t('Total price')
                            : t('Pricing')
                    }}
                </p>
                <p
                    class="truncate font-bold"
                    :class="
                        service.pricing_type === 'fixed'
                            ? 'text-lg'
                            : 'text-sm text-gold'
                    "
                >
                    {{
                        service.pricing_type === 'fixed'
                            ? service.price_label
                            : t('Quote after review')
                    }}
                </p>
            </div>
            <button
                type="submit"
                :form="formId"
                :disabled="processing"
                class="inline-flex h-11 shrink-0 items-center gap-2 rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground shadow-[0_8px_24px_-10px_var(--glow-blue)] transition hover:bg-primary/90 disabled:opacity-60"
            >
                <Loader2
                    v-if="processing"
                    class="size-4 animate-spin"
                    aria-hidden="true"
                />
                {{ label }}
                <ArrowRight
                    v-if="!processing"
                    class="size-4"
                    aria-hidden="true"
                />
            </button>
        </div>
    </div>
</template>
