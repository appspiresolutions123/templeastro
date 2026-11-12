<script setup lang="ts">
/*
 * Heart toggle that saves a public record to the devotee's family hub.
 * Guests are sent to sign-in and brought back; staff accounts do not see it.
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import { Heart } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useTrans } from '@/composables/useTrans';
import { withBasePath } from '@/lib/basePath';
import { localePath } from '@/lib/links';
import { store as saveItem } from '@/routes/account/saved';
import type { SaveableType } from '@/types/ecosystem';

const props = withDefaults(
    defineProps<{
        type: SaveableType;
        id: number;
        name: string;
        variant?: 'icon' | 'pill';
    }>(),
    { variant: 'icon' },
);

const page = usePage();
const { t, locale } = useTrans();
const busy = ref(false);

const user = computed(() => page.props.auth?.user ?? null);
const isSaved = computed(() =>
    (page.props.saved ?? []).includes(`${props.type}:${props.id}`),
);
const label = computed(() =>
    isSaved.value
        ? t('Remove :name from saved', { name: props.name })
        : t('Save :name', { name: props.name }),
);
const signInUrl = computed(() =>
    localePath(
        locale.value,
        `/sign-in?return=${encodeURIComponent(withBasePath(page.url))}`,
    ),
);

const toggle = () => {
    if (busy.value) {
        return;
    }

    busy.value = true;
    router.post(
        saveItem.url(),
        { type: props.type, id: props.id },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (busy.value = false),
        },
    );
};

const classes = computed(() =>
    props.variant === 'pill'
        ? 'inline-flex min-h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition'
        : 'grid size-9 place-items-center rounded-full border backdrop-blur transition',
);
const tone = computed(() =>
    isSaved.value
        ? 'border-vermilion/50 bg-vermilion/15 text-vermilion'
        : 'border-white/15 bg-black/35 text-white/90 hover:border-vermilion/50 hover:text-vermilion',
);
const pillTone = computed(() =>
    isSaved.value
        ? 'border-vermilion/50 bg-vermilion/12 text-vermilion'
        : 'border-border bg-card text-foreground hover:border-vermilion/50',
);
</script>

<template>
    <Link
        v-if="!user"
        :href="signInUrl"
        :class="[classes, variant === 'pill' ? pillTone : tone]"
        :aria-label="variant === 'icon' ? label : undefined"
        :title="t('Sign in to save')"
    >
        <Heart class="size-4" aria-hidden="true" />
        <span v-if="variant === 'pill'">{{ t('Save') }}</span>
    </Link>
    <button
        v-else-if="!user.is_staff"
        type="button"
        :class="[classes, variant === 'pill' ? pillTone : tone]"
        :aria-pressed="isSaved"
        :aria-label="variant === 'icon' ? label : undefined"
        :title="label"
        :disabled="busy"
        @click.stop.prevent="toggle"
    >
        <Heart
            class="size-4"
            :class="isSaved ? 'fill-current' : ''"
            aria-hidden="true"
        />
        <span v-if="variant === 'pill'">{{
            isSaved ? t('Saved') : t('Save')
        }}</span>
    </button>
</template>
