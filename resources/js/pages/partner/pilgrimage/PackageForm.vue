<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Send } from '@lucide/vue';
import { computed } from 'vue';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/Partner/Pilgrimage/PackageController';
import DarshanNotice from '@/components/pilgrimage/DarshanNotice.vue';
import PackageFormFields from '@/components/pilgrimage/PackageFormFields.vue';
import { usePackageForm } from '@/components/pilgrimage/usePackageForm';
import ImagePicker from '@/components/partner/ImagePicker.vue';
import PartnerPageHeader from '@/components/partner/PartnerPageHeader.vue';
import ProposalSummary from '@/components/partner/ProposalSummary.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import type { SubmissionRow } from '@/types/partner';
import type { PackageFormOptions, PackageFormValues } from '@/types/pilgrimage';

const props = defineProps<{
    package: PackageFormValues | null;
    pending: SubmissionRow | null;
    options: PackageFormOptions;
}>();

const { t } = useTrans();
const { dateTime } = useFormat();
const editing = computed(() => props.package !== null);
const form = usePackageForm(props.package);

const send = () => {
    const options = { preserveScroll: true };

    form.transform((data) => ({
        ...data,
        group_size_min: data.group_size_min === '' ? null : data.group_size_min,
        group_size_max: data.group_size_max === '' ? null : data.group_size_max,
        price_child_rupees:
            data.price_child_rupees === '' ? null : data.price_child_rupees,
    }));

    if (props.package?.id) {
        form.put(update.url(props.package.id), options);
    } else {
        form.post(store.url(), options);
    }
};
</script>

<template>
    <Head
        :title="editing ? t('Propose package changes') : t('Propose a package')"
    />

    <div class="flex flex-col gap-6">
        <div>
            <Button variant="ghost" size="sm" as-child>
                <Link href="/partner/packages"
                    ><ArrowLeft aria-hidden="true" /> {{ t('Packages') }}</Link
                >
            </Button>
        </div>
        <PartnerPageHeader
            :title="
                editing ? t('Propose package changes') : t('Propose a package')
            "
            :description="
                editing
                    ? t(
                          'Devotees keep seeing the current version until an admin approves your changes.',
                      )
                    : t(
                          'Describe the trip exactly as devotees will receive it. The Temple Astro team reviews every package before it is published.',
                      )
            "
        />

        <DarshanNotice compact />

        <InfoCallout
            v-if="pending"
            tone="gold"
            :title="t('Changes already awaiting approval')"
        >
            <p>
                {{
                    t('Sent :date. Sending again replaces that request.', {
                        date: dateTime(pending.created_at),
                    })
                }}
            </p>
            <details class="mt-2">
                <summary class="cursor-pointer">
                    {{ t('Show what you sent') }}
                </summary>
                <div class="mt-2 rounded-lg border border-border bg-card p-3">
                    <ProposalSummary :data="pending.data" />
                </div>
            </details>
        </InfoCallout>

        <form class="grid gap-6" novalidate @submit.prevent="send">
            <PackageFormFields :form="form" :options="options">
                <template #image>
                    <ImagePicker
                        id="package-image"
                        v-model="form.cover_image_path"
                        :label="t('Cover image')"
                        :help="
                            t(
                                'Optional. Use your own photo of the route or group travel; do not use temple-owned images.',
                            )
                        "
                        :current-url="package?.cover_image_url ?? null"
                        :error="form.errors.cover_image_path"
                    />
                </template>
            </PackageFormFields>

            <div
                class="sticky bottom-0 z-10 -mx-4 flex flex-col gap-2 border-t border-border bg-background/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:justify-between md:-mx-6 md:px-6"
            >
                <p class="text-xs text-muted-foreground">
                    {{
                        editing
                            ? t(
                                  'Only the fields you changed are sent for approval.',
                              )
                            : t(
                                  'Your package is published after the Temple Astro team approves it.',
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
