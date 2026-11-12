<script setup lang="ts">
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        error?: string;
        hint?: string;
        optional?: boolean;
        class?: string;
    }>(),
    { error: '', hint: '', optional: false, class: '' },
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
    <div class="flex flex-col gap-1.5" :class="props.class">
        <label :for="id" class="text-sm font-medium">
            {{ label }}
            <span v-if="optional" class="font-normal text-muted-foreground"
                >({{ t('optional') }})</span
            >
        </label>
        <p v-if="hint" :id="`${id}-hint`" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <slot :described-by="describedBy" :invalid="!!error" />
        <p
            v-if="error"
            :id="`${id}-error`"
            class="text-sm font-medium text-vermilion"
        >
            {{ error }}
        </p>
    </div>
</template>
