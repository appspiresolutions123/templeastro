<script setup lang="ts">
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';

/**
 * Accessible field wrapper: visible label, optional hint and an error linked via aria-describedby.
 */
const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        hint?: string;
        error?: string;
        required?: boolean;
    }>(),
    { hint: '', error: '', required: false },
);

const { t } = useTrans();

const describedBy = computed(
    () =>
        [
            props.hint ? `${props.id}-hint` : '',
            props.error ? `${props.id}-error` : '',
        ]
            .filter(Boolean)
            .join(' ') || undefined,
);
</script>

<template>
    <div class="grid gap-1.5">
        <label :for="id" class="text-sm font-medium">
            {{ label }}
            <span v-if="required" class="text-vermilion" aria-hidden="true"
                >*</span
            >
            <span v-if="required" class="sr-only">({{ t('required') }})</span>
        </label>
        <slot :describedBy="describedBy" :invalid="!!error" />
        <p v-if="hint" :id="`${id}-hint`" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p v-if="error" :id="`${id}-error`" class="text-sm text-vermilion">
            {{ error }}
        </p>
    </div>
</template>
