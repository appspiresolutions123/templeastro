<script setup lang="ts">
/*
 * Dialog wrapper for one partner form. The page owns the form state and handles `submit`.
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
import { useTrans } from '@/composables/useTrans';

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
        hideSubmit?: boolean;
    }>(),
    {
        description: '',
        submitLabel: '',
        processing: false,
        destructive: false,
        wide: false,
        disabled: false,
        hideSubmit: false,
    },
);

const emit = defineEmits<{ submit: [] }>();
const { t } = useTrans();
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
                    <Button
                        type="button"
                        variant="ghost"
                        @click="open = false"
                        >{{ hideSubmit ? t('Close') : t('Cancel') }}</Button
                    >
                    <Button
                        v-if="!hideSubmit"
                        type="submit"
                        :variant="destructive ? 'destructive' : 'default'"
                        :disabled="processing || disabled"
                    >
                        <Spinner v-if="processing" />
                        {{ submitLabel || t('Save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
