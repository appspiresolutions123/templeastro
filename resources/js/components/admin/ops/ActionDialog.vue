<script setup lang="ts">
/*
 * Dialog wrapper for a single admin action form. The page owns the form state (useForm)
 * and handles `submit`; the dialog closes when `open` is set to false by the page.
 */
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

const open = defineModel<boolean>('open', { default: false });

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        submitLabel?: string;
        processing?: boolean;
        destructive?: boolean;
        wide?: boolean;
        disabled?: boolean;
    }>(),
    {
        description: '',
        submitLabel: 'Save',
        processing: false,
        destructive: false,
        wide: false,
        disabled: false,
    },
);

const emit = defineEmits<{ submit: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            :class="
                wide
                    ? 'max-h-[90svh] overflow-y-auto sm:max-w-2xl'
                    : 'max-h-[90svh] overflow-y-auto sm:max-w-lg'
            "
        >
            <form
                class="grid gap-5"
                novalidate
                @submit.prevent="emit('submit')"
            >
                <DialogHeader>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description">{{
                        description
                    }}</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4">
                    <slot />
                </div>
                <DialogFooter class="gap-2">
                    <Button type="button" variant="ghost" @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :variant="destructive ? 'destructive' : 'default'"
                        :disabled="processing || disabled"
                    >
                        <Spinner v-if="processing" />
                        {{ submitLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
