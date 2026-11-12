<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import type { CancellationTier } from '@/types/admin-editorial';

const model = defineModel<CancellationTier[] | null | undefined>({
    default: () => [],
});

const props = withDefaults(defineProps<{ errors?: Record<string, string> }>(), {
    errors: () => ({}),
});

const sorted = computed(() =>
    [...(model.value ?? [])].sort((a, b) => b.hours_before - a.hours_before),
);

const add = () => {
    model.value = [
        ...(model.value ?? []),
        { hours_before: 0, refund_percent: 0 },
    ];
};

const remove = (index: number) => {
    model.value = (model.value ?? []).filter((_, i) => i !== index);
};

const set = (index: number, key: keyof CancellationTier, value: string) => {
    const next = [...(model.value ?? [])];
    next[index] = { ...next[index], [key]: Number(value) };
    model.value = next;
};

const err = (index: number, key: string) =>
    props.errors[`data.rules.tiers.${index}.${key}`];
</script>

<template>
    <fieldset class="flex flex-col gap-3">
        <legend class="mb-1 text-sm font-medium">
            Cancellation refund tiers
        </legend>
        <p class="text-xs text-muted-foreground">
            Each tier applies when the devotee cancels at least the given hours
            before the appointment. Cancellations inside the smallest tier
            receive 0%.
        </p>
        <div
            v-for="(tier, index) in model ?? []"
            :key="index"
            class="grid grid-cols-[1fr_1fr_auto] items-end gap-2 rounded-xl border border-border bg-muted/20 p-3"
        >
            <div class="flex flex-col gap-1">
                <label
                    :for="`tier-${index}-hours`"
                    class="text-xs text-muted-foreground"
                    >Hours before</label
                >
                <Input
                    :id="`tier-${index}-hours`"
                    type="number"
                    min="0"
                    max="2160"
                    :model-value="tier.hours_before"
                    @update:model-value="
                        set(index, 'hours_before', String($event))
                    "
                />
                <p
                    v-if="err(index, 'hours_before')"
                    class="text-xs text-vermilion"
                    role="alert"
                >
                    {{ err(index, 'hours_before') }}
                </p>
            </div>
            <div class="flex flex-col gap-1">
                <label
                    :for="`tier-${index}-percent`"
                    class="text-xs text-muted-foreground"
                    >Refund %</label
                >
                <Input
                    :id="`tier-${index}-percent`"
                    type="number"
                    min="0"
                    max="100"
                    :model-value="tier.refund_percent"
                    @update:model-value="
                        set(index, 'refund_percent', String($event))
                    "
                />
                <p
                    v-if="err(index, 'refund_percent')"
                    class="text-xs text-vermilion"
                    role="alert"
                >
                    {{ err(index, 'refund_percent') }}
                </p>
            </div>
            <button
                type="button"
                class="grid size-9 place-items-center rounded-md text-muted-foreground hover:bg-vermilion/10 hover:text-vermilion"
                :aria-label="`Remove tier ${index + 1}`"
                @click="remove(index)"
            >
                <Trash2 class="size-4" />
            </button>
        </div>
        <button
            type="button"
            class="inline-flex w-fit items-center gap-1.5 rounded-md border border-dashed border-border px-3 py-2 text-sm hover:border-primary/50 hover:bg-primary/5"
            @click="add"
        >
            <Plus class="size-4" /> Add tier
        </button>
        <ol
            v-if="sorted.length"
            class="rounded-xl bg-gold/8 p-3 text-xs ring-1 ring-gold/25"
            aria-label="Tier summary"
        >
            <li v-for="tier in sorted" :key="tier.hours_before">
                ≥ {{ tier.hours_before }} h before → {{ tier.refund_percent }}%
                refund
            </li>
            <li>Later → 0% refund</li>
        </ol>
    </fieldset>
</template>
