<script setup lang="ts">
/*
 * Profile completeness: a progress bar and each missing item as a link straight to the field
 * that fixes it. Finished items can be shown, ticked, below the open ones.
 */
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Circle } from '@lucide/vue';
import { computed } from 'vue';
import { useTrans } from '@/composables/useTrans';
import type { ChecklistItem } from '@/types/partner';

const props = withDefaults(
    defineProps<{ checklist: ChecklistItem[]; showDone?: boolean }>(),
    { showDone: false },
);

const { t } = useTrans();

const done = computed(() => props.checklist.filter((item) => item.done));
const todo = computed(() => props.checklist.filter((item) => !item.done));
const page = usePage();

/** Whether a checklist link points at a field on the page being shown. */
const onThisPage = (href: string) =>
    href.includes('#') && href.split('#')[0] === page.url.split(/[?#]/)[0];

/** Same-page links (e.g. on the profile itself) scroll to and focus the field instead of reloading. */
const jump = (event: MouseEvent, href: string) => {
    const hash = href.split('#')[1];

    if (!hash || !onThisPage(href)) {
        return;
    }

    const target = document.getElementById(hash);

    if (!target) {
        return;
    }

    event.preventDefault();
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    const focusable = target.matches('input, textarea, select, button')
        ? target
        : target.querySelector<HTMLElement>('input, textarea, button');
    focusable?.focus({ preventScroll: true });
};

const percent = computed(() =>
    props.checklist.length
        ? Math.round((done.value.length / props.checklist.length) * 100)
        : 100,
);
</script>

<template>
    <div class="grid gap-3">
        <div class="flex items-center gap-3">
            <div
                class="h-2 flex-1 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                :aria-valuenow="percent"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-label="t('Profile completeness')"
            >
                <div
                    class="h-full rounded-full bg-gradient-to-r from-primary to-gold transition-[width]"
                    :style="{ width: `${percent}%` }"
                />
            </div>
            <span class="text-sm font-semibold tabular-nums"
                >{{ percent }}%</span
            >
        </div>
        <ul v-if="todo.length" class="grid gap-0.5">
            <li v-for="item in todo" :key="item.key">
                <component
                    :is="onThisPage(item.href) ? 'a' : Link"
                    :href="item.href"
                    @click="jump($event, item.href)"
                    class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <Circle
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="flex-1">{{ item.label }}</span>
                    <span class="text-xs text-info">{{ t('Fix') }}</span>
                    <ArrowRight
                        class="size-3.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                </component>
            </li>
        </ul>
        <ul v-if="showDone && done.length" class="grid gap-0.5">
            <li
                v-for="item in done"
                :key="item.key"
                class="flex items-center gap-2 px-2 py-1 text-sm text-muted-foreground"
            >
                <CheckCircle2
                    class="size-4 shrink-0 text-success"
                    aria-hidden="true"
                />
                <span class="line-through decoration-muted-foreground/40">{{
                    item.label
                }}</span>
            </li>
        </ul>
    </div>
</template>
