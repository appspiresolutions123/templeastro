<script setup lang="ts">
/*
 * Previous / next paging for partner lists.
 */
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import type { Pagination } from '@/types/partner';

defineProps<{ pagination: Pagination }>();

const { t } = useTrans();
</script>

<template>
    <nav
        v-if="pagination.last_page > 1"
        class="flex items-center justify-between gap-2"
        :aria-label="t('Pages')"
    >
        <Button
            variant="outline"
            size="sm"
            :disabled="!pagination.prev_page_url"
            :as-child="!!pagination.prev_page_url"
        >
            <Link
                v-if="pagination.prev_page_url"
                :href="pagination.prev_page_url"
                preserve-scroll
                ><ChevronLeft aria-hidden="true" /> {{ t('Previous') }}</Link
            >
            <template v-else
                ><ChevronLeft aria-hidden="true" />
                {{ t('Previous') }}</template
            >
        </Button>
        <span class="text-sm text-muted-foreground tabular-nums">{{
            t('Page :page of :pages', {
                page: pagination.current_page,
                pages: pagination.last_page,
            })
        }}</span>
        <Button
            variant="outline"
            size="sm"
            :disabled="!pagination.next_page_url"
            :as-child="!!pagination.next_page_url"
        >
            <Link
                v-if="pagination.next_page_url"
                :href="pagination.next_page_url"
                preserve-scroll
                >{{ t('Next') }} <ChevronRight aria-hidden="true"
            /></Link>
            <template v-else
                >{{ t('Next') }} <ChevronRight aria-hidden="true"
            /></template>
        </Button>
    </nav>
</template>
