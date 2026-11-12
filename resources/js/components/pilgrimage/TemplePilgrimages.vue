<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import PackageCard from '@/components/pilgrimage/PackageCard.vue';
import { useTrans } from '@/composables/useTrans';
import { index as pilgrimagesIndex } from '@/routes/pilgrimages';
import type { PackageCard as PackageCardType } from '@/types/pilgrimage';

/*
 * "Pilgrimage packages to this temple" on the temple detail page.
 */
defineProps<{
    packages: PackageCardType[];
    templeName: string;
    templeSlug: string;
}>();

const { t, locale } = useTrans();
</script>

<template>
    <section v-if="packages.length" aria-labelledby="pilgrimage-heading">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 id="pilgrimage-heading" class="text-xl font-bold">
                    {{ t('Pilgrimage packages to this temple') }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{
                        t(
                            'Trips by verified tour operators. Darshan and seva tickets are booked on the temple’s official channel; the operator only assists.',
                        )
                    }}
                </p>
            </div>
            <Link
                :href="
                    pilgrimagesIndex.url(
                        { locale },
                        { query: { temple: templeSlug } },
                    )
                "
                class="inline-flex items-center gap-1 text-sm font-medium text-gold hover:underline"
            >
                {{ t('All trips to :temple', { temple: templeName }) }}
                <ArrowRight class="size-4" aria-hidden="true" />
            </Link>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <PackageCard v-for="pkg in packages" :key="pkg.id" :pkg="pkg" />
        </div>
    </section>
</template>
