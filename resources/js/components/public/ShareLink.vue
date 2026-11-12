<script setup lang="ts">
import { Check, Link2, Share2 } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useTrans } from '@/composables/useTrans';

/**
 * Share the current page: the device share sheet where available (phones), otherwise copy
 * the link. No third-party scripts or tracking parameters are added.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        text?: string | null;
        variant?: 'pill' | 'button';
    }>(),
    { text: null, variant: 'pill' },
);

const { t } = useTrans();
const copied = ref(false);
const canShare = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

onMounted(() => {
    canShare.value =
        typeof navigator !== 'undefined' &&
        typeof navigator.share === 'function' &&
        window.matchMedia('(pointer: coarse)').matches;
});

onBeforeUnmount(() => clearTimeout(timer));

const url = () => window.location.href.split('#')[0];

async function copyLink() {
    try {
        await navigator.clipboard.writeText(url());
    } catch {
        const field = document.createElement('textarea');
        field.value = url();
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        document.execCommand('copy');
        field.remove();
    }

    copied.value = true;
    clearTimeout(timer);
    timer = setTimeout(() => (copied.value = false), 2500);
}

async function share() {
    if (canShare.value) {
        try {
            await navigator.share({
                title: props.title,
                text: props.text ?? undefined,
                url: url(),
            });

            return;
        } catch (error) {
            if ((error as DOMException)?.name === 'AbortError') {
                return;
            }
        }
    }

    await copyLink();
}
</script>

<template>
    <button
        type="button"
        class="inline-flex items-center gap-1.5 font-medium transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        :class="
            variant === 'pill'
                ? 'min-h-10 rounded-full border border-border bg-card px-4 text-sm font-semibold hover:border-primary/50'
                : 'h-10 rounded-xl border border-border px-4 text-sm hover:border-primary/50'
        "
        @click="share"
    >
        <Check v-if="copied" class="size-4 text-success" aria-hidden="true" />
        <Share2 v-else-if="canShare" class="size-4" aria-hidden="true" />
        <Link2 v-else class="size-4" aria-hidden="true" />
        {{ copied ? t('Link copied') : canShare ? t('Share') : t('Copy link') }}
        <span class="sr-only" aria-live="polite">{{
            copied ? t('Link copied to clipboard') : ''
        }}</span>
    </button>
</template>
