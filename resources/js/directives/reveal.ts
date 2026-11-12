import type { Directive } from 'vue';

/**
 * v-reveal: fades/slides an element in when it enters the viewport.
 * Optional value = delay in ms (for staggered grids). Respects reduced motion via CSS.
 */
let observer: IntersectionObserver | null = null;

const getObserver = () => {
    if (
        observer ||
        typeof window === 'undefined' ||
        !('IntersectionObserver' in window)
    ) {
        return observer;
    }

    observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    observer?.unobserve(entry.target);
                }
            }
        },
        { rootMargin: '0px 0px -8% 0px', threshold: 0.08 },
    );

    return observer;
};

export const reveal: Directive<HTMLElement, number | undefined> = {
    mounted(el, binding) {
        el.classList.add('reveal');

        if (binding.value) {
            el.style.transitionDelay = `${binding.value}ms`;
        }

        const io = getObserver();

        if (!io) {
            el.classList.add('is-revealed');

            return;
        }

        io.observe(el);

        // Anything already on screen at load is revealed on the next frame, never left waiting
        // for an observer callback; a timed fallback guarantees content is never left hidden.
        requestAnimationFrame(() => {
            const rect = el.getBoundingClientRect();

            if (rect.top < window.innerHeight && rect.bottom > 0) {
                el.classList.add('is-revealed');
                io.unobserve(el);
            }
        });

        window.setTimeout(() => {
            if (
                !el.classList.contains('is-revealed') &&
                el.getBoundingClientRect().top < window.innerHeight * 1.5
            ) {
                el.classList.add('is-revealed');
            }
        }, 2500);
    },
    unmounted(el) {
        observer?.unobserve(el);
    },
};
