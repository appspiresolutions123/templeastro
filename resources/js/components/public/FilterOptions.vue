<script setup lang="ts">
import { Check, ChevronDown } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { useTrans } from '@/composables/useTrans';

export type FilterOption = {
    value: string | null;
    label: string;
    count?: number | null;
};

/**
 * Single-choice filter group for the listing sidebar. Long groups show the first few options
 * with a "Show more" toggle; the selected option always stays visible.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        options: FilterOption[];
        modelValue: string | null;
        limit?: number;
    }>(),
    { limit: 6 },
);
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const { t } = useTrans();
const headingId = useId();
const expanded = ref(false);

const visible = computed(() => {
    if (expanded.value || props.options.length <= props.limit + 1) {
        return props.options;
    }

    const head = props.options.slice(0, props.limit);
    const selected = props.options.find(
        (option) => option.value === props.modelValue,
    );

    return selected && !head.includes(selected) ? [...head, selected] : head;
});

const hiddenCount = computed(() => props.options.length - visible.value.length);

function choose(value: string | null) {
    emit('update:modelValue', props.modelValue === value ? null : value);
}
</script>

<template>
    <fieldset class="flex min-w-0 flex-col gap-1.5">
        <legend
            :id="headingId"
            class="mb-1.5 text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
        >
            {{ label }}
        </legend>
        <ul class="flex flex-col gap-0.5">
            <li v-for="option in visible" :key="option.value ?? 'any'">
                <button
                    type="button"
                    :aria-pressed="modelValue === option.value"
                    class="group flex min-h-10 w-full items-center gap-3 rounded-xl px-2.5 py-1.5 text-left text-sm transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="
                        modelValue === option.value
                            ? 'bg-primary/15 font-semibold text-foreground'
                            : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                    "
                    @click="choose(option.value)"
                >
                    <span
                        class="grid size-[18px] shrink-0 place-items-center rounded-full border transition"
                        :class="
                            modelValue === option.value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border group-hover:border-primary/60'
                        "
                        aria-hidden="true"
                    >
                        <Check
                            v-if="modelValue === option.value"
                            class="size-3"
                            stroke-width="3"
                        />
                    </span>
                    <span class="min-w-0 flex-1 leading-snug break-words">{{
                        option.label
                    }}</span>
                    <span
                        v-if="
                            option.count !== undefined && option.count !== null
                        "
                        class="shrink-0 text-xs text-muted-foreground tabular-nums"
                        >{{ option.count }}</span
                    >
                </button>
            </li>
        </ul>
        <button
            v-if="hiddenCount > 0 || expanded"
            type="button"
            class="inline-flex w-fit items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold text-info transition hover:bg-primary/10"
            :aria-expanded="expanded"
            @click="expanded = !expanded"
        >
            {{
                expanded
                    ? t('Show fewer')
                    : t('Show :count more', { count: hiddenCount })
            }}
            <ChevronDown
                class="size-3.5 transition"
                :class="expanded ? 'rotate-180' : ''"
                aria-hidden="true"
            />
        </button>
    </fieldset>
</template>
