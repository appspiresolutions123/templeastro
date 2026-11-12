<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import { store } from '@/actions/App/Http/Controllers/Partner/ProfileController';
import { withdraw } from '@/actions/App/Http/Controllers/Partner/SubmissionController';
import FormField from '@/components/admin/ops/FormField.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import TextArea from '@/components/admin/ops/TextArea.vue';
import CheckboxGroup from '@/components/admin/ops/providers/CheckboxGroup.vue';
import TagInput from '@/components/admin/ops/providers/TagInput.vue';
import CompletenessMeter from '@/components/partner/CompletenessMeter.vue';
import ImagePicker from '@/components/partner/ImagePicker.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import ProposalSummary from '@/components/partner/ProposalSummary.vue';
import { useConfirm } from '@/components/partner/useConfirm';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type {
    ChecklistItem,
    PartnerOption,
    ProfileValues,
    SubmissionRow,
} from '@/types/partner';

const props = defineProps<{
    profile: ProfileValues;
    photoUrl: string | null;
    pending: SubmissionRow | null;
    rejected: SubmissionRow | null;
    modes: PartnerOption[];
    cities: PartnerOption<number>[];
    checklist: ChecklistItem[];
}>();

const { t } = useTrans();
const { dateTime } = useFormat();

const form = useForm({
    name: props.profile.name,
    headline: props.profile.headline ?? '',
    bio: props.profile.bio ?? '',
    languages: [...props.profile.languages],
    specializations: [...props.profile.specializations],
    traditions: [...props.profile.traditions],
    experience_years: (props.profile.experience_years ?? '') as number | string,
    service_city_ids: [...props.profile.service_city_ids],
    delivery_modes: [...props.profile.delivery_modes],
    photo_path: props.profile.photo_path,
    te_name: props.profile.te.name ?? '',
    te_headline: props.profile.te.headline ?? '',
    te_bio: props.profile.te.bio ?? '',
});

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            experience_years:
                data.experience_years === '' ? null : data.experience_years,
        }))
        .post(store.url(), { preserveScroll: true });

/* Profile items only: service and availability items live on their own pages. */
const profileChecklist = computed(() =>
    props.checklist.filter((item) => item.href.startsWith('/partner/profile')),
);
const profileComplete = computed(() =>
    profileChecklist.value.every((item) => item.done),
);

/* Arriving from a checklist link (e.g. #bio): bring that field into view and focus it, after
 * Inertia has finished restoring the scroll position for the visit. */
const focusHashTarget = () => {
    const id = decodeURIComponent(window.location.hash.slice(1));
    const target = id ? document.getElementById(id) : null;

    if (!target) {
        return;
    }

    target.scrollIntoView({ block: 'center' });
    const focusable = target.matches('input, textarea, select, button')
        ? target
        : target.querySelector<HTMLElement>('input, textarea, button');
    focusable?.focus({ preventScroll: true });
};

onMounted(async () => {
    await nextTick();
    window.setTimeout(focusHashTarget, 120);
});

const withdrawing = ref(false);
const confirm = useConfirm();
const withdrawPending = async () => {
    if (
        !props.pending ||
        !(await confirm({
            title: t('Withdraw this pending profile change?'),
            description: t('Devotees keep seeing your current profile.'),
            confirmLabel: t('Withdraw request'),
        }))
    ) {
        return;
    }

    router.post(
        withdraw.url(props.pending.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (withdrawing.value = true),
            onFinish: () => (withdrawing.value = false),
        },
    );
};
</script>

