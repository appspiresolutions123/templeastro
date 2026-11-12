<script setup lang="ts">
import { Pause, Play } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useTrans } from '@/composables/useTrans';

/*
 * Silent, looping background video (GIF-like) with its poster underneath.
 *
 * - Place inside a `relative isolate` parent: media sits at -z-20, the default slot (overlay
 *   gradients) at -z-10, and the optional pause/play button above the content. The wrapper
 *   ignores pointer events, so it never blocks the content.
 * - Lazy: the video source is attached only when the element comes near the viewport (eager
 *   for the hero), and the video pauses whenever it scrolls out of view to save CPU.
 * - prefers-reduced-motion and Save-Data show the poster only; no video is downloaded.
 * - If the video cannot play, the poster stays visible.
 * - `toggle` adds an accessible pause/play button (WCAG 2.2.2) for large backgrounds.
 */
const props = withDefaults(
    defineProps<{
        src: string | null;
        poster?: string | null;
        eager?: boolean;
        toggle?: boolean;
        toggleClass?: string;
        mediaClass?: string;
    }>(),
    {
        poster: null,
        eager: false,
        toggle: false,
        toggleClass: 'right-4 bottom-4',
        mediaClass: '',
    },
);

const { t } = useTrans();

const root = ref<HTMLElement | null>(null);
const video = ref<HTMLVideoElement | null>(null);
const activeSrc = ref<string | null>(null);
const motionAllowed = ref(false);
const ready = ref(false);
const failed = ref(false);
const userPaused = ref(false);
const inView = ref(false);

let observer: IntersectionObserver | undefined;
let motionQuery: MediaQueryList | undefined;

const play = () => {
    const element = video.value;

    if (!element || !activeSrc.value || userPaused.value || failed.value) {
        return;
    }

    element.muted = true;
    element.play().catch(() => {
        /* Autoplay refused (e.g. Low Power Mode): the poster stays visible. */
    });
};

const pause = () => video.value?.pause();

const start = () => {
    if (!props.src || !motionAllowed.value) {
        activeSrc.value = null;

        return;
    }

    if (props.eager || inView.value) {
        activeSrc.value = props.src;
    }
};

const onMotionChange = () => {
    motionAllowed.value = !motionQuery?.matches;

    if (!motionAllowed.value) {
        pause();
        activeSrc.value = null;
        ready.value = false;
    } else {
        start();
    }
};

onMounted(() => {
    const saveData = Boolean(
        (navigator as Navigator & { connection?: { saveData?: boolean } })
            .connection?.saveData,
    );

    motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    motionAllowed.value = !motionQuery.matches && !saveData;

    if (!saveData) {
        motionQuery.addEventListener('change', onMotionChange);
    }

    if ('IntersectionObserver' in window && root.value) {
        observer = new IntersectionObserver(
            ([entry]) => {
                inView.value = entry.isIntersecting;

                if (entry.isIntersecting) {
                    start();
                    play();
                } else {
                    pause();
                }
            },
            { rootMargin: '200px 0px' },
        );
        observer.observe(root.value);
    } else {
        inView.value = true;
    }

    start();
});

onBeforeUnmount(() => {
    observer?.disconnect();
    motionQuery?.removeEventListener('change', onMotionChange);
});

watch(
    () => props.src,
    () => {
        ready.value = false;
        failed.value = false;
        activeSrc.value = null;
        start();
    },
);

const onCanPlay = () => {
    if (inView.value || props.eager) {
        play();
    }
};

const togglePlayback = () => {
    userPaused.value = !userPaused.value;

    if (userPaused.value) {
        pause();
    } else {
        play();
    }
};
</script>

<template>
    <div ref="root" class="pointer-events-none absolute inset-0">
        <div class="absolute inset-0 -z-20 overflow-hidden" aria-hidden="true">
            <img
                v-if="poster"
                :src="poster"
                alt=""
                class="absolute inset-0 size-full object-cover"
                :class="mediaClass"
                :loading="eager ? 'eager' : 'lazy'"
                :fetchpriority="eager ? 'high' : 'auto'"
                decoding="async"
            />
            <video
                v-if="activeSrc && !failed"
                ref="video"
                class="absolute inset-0 size-full object-cover transition-opacity duration-1000"
                :class="[mediaClass, ready ? 'opacity-100' : 'opacity-0']"
                :src="activeSrc"
                :poster="poster ?? undefined"
                autoplay
                muted
                loop
                playsinline
                disablepictureinpicture
                disableremoteplayback
                :preload="eager ? 'auto' : 'metadata'"
                tabindex="-1"
                data-background-video
                @canplay="onCanPlay"
                @playing="ready = true"
                @error="failed = true"
            />
        </div>
        <div v-if="$slots.default" class="absolute inset-0 -z-10">
            <slot />
        </div>
        <button
            v-if="toggle && activeSrc && !failed"
            type="button"
            class="pointer-events-auto absolute z-20 grid size-9 place-items-center rounded-full border border-white/25 bg-black/40 text-white backdrop-blur-md transition hover:bg-black/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold"
            :class="toggleClass"
            :aria-label="
                userPaused
                    ? t('Play background video')
                    : t('Pause background video')
            "
            @click="togglePlayback"
        >
            <Play v-if="userPaused" class="size-4" aria-hidden="true" />
            <Pause v-else class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
