<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Clock, Flame, Orbit, Compass } from '@lucide/vue';
import { computed } from 'vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import ModeChip from '@/components/site/ModeChip.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { serviceUrl } from '@/lib/links';
import type { ServiceCard } from '@/types/domain';

const props = defineProps<{ service: ServiceCard }>();

const page = usePage();
const { t } = useTrans();
const { duration } = useFormat();

const href = computed(() => serviceUrl(page.props.locale, props.service));
const icon = computed(
    () =>
        ({ pooja: Flame, astrology: Orbit, vastu: Compass })[
            props.service.domain
        ],
);
const accent = computed(() => props.service.accent ?? '#3D6DFF');
</script>

<template>
    <article
        class="group relative flex card-hover flex-col overflow-hidden rounded-2xl border border-border bg-card"
    >
        <div
            class="relative h-28 overflow-hidden"
            :style="{
                background: `radial-gradient(120% 140% at 0% 0%, ${accent}55 0%, transparent 55%), radial-gradient(120% 140% at 100% 100%, #F2414D30 0%, transparent 50%), linear-gradient(135deg, #0D1530, #0A0F22)`,
            }"
        >
            <div
                class="absolute inset-0 bg-grid opacity-40"
                aria-hidden="true"
            />
            <span
                class="absolute top-4 left-4 grid size-11 place-items-center rounded-xl bg-white/10 ring-1 ring-white/15 backdrop-blur"
            >
                <component
                    :is="icon"
                    class="size-5 text-gold"
                    aria-hidden="true"
                />
            </span>
            <span
                v-if="service.category"
                class="absolute top-4 right-4 rounded-full bg-black/30 px-2.5 py-1 text-[11px] font-medium text-white/85 ring-1 ring-white/10 backdrop-blur"
                >{{ service.category.name }}</span
            >
            <span
                v-if="service.is_featured"
                class="absolute bottom-3 left-4 text-[10px] font-semibold tracking-[0.2em] text-gold uppercase"
                >{{ t('Featured') }}</span
            >
            <SaveButton
                class="absolute right-4 bottom-3 z-10"
                type="service"
                :id="service.id"
                :name="service.title"
            />
        </div>

        <div class="flex flex-1 flex-col gap-3 p-5">
            <h3 class="text-lg leading-snug font-semibold">
                <Link
                    :href="href"
                    class="after:absolute after:inset-0 focus:outline-none"
                >
                    {{ service.title }}
                </Link>
            </h3>
            <p class="line-clamp-2 text-sm text-muted-foreground">
                {{ service.summary }}
            </p>

            <div class="flex flex-wrap gap-1.5">
                <ModeChip
                    v-for="mode in service.delivery_modes"
                    :key="mode"
                    :mode="mode"
                />
            </div>

            <div
                class="mt-auto flex items-end justify-between gap-3 border-t border-border/70 pt-4"
            >
                <div>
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
                        class="text-lg font-bold"
                        :class="
                            service.pricing_type === 'fixed'
                                ? 'text-foreground'
                                : 'text-gold'
                        "
                    >
                        {{
                            service.pricing_type === 'fixed'
                                ? service.price_label
                                : t('Quote after review')
                        }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <span
                        class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                    >
                        <Clock class="size-3.5" aria-hidden="true" />
                        {{ duration(service.duration_minutes) }}
                    </span>
                    <span
                        class="grid size-9 place-items-center rounded-full bg-primary/15 text-primary transition group-hover:bg-primary group-hover:text-primary-foreground"
                        aria-hidden="true"
                    >
                        <ArrowUpRight class="size-4" />
                    </span>
                </div>
            </div>
        </div>
    </article>
</template>
