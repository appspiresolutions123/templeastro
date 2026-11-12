<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';
import { useTrans } from '@/composables/useTrans';

const { resolvedAppearance, updateAppearance } = useAppearance();
const { t } = useTrans();
</script>

<template>
    <button
        type="button"
        class="grid size-9 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground"
        :aria-label="
            resolvedAppearance === 'dark'
                ? t('Switch to light theme')
                : t('Switch to dark theme')
        "
        @click="
            updateAppearance(resolvedAppearance === 'dark' ? 'light' : 'dark')
        "
    >
        <Sun v-if="resolvedAppearance === 'dark'" class="size-4" />
        <Moon v-else class="size-4" />
    </button>
</template>
