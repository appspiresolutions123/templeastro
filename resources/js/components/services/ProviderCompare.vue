<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Scale, Star, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ModeChip from '@/components/site/ModeChip.vue';
import ProviderAvatar from '@/components/site/ProviderAvatar.vue';
import NextAvailable from '@/components/services/NextAvailable.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTrans } from '@/composables/useTrans';
import { providerUrl } from '@/lib/links';
import type { DirectoryEntry } from '@/types/services';

/**
 * Side-by-side comparison of up to three providers, built only from what the listing already
 * shows (no extra requests). A tray stays at the bottom while choosing.
 */
const props = defineProps<{
    entries: DirectoryEntry[];
    packagesLabel: string;
}>();
const emit = defineEmits<{ remove: [id: number]; clear: [] }>();

const page = usePage();
const { t } = useTrans();
const open = ref(false);

watch(
    () => props.entries.length,
    (count) => {
        if (count < 2) {
            open.value = false;
        }
    },
);

const columns = computed(() => props.entries);
const gridStyle = computed(() => ({
    gridTemplateColumns: `minmax(7rem, 9rem) repeat(${columns.value.length}, minmax(11rem, 1fr))`,
}));
</script>

<template>
    <div class="contents">
        <Transition
            enter-active-class="transition duration-200"
            leave-active-class="transition duration-150"
            enter-from-class="translate-y-4 opacity-0"
            leave-to-class="translate-y-4 opacity-0"
        >
            <div
                v-if="entries.length"
                class="fixed inset-x-0 bottom-0 z-40 border-t border-border/70 pb-[env(safe-area-inset-bottom)] glass"
                role="region"
                :aria-label="t('Compare providers')"
            >
                <div class="container-page flex items-center gap-3 py-3">
                    <Scale
                        class="hidden size-5 shrink-0 text-gold sm:block"
                        aria-hidden="true"
                    />
                    <ul
                        class="scrollbar-none flex min-w-0 flex-1 gap-2 overflow-x-auto sm:flex-wrap"
                    >
                        <li
                            v-for="entry in entries"
                            :key="entry.provider.id"
                            class="inline-flex max-w-[12rem] shrink-0 items-center gap-1.5 rounded-full border border-border bg-card py-1 pr-1 pl-3 text-sm"
                        >
                            <span class="truncate">{{
                                entry.provider.name
                            }}</span>
                            <button
                                type="button"
                                class="grid size-7 shrink-0 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                :aria-label="
                                    t('Remove :name from comparison', {
                                        name: entry.provider.name,
                                    })
                                "
                                @click="emit('remove', entry.provider.id)"
                            >
                                <X class="size-3.5" aria-hidden="true" />
                            </button>
                        </li>
                        <li
                            v-if="entries.length < 3"
                            class="hidden items-center text-xs text-muted-foreground sm:inline-flex"
                        >
                            {{
                                t('Add up to :count more', {
                                    count: 3 - entries.length,
                                })
                            }}
                        </li>
                    </ul>
                    <div class="flex shrink-0 items-center gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            class="hidden h-10 sm:inline-flex"
                            @click="emit('clear')"
                            >{{ t('Clear') }}</Button
                        >
                        <Button
                            size="sm"
                            class="h-10"
                            :disabled="entries.length < 2"
                            @click="open = true"
                        >
                            {{
                                entries.length < 2
                                    ? t('Pick one more to compare')
                                    : t('Compare :count', {
                                          count: entries.length,
                                      })
                            }}
                        </Button>
                    </div>
                </div>
            </div>
        </Transition>

        <Dialog v-model:open="open">
            <DialogContent
                class="max-h-[90vh] overflow-y-auto border-border bg-card sm:max-w-5xl"
            >
                <DialogHeader>
                    <DialogTitle>{{ t('Compare providers') }}</DialogTitle>
                    <DialogDescription>{{
                        t(
                            'From the details on their verified profiles. Your exact provider, time and price are confirmed in the offer.',
                        )
                    }}</DialogDescription>
                </DialogHeader>
                <div class="-mx-2 overflow-x-auto px-2">
                    <div
                        class="grid min-w-[36rem] gap-x-4 text-sm"
                        :style="gridStyle"
                        role="table"
                        :aria-label="t('Compare providers')"
                    >
                        <div role="row" class="contents">
                            <div role="columnheader">
                                <span class="sr-only">{{ t('Detail') }}</span>
                            </div>
                            <div
                                v-for="entry in columns"
                                :key="entry.provider.id"
                                role="columnheader"
                                class="flex flex-col items-start gap-2 pb-4"
                            >
                                <ProviderAvatar
                                    :initials="entry.provider.initials"
                                    :accent="entry.provider.accent"
                                    :photo-url="entry.provider.photo_url"
                                    :verified="entry.provider.verified"
                                />
                                <span class="font-semibold">{{
                                    entry.provider.name
                                }}</span>
                                <span
                                    class="line-clamp-2 text-xs font-normal text-muted-foreground"
                                    >{{ entry.provider.headline }}</span
                                >
                            </div>
                        </div>

                        <template
                            v-for="row in [
                                'experience',
                                'languages',
                                'city',
                                'modes',
                                'rating',
                                'next',
                                'packages',
                            ]"
                            :key="row"
                        >
                            <div role="row" class="contents">
                                <span
                                    role="rowheader"
                                    class="border-t border-border py-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                    >{{
                                        {
                                            experience: t('Experience'),
                                            languages: t('Languages'),
                                            city: t('Based in'),
                                            modes: t('Modes'),
                                            rating: t('Verified rating'),
                                            next: t('Next open'),
                                            packages: packagesLabel,
                                        }[row]
                                    }}</span
                                >
                                <div
                                    v-for="entry in columns"
                                    :key="entry.provider.id"
                                    role="cell"
                                    class="border-t border-border py-3"
                                >
                                    <template v-if="row === 'experience'">{{
                                        entry.provider.experience_years
                                            ? t(':years years of practice', {
                                                  years: entry.provider
                                                      .experience_years,
                                              })
                                            : '—'
                                    }}</template>
                                    <template v-else-if="row === 'languages'">{{
                                        entry.provider.languages.join(', ') ||
                                        '—'
                                    }}</template>
                                    <template v-else-if="row === 'city'">{{
                                        entry.provider.city ?? '—'
                                    }}</template>
                                    <div
                                        v-else-if="row === 'modes'"
                                        class="flex flex-wrap gap-1"
                                    >
                                        <ModeChip
                                            v-for="mode in entry.provider
                                                .delivery_modes"
                                            :key="mode"
                                            :mode="mode"
                                        />
                                    </div>
                                    <template v-else-if="row === 'rating'">
                                        <span
                                            v-if="entry.rating"
                                            class="inline-flex items-center gap-1"
                                        >
                                            <Star
                                                class="size-3.5 fill-gold text-gold"
                                                aria-hidden="true"
                                            />
                                            <span class="font-semibold">{{
                                                entry.rating.average.toFixed(1)
                                            }}</span>
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >({{
                                                    entry.rating.count
                                                }})</span
                                            >
                                        </span>
                                        <span
                                            v-else
                                            class="text-xs text-muted-foreground"
                                            >{{
                                                t('Not enough reviews yet')
                                            }}</span
                                        >
                                    </template>
                                    <NextAvailable
                                        v-else-if="row === 'next'"
                                        :hint="entry.next_available"
                                    />
                                    <ul
                                        v-else
                                        class="flex flex-col gap-1.5 text-xs"
                                    >
                                        <li
                                            v-for="pkg in entry.packages.slice(
                                                0,
                                                5,
                                            )"
                                            :key="pkg.id"
                                            class="flex justify-between gap-2"
                                        >
                                            <span class="min-w-0 truncate">{{
                                                pkg.title
                                            }}</span>
                                            <span
                                                class="shrink-0 font-semibold"
                                                :class="
                                                    pkg.pricing_type === 'fixed'
                                                        ? ''
                                                        : 'text-gold'
                                                "
                                                >{{
                                                    pkg.pricing_type === 'fixed'
                                                        ? pkg.price_label
                                                        : t('Quote')
                                                }}</span
                                            >
                                        </li>
                                        <li
                                            v-if="!entry.packages.length"
                                            class="text-muted-foreground"
                                        >
                                            —
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </template>

                        <div role="row" class="contents">
                            <div role="rowheader">
                                <span class="sr-only">{{ t('Profile') }}</span>
                            </div>
                            <div
                                v-for="entry in columns"
                                :key="entry.provider.id"
                                role="cell"
                                class="border-t border-border pt-4"
                            >
                                <Button
                                    as-child
                                    size="sm"
                                    variant="outline"
                                    class="h-10 w-full"
                                >
                                    <Link
                                        :href="
                                            providerUrl(
                                                page.props.locale,
                                                entry.provider,
                                            )
                                        "
                                        >{{ t('View profile') }}
                                        <ArrowRight
                                            class="size-4"
                                            aria-hidden="true"
                                    /></Link>
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
