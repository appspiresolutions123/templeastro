<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Appearance', href: edit() }],
    },
});
</script>

<template>
    <Head title="Appearance" />

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Appearance"
            description="Temple Astro uses one dark theme everywhere — the public site, partner portal and console."
        />
    </div>
</template>
