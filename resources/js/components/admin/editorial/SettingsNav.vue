<script setup lang="ts">
/*
 * Tab bar shared by the settings sections.
 */
import { Link, usePage } from '@inertiajs/vue3';
import { FileText, Languages, Mail, MapPin, ToggleRight } from '@lucide/vue';
import { index as overview } from '@/routes/admin/settings';
import { index as locales } from '@/routes/admin/settings/locales';
import { index as locations } from '@/routes/admin/settings/locations';
import { index as policies } from '@/routes/admin/settings/policies';
import { index as templates } from '@/routes/admin/settings/templates';

const page = usePage();
const items = [
    { label: 'General', href: overview.url(), icon: ToggleRight },
    { label: 'Locations', href: locations.url(), icon: MapPin },
    { label: 'Locales', href: locales.url(), icon: Languages },
    { label: 'Policies', href: policies.url(), icon: FileText },
    { label: 'Templates', href: templates.url(), icon: Mail },
];

const current = (href: string) => page.url.split('?')[0] === href;
</script>

<template>
    <nav
        class="-mx-1 scrollbar-none flex gap-1 overflow-x-auto border-b border-border px-1"
        aria-label="Settings sections"
    >
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="-mb-px inline-flex min-h-10 shrink-0 items-center gap-2 border-b-2 px-3 text-sm transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            :class="
                current(item.href)
                    ? 'border-gold font-semibold text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="current(item.href) ? 'page' : undefined"
        >
            <component :is="item.icon" class="size-4" aria-hidden="true" />
            {{ item.label }}
        </Link>
    </nav>
</template>
