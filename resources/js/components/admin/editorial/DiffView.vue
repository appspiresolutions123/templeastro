<script setup lang="ts">
import { computed, ref } from 'vue';
import StructuredValue from './StructuredValue.vue';
import type { DiffRow } from '@/types/admin-editorial';

const props = withDefaults(
    defineProps<{
        rows: DiffRow[];
        beforeLabel?: string;
        afterLabel?: string;
    }>(),
    {
        beforeLabel: 'Live',
        afterLabel: 'This version',
    },
);

const showUnchanged = ref(false);

/** Plain text and numbers keep the struck-through / highlighted styling. */
const isScalar = (value: unknown) =>
    value === null || ['string', 'number', 'boolean'].includes(typeof value);
const changedCount = computed(() => props.rows.filter((r) => r.changed).length);
const visible = computed(() =>
    showUnchanged.value ? props.rows : props.rows.filter((r) => r.changed),
);
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <p>
                <strong>{{ changedCount }}</strong> of {{ rows.length }} fields
                changed
            </p>
            <label
                class="inline-flex items-center gap-2 text-xs text-muted-foreground"
            >
                <input
                    v-model="showUnchanged"
                    type="checkbox"
                    class="size-4 accent-[var(--primary)]"
                />
                Show unchanged fields
            </label>
        </div>
        <p
            v-if="!visible.length"
            class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
        >
            No field differences from the live record.
        </p>
        <div
            v-for="row in visible"
            :key="row.field"
            class="overflow-hidden rounded-xl border"
            :class="row.changed ? 'border-gold/40' : 'border-border'"
        >
            <div
                class="flex items-center justify-between gap-2 px-3 py-1.5 text-xs font-semibold"
                :class="
                    row.changed
                        ? 'bg-gold/10 text-gold'
                        : 'bg-muted/40 text-muted-foreground'
                "
            >
                <span>{{ row.label }}</span>
                <span>{{ row.changed ? 'Changed' : 'Unchanged' }}</span>
            </div>
            <div class="grid md:grid-cols-2">
                <div
                    class="min-w-0 border-b border-border p-3 md:border-r md:border-b-0"
                >
                    <p
                        class="mb-1 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        {{ beforeLabel }}
                    </p>
                    <div
                        class="max-h-96 overflow-auto"
                        :class="
                            row.changed && isScalar(row.before)
                                ? 'text-vermilion/90 line-through decoration-vermilion/40'
                                : ''
                        "
                    >
                        <StructuredValue
                            :value="row.before"
                            :compare="row.changed ? row.after : undefined"
                            side="before"
                        />
                    </div>
                </div>
                <div
                    class="min-w-0 p-3"
                    :class="row.changed ? 'bg-success/5' : ''"
                >
                    <p
                        class="mb-1 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        {{ afterLabel }}
                    </p>
                    <div
                        class="max-h-96 overflow-auto"
                        :class="
                            row.changed && isScalar(row.after)
                                ? 'text-success'
                                : ''
                        "
                    >
                        <StructuredValue
                            :value="row.after"
                            :compare="row.changed ? row.before : undefined"
                            side="after"
                        />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
