<script setup lang="ts">
import { AlertTriangle } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useTrans } from '@/composables/useTrans';

const props = defineProps<{ errors: Record<string, string | undefined> }>();

const { t } = useTrans();
const box = ref<HTMLElement | null>(null);

const list = computed(
    () =>
        Object.entries(props.errors).filter(([, message]) => !!message) as [
            string,
            string,
        ][],
);

const fieldId = (key: string) => `field-${key.replace(/\./g, '-')}`;

watch(
    () => list.value.length,
    async (count, previous) => {
        if (count > 0 && count !== previous) {
            await nextTick();
            // Wait for Inertia to restore the preserved scroll position before moving focus.
            window.setTimeout(() => {
                const first =
                    document.getElementById(
                        fieldId(list.value[0]?.[0] ?? ''),
                    ) ?? box.value;
                first?.focus({ preventScroll: true });
                first?.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }, 80);
        }
    },
);

function jump(key: string) {
    const target = document.getElementById(fieldId(key));
    target?.focus();
    target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
}
</script>

<template>
    <div
        v-if="list.length"
        ref="box"
        tabindex="-1"
        role="alert"
        class="rounded-xl border border-vermilion/40 bg-vermilion/8 p-4 focus:outline-none"
    >
        <p class="flex items-center gap-2 font-semibold">
            <AlertTriangle class="size-4 text-vermilion" aria-hidden="true" />
            {{
                list.length === 1
                    ? t('Please fix 1 issue')
                    : t('Please fix :count issues', { count: list.length })
            }}
        </p>
        <ul
            class="mt-2 flex list-disc flex-col gap-1 pl-6 text-sm text-muted-foreground"
        >
            <li v-for="[key, message] in list" :key="key">
                <button
                    type="button"
                    class="text-left underline-offset-2 hover:underline"
                    @click="jump(key)"
                >
                    {{ message }}
                </button>
            </li>
        </ul>
    </div>
</template>
