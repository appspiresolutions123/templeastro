<script setup lang="ts">
/*
 * Label + control + hint + error, with ids wired for aria-describedby.
 * The slot receives `{ id, describedby, invalid }` to bind onto the control.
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
    { error: undefined, hint: undefined, required: false, class: '' },
);

const describedby = computed(
    () =>
        [
            props.hint ? `${props.id}-hint` : null,
            props.error ? `${props.id}-error` : null,
        ]
            .filter(Boolean)
            .join(' ') || undefined,
);
</script>

<template>
    <div class="flex min-w-0 flex-col gap-1.5" :class="props.class">
        <label :for="id" class="text-sm font-medium">
            {{ label
            }}<span v-if="required" class="text-vermilion" aria-hidden="true">
                *</span
            >
        </label>
        <slot :id="id" :describedby="describedby" :invalid="!!error" />
        <p v-if="hint" :id="`${id}-hint`" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="`${id}-error`"
            class="text-xs font-medium text-vermilion"
            role="alert"
        >
            {{ error }}
        </p>
    </div>
</template>
