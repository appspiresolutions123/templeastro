<script setup lang="ts">
import ServiceCard from '@/components/cards/ServiceCard.vue';
import CoverageNote from '@/components/services/CoverageNote.vue';
import type { ServiceListing } from '@/types/services';

defineProps<{ service: ServiceListing }>();
</script>

<template>
    <div class="flex flex-col gap-2">
        <ServiceCard :service="service" class="flex-1" />
        <div class="px-2">
            <CoverageNote :coverage="service.coverage" compact />
        </div>
    </div>
</template>
