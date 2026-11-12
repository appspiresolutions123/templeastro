<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Languages, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import SaveButton from '@/components/ecosystem/SaveButton.vue';
import NextAvailable from '@/components/services/NextAvailable.vue';
import ModeChip from '@/components/site/ModeChip.vue';
import ProviderAvatar from '@/components/site/ProviderAvatar.vue';
import { useTrans } from '@/composables/useTrans';
import { providerUrl } from '@/lib/links';
import type { ProviderCard } from '@/types/domain';
import type { AvailabilityHint } from '@/types/services';

const props = defineProps<{
    provider: ProviderCard;
    priceLabel?: string | null;
    /** Pass to show "Next open" from real availability (null shows "on request"). */
    nextAvailable?: AvailabilityHint | null;
    withAvailability?: boolean;
}>();

const page = usePage();
const { t } = useTrans();
const href = computed(() => providerUrl(page.props.locale, props.provider));
</script>

<template>
    <article
        class="group relative flex card-hover flex-col gap-4 rounded-2xl border border-border bg-card p-5"
    >
        <SaveButton
            class="absolute top-4 right-4 z-10"
            type="provider"
            :id="provider.id"
            :name="provider.name"
        />
        <div class="flex items-start gap-4 pr-10">
            <ProviderAvatar
                :initials="provider.initials"
                :accent="provider.accent"
                :photo-url="provider.photo_url"
                :verified="provider.verified"
            />
            <div class="min-w-0 flex-1">
                <p
                    class="text-[11px] font-semibold tracking-[0.16em] text-gold uppercase"
                >
                    {{ provider.type_label }}
                </p>
                <h3 class="truncate text-lg font-semibold">
                    <Link
                        :href="href"
                        class="after:absolute after:inset-0 focus:outline-none"
                        >{{ provider.name }}</Link
                    >
                </h3>
                <p class="line-clamp-2 text-sm text-muted-foreground">
                    {{ provider.headline }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <span
                v-for="spec in provider.specializations.slice(0, 3)"
                :key="spec"
                class="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-info ring-1 ring-primary/20"
                >{{ spec }}</span
            >
        </div>

        <dl class="grid grid-cols-2 gap-3 text-xs text-muted-foreground">
            <div class="flex items-center gap-1.5">
                <Languages class="size-3.5 shrink-0" aria-hidden="true" />
                <dt class="sr-only">{{ t('Languages') }}</dt>
                <dd class="truncate">{{ provider.languages.join(', ') }}</dd>
            </div>
            <div v-if="provider.city" class="flex items-center gap-1.5">
                <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                <dt class="sr-only">{{ t('Based in') }}</dt>
                <dd class="truncate">{{ provider.city }}</dd>
            </div>
            <div v-if="provider.experience_years" class="col-span-2">
                <dt class="sr-only">{{ t('Experience') }}</dt>
                <dd>
                    {{
                        t(':years years of practice', {
                            years: provider.experience_years,
                        })
                    }}
                </dd>
            </div>
            <div v-if="withAvailability" class="col-span-2">
                <dt class="sr-only">{{ t('Availability') }}</dt>
                <dd><NextAvailable :hint="nextAvailable" /></dd>
            </div>
        </dl>

        <div
            class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-border/70 pt-4"
        >
            <div class="flex flex-wrap gap-1.5">
                <ModeChip
                    v-for="mode in provider.delivery_modes"
                    :key="mode"
                    :mode="mode"
                />
            </div>
            <span
                v-if="provider.verified"
                class="inline-flex items-center gap-1 text-xs font-medium text-success"
            >
                <BadgeCheck class="size-3.5" aria-hidden="true" />
                {{ t('Verified') }}
            </span>
            <span v-if="priceLabel" class="text-sm font-semibold">{{
                priceLabel
            }}</span>
        </div>
    </article>
</template>
