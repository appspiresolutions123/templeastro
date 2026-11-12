<script setup lang="ts">
import { MapPin } from '@lucide/vue';
import { ref } from 'vue';
import CityLanguageDialog from '@/components/site/CityLanguageDialog.vue';
import { useTrans } from '@/composables/useTrans';
import type { CitySummary } from '@/types/domain';

defineProps<{ city: CitySummary | null; physicalLabel: string }>();

const { t } = useTrans();
const open = ref(false);
</script>

<template>
    <div
        class="flex flex-col gap-3 rounded-2xl border border-border bg-card/70 p-4 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="flex items-start gap-3">
            <span
                class="grid size-10 shrink-0 grid-cols-1 place-items-center rounded-xl bg-primary/12 ring-1 ring-primary/25"
            >
                <MapPin class="size-5 text-gold" aria-hidden="true" />
            </span>
            <div class="text-sm">
                <p class="font-semibold">
                    {{
                        city
                            ? t('Showing coverage for :city', {
                                  city: city.name,
                              })
                            : t('Choose your city to check coverage')
                    }}
                </p>
                <p class="text-muted-foreground">
                    <template v-if="city && city.is_service_zone">{{
                        t(
                            ':city is a service zone — :what are available where listed.',
                            { city: city.name, what: physicalLabel },
                        )
                    }}</template>
                    <template v-else-if="city">{{
                        t(
                            ':city is not a service zone yet. Online options work from anywhere; :what are not offered there.',
                            { city: city.name, what: physicalLabel },
                        )
                    }}</template>
                    <template v-else>{{
                        t('Online options work from anywhere.')
                    }}</template>
                </p>
            </div>
        </div>
        <button
            type="button"
            class="inline-flex min-h-10 shrink-0 items-center justify-center rounded-full border border-border px-4 text-sm font-medium transition hover:border-primary/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            @click="open = true"
        >
            {{ t('Change city') }}
        </button>
        <CityLanguageDialog v-model:open="open" />
    </div>
</template>
