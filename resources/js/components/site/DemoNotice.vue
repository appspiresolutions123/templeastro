<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { FlaskConical } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';

withDefaults(defineProps<{ message?: string }>(), { message: '' });

const page = usePage();
const { t } = useTrans();
</script>

<template>
    <div
        v-if="page.props.demoData"
        class="flex items-start gap-2.5 rounded-xl border border-warning/35 bg-warning/8 px-4 py-3 text-sm"
        role="note"
    >
        <FlaskConical
            class="mt-0.5 size-4 shrink-0 text-warning"
            aria-hidden="true"
        />
        <p class="text-muted-foreground">
            <span class="font-semibold text-foreground"
                >{{ t('Demo data') }}.</span
            >
            {{
                message ||
                t(
                    'These records are sample data for the pilot build and must not be used for religious observance until a licensed, reviewed source is connected.',
                )
            }}
        </p>
    </div>
</template>
