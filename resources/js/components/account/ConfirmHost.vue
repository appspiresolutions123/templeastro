<script setup lang="ts">
import { AlertTriangle, CircleHelp } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/composables/useTrans';
import { confirmState, settleConfirm } from './confirm';

const { t } = useTrans();

const onOpenChange = (open: boolean) => {
    if (!open) {
        settleConfirm(false);
    }
};
</script>

<template>
    <Dialog :open="confirmState.open" @update:open="onOpenChange">
        <DialogContent
            class="rounded-2xl border-border bg-card sm:max-w-md"
            :show-close-button="false"
        >
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-xl ring-1"
                    :class="
                        confirmState.destructive
                            ? 'bg-vermilion/12 text-vermilion ring-vermilion/30'
                            : 'bg-primary/12 text-info ring-primary/30'
                    "
                    aria-hidden="true"
                >
                    <AlertTriangle
                        v-if="confirmState.destructive"
                        class="size-5"
                    />
                    <CircleHelp v-else class="size-5" />
                </span>
                <div class="min-w-0 space-y-1.5">
                    <DialogTitle class="text-base leading-snug">{{
                        confirmState.title
                    }}</DialogTitle>
                    <DialogDescription
                        v-if="confirmState.description"
                        class="text-sm text-pretty"
                        >{{ confirmState.description }}</DialogDescription
                    >
                </div>
            </DialogHeader>
            <DialogFooter class="gap-2 sm:gap-2">
                <Button
                    variant="outline"
                    class="h-11 rounded-xl"
                    @click="settleConfirm(false)"
                    >{{
                        confirmState.cancelLabel ||
                        (confirmState.destructive ? t('Keep it') : t('Cancel'))
                    }}</Button
                >
                <Button
                    :variant="
                        confirmState.destructive ? 'destructive' : 'default'
                    "
                    class="h-11 rounded-xl"
                    @click="settleConfirm(true)"
                    >{{ confirmState.confirmLabel || t('Confirm') }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
