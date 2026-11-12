<script setup lang="ts">
import {
    BadgeCheck,
    CalendarClock,
    Check,
    Orbit,
    Phone,
    UserRound,
    Video,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useTrans } from '@/composables/useTrans';

/*
 * Auto-playing phone mockup that demonstrates the consultation flow, like a short looping video.
 * Content is illustrative ("Example"), never presented as live activity.
 */
const { t } = useTrans();

const steps = computed(() => [
    { label: t('Choose an expert'), icon: UserRound },
    { label: t('Share birth details'), icon: Orbit },
    { label: t('Pick a time'), icon: CalendarClock },
    { label: t('Join the call'), icon: Video },
]);

const active = ref(0);
const typed = ref('');
let timer: ReturnType<typeof setInterval> | undefined;
let typing: ReturnType<typeof setInterval> | undefined;
const reduce = ref(false);

const typeText = (text: string) => {
    clearInterval(typing);
    typed.value = '';

    if (reduce.value) {
        typed.value = text;

        return;
    }

    let i = 0;
    typing = setInterval(() => {
        typed.value = text.slice(0, ++i);

        if (i >= text.length) {
            clearInterval(typing);
        }
    }, 55);
};

const go = (index: number) => {
    active.value = index;

    if (index === 1) {
        typeText('Will a job change next year suit me?');
    }
};

onMounted(() => {
    reduce.value = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    if (!reduce.value) {
        timer = setInterval(() => go((active.value + 1) % 4), 3600);
    }
});
onBeforeUnmount(() => {
    clearInterval(timer);
    clearInterval(typing);
});

const pick = (index: number) => {
    clearInterval(timer);
    go(index);
};
</script>

