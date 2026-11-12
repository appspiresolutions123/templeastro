<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

defineProps<{ title: string; editHref?: string; editLabel?: string }>();

const { t } = useTrans();
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-5"
    >
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold">{{ title }}</h2>
            <Link
                v-if="editHref"
                :href="editHref"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-sm font-medium text-info hover:bg-primary/10"
                :aria-label="editLabel ?? `${t('Edit')} — ${title}`"
            >
                <Pencil class="size-3.5" aria-hidden="true" /> {{ t('Edit') }}
            </Link>
        </div>
        <slot />
    </section>
</template>
