<script setup lang="ts">
import { Download, FileText, ShieldAlert, Timer } from '@lucide/vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { AccountFile } from '@/types/account';

defineProps<{ files: AccountFile[]; empty: string }>();

const { t } = useTrans();
const { fileSize, date } = useFormat();
</script>

<template>
    <ul v-if="files.length" class="space-y-2">
        <li
            v-for="file in files"
            :key="file.id"
            class="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-background/50 p-3"
        >
            <FileText class="size-5 shrink-0 text-gold" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium">{{ file.name }}</p>
                <p class="text-xs text-muted-foreground">
                    {{ fileSize(file.size) }} · {{ date(file.created_at) }}
                </p>
                <p
                    v-if="
                        file.scan_status === 'rejected' && file.rejected_reason
                    "
                    class="mt-1 flex items-center gap-1 text-xs text-vermilion"
                >
                    <ShieldAlert class="size-3.5" aria-hidden="true" />
                    {{ file.rejected_reason }}
                </p>
            </div>
            <StatusBadge
                v-if="file.scan_status === 'pending'"
                tone="info"
                :label="t('Scanning')"
            />
            <StatusBadge
                v-else-if="file.scan_status === 'rejected'"
                tone="danger"
                :label="t('Rejected')"
            />
            <a
                v-else-if="file.download_url"
                :href="file.download_url"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-border px-3 text-sm font-medium transition hover:border-primary/40 hover:bg-muted"
                :aria-label="t('Download :name', { name: file.name })"
            >
                <Download class="size-4" aria-hidden="true" />
                {{ t('Download') }}
            </a>
        </li>
        <li class="flex items-center gap-1.5 text-xs text-muted-foreground">
            <Timer class="size-3.5" aria-hidden="true" />
            {{
                t(
                    'Download links are private and expire after 10 minutes. Reload the page for a fresh link.',
                )
            }}
        </li>
    </ul>
    <p v-else class="text-sm text-muted-foreground">{{ empty }}</p>
</template>
