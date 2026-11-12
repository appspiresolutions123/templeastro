<script setup lang="ts">
/*
 * Label + control + hint + error, with the error associated via aria-describedby.
 * The slot receives { id, describedBy, invalid } to bind onto the control.
 */
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        error?: string;
        hint?: string;
        required?: boolean;
        class?: string;
    }>(),
    { error: '', hint: '', required: false, class: '' },
);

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
    <div class="grid gap-1.5" :class="props.class">
        <label :for="id" class="text-sm font-medium">
            {{ label
            }}<span v-if="required" class="text-vermilion" aria-hidden="true">
                *</span
            >
        </label>
        <slot :id="id" :described-by="describedBy" :invalid="!!error" />
        <p v-if="hint" :id="`${id}-hint`" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="`${id}-error`"
            class="text-sm text-vermilion"
            role="alert"
        >
            {{ error }}
        </p>
    </div>
</template>
