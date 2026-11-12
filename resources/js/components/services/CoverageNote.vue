<script setup lang="ts">
import { CircleSlash, MapPinCheck, MapPinned, Video } from '@lucide/vue';
import { computed } from 'vue';
import type { Coverage } from '@/types/services';

const props = withDefaults(
    defineProps<{ coverage: Coverage; compact?: boolean }>(),
    { compact: false },
);

const config = computed(
    () =>
        ({
            covered: { icon: MapPinCheck, class: 'text-success' },
            online: { icon: Video, class: 'text-info' },
            unavailable: { icon: CircleSlash, class: 'text-warning' },
            unknown: { icon: MapPinned, class: 'text-muted-foreground' },
        })[props.coverage.status],
);
</script>

<template>
    <p
        class="flex items-start gap-1.5 text-xs"
        :class="compact ? '' : 'text-sm'"
    >
        <component
            :is="config.icon"
            class="mt-0.5 size-3.5 shrink-0"
            :class="config.class"
            aria-hidden="true"
        />
        <span class="text-muted-foreground">{{ coverage.label }}</span>
    </p>
</template>
