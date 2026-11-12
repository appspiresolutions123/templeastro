<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';

defineProps<{
    priceLabel: string;
    pricingType: 'fixed' | 'quote';
    href: string;
    ctaLabel: string;
    acceptingRequests: boolean;
    /** When an unfinished request exists, the main action resumes it. */
    resumeHref?: string | null;
}>();

const { t } = useTrans();
</script>

<template>
    <div
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border/70 pb-[env(safe-area-inset-bottom)] glass lg:hidden"
    >
        <div
            class="container-page flex items-center justify-between gap-3 py-3"
        >
            <div class="min-w-0">
                <p
                    class="text-[11px] tracking-wide text-muted-foreground uppercase"
                >
                    {{
                        pricingType === 'fixed'
                            ? t('Total price')
                            : t('Pricing')
                    }}
                </p>
                <p
                    class="truncate text-lg font-bold"
                    :class="pricingType === 'fixed' ? '' : 'text-gold'"
                >
                    {{
                        pricingType === 'fixed'
                            ? priceLabel
                            : t('Quote after review')
                    }}
                </p>
            </div>
            <Button
                v-if="acceptingRequests"
                as-child
                size="lg"
                class="h-11 shrink-0"
            >
                <Link :href="resumeHref ?? href"
                    >{{ resumeHref ? t('Continue request') : ctaLabel }}
                    <ArrowRight class="size-4" aria-hidden="true"
                /></Link>
            </Button>
            <span
                v-else
                class="rounded-full bg-warning/12 px-3 py-1.5 text-sm font-medium text-warning ring-1 ring-warning/30"
                >{{ t('Paused') }}</span
            >
        </div>
    </div>
</template>
