<script setup lang="ts">
/*
 * Renders the confirmation requested through useConfirm(). Mounted once in PartnerLayout.
 */
import { TriangleAlert } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTrans } from '@/composables/useTrans';
import { confirmState, settleConfirm } from '@/components/partner/useConfirm';

const { t } = useTrans();

const onOpenChange = (open: boolean) => {
    if (!open) {
        settleConfirm(false);
    }
};
</script>

<template>
    <Dialog :open="confirmState.open" @update:open="onOpenChange">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <div class="flex items-start gap-3">
                    <span
                        v-if="confirmState.destructive"
                        class="grid size-9 shrink-0 place-items-center rounded-full bg-vermilion/15 text-vermilion"
                        aria-hidden="true"
                    >
                        <TriangleAlert class="size-4" />
                    </span>
                    <div class="grid gap-1.5 text-left">
                        <DialogTitle>{{ confirmState.title }}</DialogTitle>
                        <DialogDescription v-if="confirmState.description">{{
                            confirmState.description
                        }}</DialogDescription>
                    </div>
                </div>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    @click="settleConfirm(false)"
                    >{{ t('Cancel') }}</Button
                >
                <Button
                    type="button"
                    :variant="
                        confirmState.destructive ? 'destructive' : 'default'
                    "
                    @click="settleConfirm(true)"
                    >{{ confirmState.confirmLabel }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