<template>
    <div class="relative mx-auto w-full max-w-[19rem]">
        <div
            class="absolute -inset-8 -z-10 rounded-full bg-gradient-to-br from-primary/40 via-vermilion/20 to-gold/30 blur-3xl"
            aria-hidden="true"
        />
        <!-- Phone frame -->
        <div
            class="relative rounded-[2.6rem] border border-white/15 bg-[#060a18] p-2.5 shadow-[0_40px_80px_-20px_rgba(0,0,0,.8)]"
        >
            <div
                class="absolute top-3 left-1/2 z-10 h-5 w-24 -translate-x-1/2 rounded-full bg-black"
                aria-hidden="true"
            />
            <div
                class="relative h-[34rem] overflow-hidden rounded-[2.1rem] bg-gradient-to-b from-[#0d1530] to-[#070c1c] text-white"
                aria-live="polite"
            >
                <div
                    class="flex items-center justify-between px-5 pt-9 pb-3 text-[11px] text-white/60"
                >
                    <span>{{ t('Example flow') }}</span>
                    <span>{{ active + 1 }}/4</span>
                </div>
                <div class="mx-4 h-1 overflow-hidden rounded-full bg-white/10">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-gold via-vermilion to-primary transition-all duration-700"
                        :style="{ width: `${((active + 1) / 4) * 100}%` }"
                    />
                </div>

                <Transition
                    mode="out-in"
                    enter-active-class="transition duration-500 ease-out"
                    enter-from-class="opacity-0 translate-x-6"
                    leave-active-class="transition duration-300 ease-in"
                    leave-to-class="opacity-0 -translate-x-6"
                >
                    <!-- 1. Choose expert -->
                    <div v-if="active === 0" key="s0" class="space-y-2.5 p-4">
                        <p class="text-sm font-semibold">
                            {{ t('Choose an expert') }}
                        </p>
                        <div class="flex gap-1.5 text-[10px]">
                            <span
                                class="rounded-full bg-gold px-2 py-0.5 font-semibold text-black"
                                >{{ t('Career') }}</span
                            >
                            <span
                                class="rounded-full bg-white/10 px-2 py-0.5"
                                >{{ t('Marriage') }}</span
                            >
                            <span
                                class="rounded-full bg-white/10 px-2 py-0.5"
                                >{{ t('Telugu') }}</span
                            >
                        </div>
                        <div
                            v-for="(n, i) in ['SD', 'KK', 'MR']"
                            :key="n"
                            class="flex items-center gap-3 rounded-2xl bg-white/5 p-3 ring-1"
                            :class="i === 0 ? 'ring-gold/70' : 'ring-white/10'"
                        >
                            <span
                                class="grid size-10 place-items-center rounded-xl text-xs font-bold"
                                :class="
                                    [
                                        'bg-gold text-black',
                                        'bg-primary',
                                        'bg-vermilion',
                                    ][i]
                                "
                                >{{ n }}</span
                            >
                            <div class="min-w-0 flex-1">
                                <p
                                    class="flex items-center gap-1 text-xs font-semibold"
                                >
                                    {{ t('Verified astrologer') }}
                                    <BadgeCheck
                                        class="size-3 text-emerald-400"
                                    />
                                </p>
                                <p class="text-[10px] text-white/60">
                                    {{
                                        [
                                            `${t(':minutes min', { minutes: 45 })} · ₹1,500`,
                                            `${t(':minutes min', { minutes: 30 })} · ₹1,100`,
                                            `${t(':minutes min', { minutes: 60 })} · ₹2,100`,
                                        ][i]
                                    }}
                                </p>
                            </div>
                            <span
                                v-if="i === 0"
                                class="grid size-5 place-items-center rounded-full bg-gold text-black"
                                ><Check class="size-3"
                            /></span>
                        </div>
                    </div>

                    <!-- 2. Birth details -->
                    <div
                        v-else-if="active === 1"
                        key="s1"
                        class="space-y-3 p-4"
                    >
                        <p class="text-sm font-semibold">
                            {{ t('Share birth details') }}
                        </p>
                        <div class="grid grid-cols-2 gap-2 text-[11px]">
                            <div
                                class="rounded-xl bg-white/5 p-2.5 ring-1 ring-white/10"
                            >
                                <p class="text-white/50">{{ t('Date') }}</p>
                                <p>12 Apr 1994</p>
                            </div>
                            <div
                                class="rounded-xl bg-white/5 p-2.5 ring-1 ring-white/10"
                            >
                                <p class="text-white/50">{{ t('Time') }}</p>
                                <p>06:45 · {{ t('known') }}</p>
                            </div>
                            <div
                                class="col-span-2 rounded-xl bg-white/5 p-2.5 ring-1 ring-white/10"
                            >
                                <p class="text-white/50">
                                    {{ t('Birthplace') }}
                                </p>
                                <p>Vijayawada</p>
                            </div>
                        </div>
                        <div
                            class="rounded-xl bg-white/5 p-3 text-[11px] ring-1 ring-gold/50"
                        >
                            <p class="text-white/50">
                                {{ t('Your question') }}
                            </p>
                            <p class="min-h-8">
                                {{ typed
                                }}<span
                                    class="ml-0.5 inline-block h-3 w-px animate-pulse bg-gold align-middle"
                                />
                            </p>
                        </div>
                        <p class="text-[10px] text-white/50">
                            {{
                                t(
                                    'Only what the astrologer needs. Unknown birth time is accepted.',
                                )
                            }}
                        </p>
                    </div>

                    <!-- 3. Pick time -->
                    <div
                        v-else-if="active === 2"
                        key="s2"
                        class="space-y-3 p-4"
                    >
                        <p class="text-sm font-semibold">
                            {{ t('Pick a time') }}
                        </p>
                        <div class="flex gap-1.5">
                            <div
                                v-for="(d, i) in [
                                    'Thu 5',
                                    'Fri 6',
                                    'Sat 7',
                                    'Sun 8',
                                ]"
                                :key="d"
                                class="flex-1 rounded-xl py-2 text-center text-[11px]"
                                :class="
                                    i === 1
                                        ? 'bg-primary font-semibold'
                                        : 'bg-white/5 ring-1 ring-white/10'
                                "
                            >
                                {{ d }}
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-1.5 text-[11px]">
                            <span
                                v-for="(s, i) in [
                                    '10:00',
                                    '12:00',
                                    '16:00',
                                    '19:00',
                                ]"
                                :key="s"
                                class="rounded-lg py-2 text-center"
                                :class="
                                    i === 2
                                        ? 'bg-gold font-semibold text-black'
                                        : 'bg-white/5 ring-1 ring-white/10'
                                "
                                >{{ s }}</span
                            >
                        </div>
                        <div class="flex gap-2 text-[11px]">
                            <span
                                class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-white/10 py-2 ring-1 ring-gold/60"
                                ><Video class="size-3.5" />
                                {{ t('Video') }}</span
                            >
                            <span
                                class="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-white/5 py-2 ring-1 ring-white/10"
                                ><Phone class="size-3.5" />
                                {{ t('Phone') }}</span
                            >
                        </div>
                        <div
                            class="rounded-xl bg-emerald-400/10 p-3 text-[11px] text-emerald-300 ring-1 ring-emerald-400/30"
                        >
                            {{ t('Fixed price ₹1,500 · 45 minutes · IST') }}
                        </div>
                    </div>

                    <!-- 4. Join call -->
                    <div
                        v-else
                        key="s3"
                        class="flex h-[26rem] flex-col items-center justify-center gap-4 p-5 text-center"
                    >
                        <div class="relative">
                            <span
                                class="absolute inset-0 animate-ping rounded-full bg-emerald-400/30"
                            />
                            <span
                                class="relative grid size-20 place-items-center rounded-full bg-gradient-to-br from-emerald-400 to-emerald-600"
                                ><Video class="size-9"
                            /></span>
                        </div>
                        <div>
                            <p class="text-base font-semibold">
                                {{ t('Your session is confirmed') }}
                            </p>
                            <p class="mt-1 text-[11px] text-white/60">
                                {{ t('Fri 6 Nov · 4:00 PM IST · 45 min') }}
                            </p>
                        </div>
                        <span
                            class="rounded-full bg-gold px-5 py-2 text-xs font-bold text-black"
                            >{{ t('Join video call') }}</span
                        >
                        <p class="text-[10px] text-white/50">
                            {{
                                t(
                                    'The link appears in your account 2 hours before the session.',
                                )
                            }}
                        </p>
                    </div>
                </Transition>
            </div>
        </div>

        <ol class="mt-6 grid grid-cols-4 gap-1.5">
            <li v-for="(step, i) in steps" :key="step.label">
                <button
                    type="button"
                    class="flex w-full flex-col items-center gap-1.5 rounded-xl p-2 text-center text-[11px] font-medium transition"
                    :class="
                        i === active
                            ? 'bg-primary/15 text-foreground ring-1 ring-primary/40'
                            : 'text-muted-foreground hover:bg-muted'
                    "
                    :aria-current="i === active ? 'step' : undefined"
                    @click="pick(i)"
                >
                    <component
                        :is="step.icon"
                        class="size-4"
                        :class="i === active ? 'text-gold' : ''"
                        aria-hidden="true"
                    />
                    {{ step.label }}
                </button>
            </li>
        </ol>
    </div>
</template>