<template>
    <Head :title="t('My profile')" />

    <div class="flex flex-col gap-6">
        <PartnerPageHeader
            :title="t('My profile')"
            :description="
                t(
                    'What devotees see about you. Changes go live after the Temple Astro team approves them.',
                )
            "
        />

        <InfoCallout
            v-if="pending"
            tone="gold"
            :title="t('Profile change awaiting approval')"
        >
            <p>
                {{
                    t(
                        'Sent :date. Devotees see your current profile until it is approved. Sending another change replaces this one.',
                        { date: dateTime(pending.created_at) },
                    )
                }}
            </p>
            <details class="mt-3 text-sm">
                <summary
                    class="cursor-pointer text-muted-foreground hover:text-foreground"
                >
                    {{ t('Show what you sent') }}
                </summary>
                <div class="mt-2 rounded-lg border border-border bg-card p-3">
                    <ProposalSummary
                        :data="pending.data"
                        :cities="cities"
                        :modes="modes"
                    />
                </div>
            </details>
            <Button
                class="mt-3"
                variant="outline"
                size="sm"
                :disabled="withdrawing"
                @click="withdrawPending"
                >{{ t('Withdraw request') }}</Button
            >
        </InfoCallout>

        <InfoCallout
            v-else-if="rejected"
            tone="danger"
            :title="t('Your last profile change was returned')"
        >
            <p v-if="rejected.review_note">
                <span class="font-medium">{{ t('Admin note') }}:</span>
                {{ rejected.review_note }}
            </p>
            <p>{{ t('Update the details below and send them again.') }}</p>
        </InfoCallout>

        <Panel
            v-if="!profileComplete"
            :title="t('Finish your profile')"
            :description="
                t(
                    'Complete profiles are easier for devotees to trust. Tap an item to jump to it.',
                )
            "
        >
            <CompletenessMeter :checklist="profileChecklist" show-done />
        </Panel>

        <form class="grid gap-6" novalidate @submit.prevent="submit">
            <Panel :title="t('About you')">
                <div class="grid gap-4 md:grid-cols-2">
                    <FormField
                        id="name"
                        :label="t('Name shown to devotees')"
                        required
                        :error="form.errors.name"
                    >
                        <Input id="name" v-model="form.name" maxlength="120" />
                    </FormField>
                    <FormField
                        id="experience"
                        :label="t('Years of experience')"
                        :error="form.errors.experience_years"
                    >
                        <Input
                            id="experience"
                            v-model="form.experience_years"
                            type="number"
                            min="0"
                            max="80"
                        />
                    </FormField>
                    <FormField
                        id="headline"
                        :label="t('Headline')"
                        :hint="
                            t(
                                'One line, e.g. Smarta purohit for homams and vratams',
                            )
                        "
                        class="md:col-span-2"
                        :error="form.errors.headline"
                    >
                        <Input
                            id="headline"
                            v-model="form.headline"
                            maxlength="160"
                        />
                    </FormField>
                    <FormField
                        id="bio"
                        :label="t('Bio')"
                        :hint="
                            t(
                                'Your training, experience and how you work with families.',
                            )
                        "
                        class="md:col-span-2"
                        :error="form.errors.bio"
                    >
                        <TextArea
                            id="bio"
                            v-model="form.bio"
                            :rows="6"
                            maxlength="3000"
                        />
                    </FormField>
                    <div id="photo" class="scroll-mt-24 md:col-span-2">
                        <ImagePicker
                            id="profile-photo"
                            v-model="form.photo_path"
                            :label="t('Profile photo')"
                            :help="t('A clear, recent photo of your face.')"
                            :current-url="photoUrl"
                            aspect="aspect-square"
                            :error="form.errors.photo_path"
                        />
                    </div>
                </div>
            </Panel>

            <Panel :title="t('Expertise')">
                <div class="grid gap-4 md:grid-cols-2">
                    <FormField
                        id="languages"
                        :label="t('Languages you speak')"
                        :error="form.errors.languages"
                    >
                        <template #default="{ describedBy, invalid }">
                            <TagInput
                                id="languages"
                                v-model="form.languages"
                                :placeholder="t('Type and press Enter')"
                                :suggestions="[
                                    'Telugu',
                                    'Sanskrit',
                                    'English',
                                    'Hindi',
                                    'Tamil',
                                    'Kannada',
                                ]"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </template>
                    </FormField>
                    <FormField
                        id="traditions"
                        :label="t('Traditions')"
                        :error="form.errors.traditions"
                    >
                        <template #default="{ describedBy, invalid }">
                            <TagInput
                                id="traditions"
                                v-model="form.traditions"
                                :placeholder="t('Type and press Enter')"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </template>
                    </FormField>
                    <FormField
                        id="specializations"
                        :label="t('Specializations')"
                        class="md:col-span-2"
                        :error="form.errors.specializations"
                    >
                        <template #default="{ describedBy, invalid }">
                            <TagInput
                                id="specializations"
                                v-model="form.specializations"
                                :placeholder="t('Type and press Enter')"
                                :described-by="describedBy"
                                :invalid="invalid"
                            />
                        </template>
                    </FormField>
                </div>
            </Panel>

            <Panel :title="t('Where and how you serve')">
                <div class="grid gap-5">
                    <div id="delivery-modes" class="scroll-mt-24">
                        <CheckboxGroup
                            v-model="form.delivery_modes"
                            name="delivery_modes"
                            :legend="t('Delivery modes')"
                            :options="modes"
                            :error="form.errors.delivery_modes"
                        />
                    </div>
                    <div id="service-cities" class="scroll-mt-24">
                        <CheckboxGroup
                            v-model="form.service_city_ids"
                            name="service_city_ids"
                            :legend="t('Cities you serve in person')"
                            :options="cities"
                            :empty-text="t('No service cities are open yet.')"
                            :error="form.errors.service_city_ids"
                        />
                    </div>
                </div>
            </Panel>

            <Panel
                :title="t('Telugu profile')"
                :description="
                    t(
                        'Shown to devotees who browse in Telugu. Leave blank to show the English version.',
                    )
                "
            >
                <div class="grid gap-4 md:grid-cols-2" lang="te">
                    <FormField
                        id="te_name"
                        :label="t('Name in Telugu')"
                        :error="form.errors.te_name"
                    >
                        <Input
                            id="te_name"
                            v-model="form.te_name"
                            maxlength="120"
                        />
                    </FormField>
                    <FormField
                        id="te_headline"
                        :label="t('Headline in Telugu')"
                        :error="form.errors.te_headline"
                    >
                        <Input
                            id="te_headline"
                            v-model="form.te_headline"
                            maxlength="160"
                        />
                    </FormField>
                    <FormField
                        id="te_bio"
                        :label="t('Bio in Telugu')"
                        class="md:col-span-2"
                        :error="form.errors.te_bio"
                    >
                        <TextArea
                            id="te_bio"
                            v-model="form.te_bio"
                            :rows="5"
                            maxlength="3000"
                        />
                    </FormField>
                </div>
            </Panel>

            <div
                class="sticky bottom-0 z-10 -mx-4 flex flex-col gap-2 border-t border-border bg-background/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:justify-between md:-mx-6 md:px-6"
            >
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'Only the fields you changed are sent to the Temple Astro team for approval.',
                        )
                    }}
                </p>
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    <Send v-else aria-hidden="true" />
                    {{ t('Send for approval') }}
                </Button>
            </div>
        </form>
    </div>
</template>
