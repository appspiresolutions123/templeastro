<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useTrans } from '@/composables/useTrans';

const props = defineProps<{ sections: { id: string; label: string }[] }>();

const { t } = useTrans();
const active = ref(props.sections[0]?.id ?? '');
let observer: IntersectionObserver | null = null;

onMounted(() => {
    observer = new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((e) => e.isIntersecting)
                .sort(
                    (a, b) =>
                        a.boundingClientRect.top - b.boundingClientRect.top,
                );

            if (visible[0]) {
                active.value = visible[0].target.id;
            }
        },
        { rootMargin: '-140px 0px -60% 0px' },
    );

    props.sections.forEach((section) => {
        const el = document.getElementById(section.id);

        if (el) {
            observer?.observe(el);
        }
    });
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <nav
        :aria-label="t('On this page')"
        class="sticky top-16 z-30 -mx-4 border-b border-border/60 px-4 glass sm:-mx-6 sm:px-6 lg:top-28 lg:mx-0 lg:rounded-2xl lg:border lg:px-2"
    >
        <ul class="scrollbar-none flex gap-1 overflow-x-auto py-2">
            <li v-for="section in sections" :key="section.id" class="shrink-0">
                <a
                    :href="`#${section.id}`"
                    :aria-current="
                        active === section.id ? 'location' : undefined
                    "
                    class="inline-flex min-h-9 items-center rounded-full px-3.5 text-sm font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="
                        active === section.id
                            ? 'bg-primary/15 text-foreground ring-1 ring-primary/40'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="active = section.id"
                    >{{ section.label }}</a
                >
            </li>
        </ul>
    </nav>
</template>
