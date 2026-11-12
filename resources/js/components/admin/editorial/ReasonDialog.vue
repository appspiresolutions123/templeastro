<script setup lang="ts">
/*
 * Confirmation dialog that requires a written reason (audited actions:
 * return, rollback, unpublish, revoke, decline, flag changes).
 */
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import TextArea from './TextArea.vue';

const open = defineModel<boolean>('open', { default: false });

const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        url: string;
        method?: 'post' | 'put';
        confirmLabel?: string;
        destructive?: boolean;
        fieldLabel?: string;
        extra?: Record<string, unknown>;
    }>(),
    {
        description: '',
        method: 'post',
        confirmLabel: 'Confirm',
        destructive: false,
        fieldLabel: 'Reason',
        extra: () => ({}),
    },
);

const emit = defineEmits<{ done: [] }>();

const form = useForm({ reason: '' });

const domainError = computed(
    () => (form.errors as Record<string, string>).domain,
);

watch(open, (value) => {
    if (value) {
        form.reset();
        form.clearErrors();
    }
});

const submit = () => {
    form.transform((data) => ({ ...data, ...props.extra })).submit(
        props.method,
        props.url,
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                emit('done');
            },
        },
    );
};

const fieldId = `reason-${Math.random().toString(36).slice(2, 8)}`;
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description">{{
                        description
                    }}</DialogDescription>
                </DialogHeader>
                <slot />
                <div class="flex flex-col gap-1.5">
                    <label :for="fieldId" class="text-sm font-medium"
                        >{{ fieldLabel }}
                        <span class="text-vermilion" aria-hidden="true"
                            >*</span
                        ></label
                    >
                    <TextArea
                        :id="fieldId"
                        v-model="form.reason"
                        :rows="3"
                        :invalid="!!form.errors.reason"
                        :describedby="
                            form.errors.reason ? `${fieldId}-error` : undefined
                        "
                    />
                    <p
                        v-if="form.errors.reason"
                        :id="`${fieldId}-error`"
                        class="text-xs text-vermilion"
                        role="alert"
                    >
                        {{ form.errors.reason }}
                    </p>
                    <p
                        v-else-if="domainError"
                        class="text-xs text-vermilion"
                        role="alert"
                    >
                        {{ domainError }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Recorded in the audit log.
                    </p>
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :variant="destructive ? 'destructive' : 'default'"
                        :disabled="form.processing"
                        >{{ confirmLabel }}</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
