<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Languages } from '@lucide/vue';
import { updateLocale } from '@/actions/App/Http/Controllers/Partner/AccountController';
import { useTrans } from '@/composables/useTrans';

/*
 * English / Telugu switch for the partner portal; saved on the account (users.preferred_locale).
 */
const { t, locale } = useTrans();

const options = [
    { code: 'en', label: 'English' },
    { code: 'te', label: 'తెలుగు' },
];

const choose = (code: string) => {
    if (code === locale.value) {
        return;
    }

    router.put(
        updateLocale.url(),
        { locale: code },
        { preserveScroll: true, preserveState: false },
    );
};
</script>

<template>
    <div
        class="flex items-center gap-1.5"
        role="group"
        :aria-label="t('Portal language')"
    >
        <Languages
            class="size-3.5 shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
        <button
            v-for="option in options"
            :key="option.code"
            type="button"
            class="rounded-full px-2.5 py-1 text-xs font-medium transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :class="
                option.code === locale
                    ? 'bg-primary/15 text-foreground ring-1 ring-primary/40'
                    : 'text-muted-foreground hover:text-foreground'
            "
            :aria-pressed="option.code === locale"
            :lang="option.code"
            @click="choose(option.code)"
        >
            {{ option.label }}
        </button>
    </div>
</template>
