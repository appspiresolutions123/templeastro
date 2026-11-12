<script setup lang="ts">
import { Home, MapPin, Phone, Video } from '@lucide/vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type { DeliveryMode } from '@/types/domain';

const props = defineProps<{ mode: DeliveryMode }>();
const { t } = useTrans();

const config = computed(
    () =>
        ({
            home: { icon: Home, label: t('At your home') },
            online: { icon: Video, label: t('Online video') },
            on_site: { icon: MapPin, label: t('On-site visit') },
            phone: { icon: Phone, label: t('Phone call') },
        })[props.mode] ?? { icon: Video, label: props.mode },
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full bg-secondary px-2 py-0.5 text-[11px] font-medium text-secondary-foreground ring-1 ring-border"
    >
        <component :is="config.icon" class="size-3" aria-hidden="true" />
        {{ config.label }}
    </span>
</template>
