import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';

/**
 * Counts from 0 to `target` once the element scrolls into view (instant with reduced motion).
 */
export function useCountUp(
    target: () => number,
    el: Ref<HTMLElement | null>,
    duration = 1400,
) {
    const value = ref(0);
    let io: IntersectionObserver | null = null;
    let frame = 0;

    const run = () => {
        const end = target();
        const reduce = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        if (reduce) {
            value.value = end;

            return;
        }

        const start = performance.now();
        const tick = (now: number) => {
            const progress = Math.min(1, (now - start) / duration);
            value.value = Math.round(end * (1 - Math.pow(1 - progress, 3)));

            if (progress < 1) {
                frame = requestAnimationFrame(tick);
            }
        };

        frame = requestAnimationFrame(tick);
    };

    onMounted(() => {
        if (!el.value || !('IntersectionObserver' in window)) {
            value.value = target();

            return;
        }

        io = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                run();
                io?.disconnect();
            }
        });
        io.observe(el.value);
    });

    onBeforeUnmount(() => {
        io?.disconnect();
        cancelAnimationFrame(frame);
    });

    return value;
}
