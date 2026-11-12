<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CreditCard, Landmark, ShieldCheck, Smartphone } from '@lucide/vue';
import { ref } from 'vue';
import BrandMark from '@/components/site/BrandMark.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    order: string;
    amount: string;
    reference: string;
    service: string;
    status: string;
    returnUrl: string;
}>();

const method = ref<'upi' | 'card' | 'netbanking'>('upi');
const processing = ref(false);

function complete(outcome: 'success' | 'failure' | 'pending') {
    processing.value = true;
    router.post(
        `/sandbox-gateway/${props.order}`,
        { outcome, method: method.value },
        { onFinish: () => (processing.value = false) },
    );
}
</script>

<template>
    <Head title="Sandbox payment">
        <meta name="robots" content="noindex" />
    </Head>
    <div
        class="grid min-h-screen place-items-center bg-[#eef1f7] px-4 py-10 text-[#0b1230]"
    >
        <div
            class="w-full max-w-md overflow-hidden rounded-3xl bg-white shadow-2xl ring-1 ring-black/5"
        >
            <div
                class="flex items-center justify-between bg-[#0b1230] px-6 py-4 text-white"
            >
                <div class="flex items-center gap-2">
                    <BrandMark :size="28" />
                    <div class="leading-tight">
                        <p class="text-sm font-semibold">Temple Astro</p>
                        <p class="text-[11px] text-white/60">
                            Order {{ order }}
                        </p>
                    </div>
                </div>
                <span
                    class="rounded-full bg-amber-400 px-2.5 py-1 text-[10px] font-bold tracking-wide text-black uppercase"
                    >Sandbox</span
                >
            </div>

            <div class="space-y-5 p-6">
                <div class="rounded-2xl bg-[#f5f7fc] p-4">
                    <p class="text-xs text-slate-500">
                        Paying for {{ reference }}
                    </p>
                    <p class="font-medium">{{ service }}</p>
                    <p class="mt-2 text-3xl font-bold">{{ amount }}</p>
                </div>

                <p
                    v-if="status !== 'pending'"
                    class="rounded-xl bg-slate-100 p-3 text-sm"
                >
                    This order is already <strong>{{ status }}</strong
                    >.
                    <a
                        :href="returnUrl"
                        class="font-semibold text-[#2449e0] underline"
                        >Return to Temple Astro</a
                    >
                </p>

                <template v-else>
                    <fieldset>
                        <legend class="mb-2 text-sm font-semibold">
                            Payment method (simulated)
                        </legend>
                        <div class="grid grid-cols-3 gap-2">
                            <label
                                v-for="option in [
                                    {
                                        v: 'upi',
                                        label: 'UPI',
                                        icon: Smartphone,
                                    },
                                    {
                                        v: 'card',
                                        label: 'Card',
                                        icon: CreditCard,
                                    },
                                    {
                                        v: 'netbanking',
                                        label: 'Net banking',
                                        icon: Landmark,
                                    },
                                ]"
                                :key="option.v"
                                class="flex cursor-pointer flex-col items-center gap-1 rounded-xl border p-3 text-xs font-medium has-[:checked]:border-[#2449e0] has-[:checked]:bg-[#2449e0]/5"
                            >
                                <input
                                    v-model="method"
                                    type="radio"
                                    :value="option.v"
                                    class="sr-only"
                                />
                                <component :is="option.icon" class="size-5" />
                                {{ option.label }}
                            </label>
                        </div>
                    </fieldset>

                    <p class="text-xs text-slate-500">
                        No card number, UPI PIN or bank login is collected.
                        Choose an outcome to simulate the gateway's signed
                        event.
                    </p>

                    <div class="grid gap-2">
                        <Button
                            class="h-11 bg-[#2449e0] text-white hover:bg-[#1d3cc0]"
                            :disabled="processing"
                            @click="complete('success')"
                        >
                            Pay {{ amount }}
                        </Button>
                        <div class="grid grid-cols-2 gap-2">
                            <Button
                                variant="outline"
                                class="border-slate-300 bg-white text-slate-800 hover:bg-slate-50"
                                :disabled="processing"
                                @click="complete('failure')"
                                >Simulate decline</Button
                            >
                            <Button
                                variant="outline"
                                class="border-slate-300 bg-white text-slate-800 hover:bg-slate-50"
                                :disabled="processing"
                                @click="complete('pending')"
                                >Return while pending</Button
                            >
                        </div>
                    </div>
                </template>

                <p
                    class="flex items-center justify-center gap-1.5 text-[11px] text-slate-500"
                >
                    <ShieldCheck class="size-3.5" /> Secured hosted checkout
                    simulator — replace with an approved gateway for live
                    payments.
                </p>
            </div>
        </div>
    </div>
</template>
