<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type { StripDay } from '@/types/services';

const props = withDefaults(
    defineProps<{
        days: StripDay[];
        modelValue: string | null;
        counts: Record<string, number>;
        error?: string;
    }>(),
    { error: '' },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const page = ref<HTMLElement | null>(null);
const { t, locale } = useTrans();

const intl = computed(() => (locale.value === 'te' ? 'te-IN' : 'en-IN'));
const parts = (iso: string) => {
    const d = new Date(`${iso}T12:00:00+05:30`);

    return {
        weekday: new Intl.DateTimeFormat(intl.value, {
            weekday: 'short',
            timeZone: 'Asia/Kolkata',
        }).format(d),
        day: new Intl.DateTimeFormat(intl.value, {
            day: 'numeric',
            timeZone: 'Asia/Kolkata',
        }).format(d),
        month: new Intl.DateTimeFormat(intl.value, {
            month: 'short',
            timeZone: 'Asia/Kolkata',
        }).format(d),
        long: new Intl.DateTimeFormat(intl.value, {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            timeZone: 'Asia/Kolkata',
        }).format(d),
    };
};

const enabled = computed(() => props.days.filter((d) => !d.disabled));

function scroll(direction: 1 | -1) {
    page.value?.scrollBy({ left: direction * 320, behavior: 'smooth' });
}

function onKey(event: KeyboardEvent, index: number) {
    const order = enabled.value.map((d) => d.date);
    const current = order.indexOf(props.days[index].date);
    const nextIndex =
        event.key === 'ArrowRight'
            ? current + 1
            : event.key === 'ArrowLeft'
              ? current - 1
              : -2;

    if (nextIndex >= 0 && nextIndex < order.length) {
        event.preventDefault();
        emit('update:modelValue', order[nextIndex]);
        nextTick(() =>
            document.getElementById(`day-${order[nextIndex]}`)?.focus(),
        );
    }
}

onMounted(() => {
    if (props.modelValue) {
        document
            .getElementById(`day-${props.modelValue}`)
            ?.scrollIntoView({ block: 'nearest', inline: 'center' });
    }
});
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-2">
            <p id="date-strip-label" class="text-sm font-medium">
                {{ t('Preferred date') }}
            </p>
            <div class="hidden gap-1 sm:flex">
                <button
                    type="button"
                    class="grid size-9 grid-cols-1 place-items-center rounded-full border border-border hover:bg-muted"
                    :aria-label="t('Earlier dates')"
                    @click="scroll(-1)"
                >
                    <ChevronLeft class="size-4" />
                </button>
                <button
                    type="button"
                    class="grid size-9 grid-cols-1 place-items-center rounded-full border border-border hover:bg-muted"
                    :aria-label="t('Later dates')"
                    @click="scroll(1)"
                >
                    <ChevronRight class="size-4" />
                </button>
            </div>
        </div>
        <div
            id="field-preferred_date"
            ref="page"
            role="radiogroup"
            aria-labelledby="date-strip-label"
            :aria-describedby="error ? 'preferred_date-error' : undefined"
            tabindex="-1"
            class="-mx-1 scrollbar-none flex snap-x gap-2 overflow-x-auto px-1 py-1 focus:outline-none"
        >
            <button
                v-for="(day, index) in days"
                :id="`day-${day.date}`"
                :key="day.date"
                type="button"
                role="radio"
                :aria-checked="modelValue === day.date"
                :aria-disabled="day.disabled || undefined"
                :aria-label="`${parts(day.date).long}${day.disabled ? ` — ${t('too soon for this service')}` : ''}`"
                :tabindex="
                    modelValue === day.date ||
                    (!modelValue && day.date === enabled[0]?.date)
                        ? 0
                        : -1
                "
                :disabled="day.disabled"
                class="flex w-16 shrink-0 snap-start flex-col items-center gap-0.5 rounded-2xl border px-2 py-2.5 transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                :class="
                    day.disabled
                        ? 'cursor-not-allowed border-border/50 text-muted-foreground/50'
                        : modelValue === day.date
                          ? 'border-primary bg-primary text-primary-foreground shadow-[0_0_0_4px_var(--glow-blue)]'
                          : 'border-border bg-card hover:border-primary/50'
                "
                @click="emit('update:modelValue', day.date)"
                @keydown="onKey($event, index)"
            >
                <span class="text-[11px] uppercase opacity-80">{{
                    parts(day.date).weekday
                }}</span>
                <span class="text-lg leading-none font-bold">{{
                    parts(day.date).day
                }}</span>
                <span class="text-[11px] opacity-80">{{
                    parts(day.date).month
                }}</span>
                <span
                    class="mt-1 size-1.5 rounded-full"
                    :class="
                        day.disabled
                            ? 'bg-transparent'
                            : (counts[day.date] ?? 0) > 0
                              ? modelValue === day.date
                                  ? 'bg-primary-foreground'
                                  : 'bg-success'
                              : 'bg-muted-foreground/40'
                    "
                    aria-hidden="true"
                />
            </button>
        </div>
        <p class="flex flex-wrap gap-4 text-xs text-muted-foreground">
            <span class="inline-flex items-center gap-1.5"
                ><span
                    class="size-1.5 rounded-full bg-success"
                    aria-hidden="true"
                />{{ t('Open provider times') }}</span
            >
            <span class="inline-flex items-center gap-1.5"
                ><span
                    class="size-1.5 rounded-full bg-muted-foreground/40"
                    aria-hidden="true"
                />{{ t('Request only') }}</span
            >
        </p>
        <p
            v-if="error"
            id="preferred_date-error"
            class="text-sm font-medium text-vermilion"
        >
            {{ error }}
        </p>
    </div>
</template>
