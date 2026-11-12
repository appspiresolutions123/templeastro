<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { FilePlus2, FileText } from '@lucide/vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import SettingsNav from '@/components/admin/editorial/SettingsNav.vue';
import StatusPill from '@/components/admin/editorial/StatusPill.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { edit, store } from '@/routes/admin/content';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: '/admin/settings' },
            { title: 'Policies', href: '/admin/settings/policies' },
        ],
    },
});

defineProps<{
    policies: {
        slug: string;
        label: string;
        versions: {
            id: number;
            version: number;
            title: string;
            status: string;
            effective_at: string | null;
            approved_at: string | null;
            approver: string | null;
            hash: string | null;
            telugu: boolean;
            bookings: number;
        }[];
    }[];
}>();

const { dateTime } = useFormat();
const form = useForm({ slug: '' });
const startVersion = (slug: string) => {
    form.slug = slug;
    form.post(store.url('policy'));
};
</script>

<template>
    <Head title="Policy versions" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Policy versions"
            description="Published text is immutable: edits become a new version for review, and bookings keep the version they accepted."
        />
        <SettingsNav />

        <EmptyState
            v-if="!policies.length"
            :icon="FileText"
            title="No policies yet"
        />

        <section
            v-for="policy in policies"
            :key="policy.slug"
            class="flex flex-col gap-3 rounded-2xl border border-border bg-card p-4 sm:p-5"
            :aria-labelledby="`policy-${policy.slug}`"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2
                        :id="`policy-${policy.slug}`"
                        class="text-base font-semibold"
                    >
                        {{ policy.label }}
                    </h2>
                    <p class="font-mono text-xs text-muted-foreground">
                        /policies/{{ policy.slug }}
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="form.processing"
                    @click="startVersion(policy.slug)"
                    ><FilePlus2 class="size-4" /> Draft new version</Button
                >
            </div>
            <p
                v-if="!policy.versions.length"
                class="text-sm text-muted-foreground"
            >
                No versions yet.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead
                        class="text-left text-xs text-muted-foreground uppercase"
                    >
                        <tr>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Version
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Status
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Effective
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Approver
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Telugu
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Bookings
                            </th>
                            <th scope="col" class="py-2 font-medium">
                                <span class="sr-only">Open</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="v in policy.versions" :key="v.id">
                            <td class="py-2 pr-3 font-semibold">
                                v{{ v.version }}
                                <span
                                    v-if="v.hash"
                                    class="ml-1 font-mono text-[10px] font-normal text-muted-foreground"
                                    >{{ v.hash }}</span
                                >
                            </td>
                            <td class="py-2 pr-3">
                                <StatusPill :status="v.status" />
                            </td>
                            <td class="py-2 pr-3 text-xs">
                                {{
                                    v.effective_at
                                        ? `${dateTime(v.effective_at)} IST`
                                        : '—'
                                }}
                            </td>
                            <td class="py-2 pr-3 text-xs">
                                {{ v.approver ?? '—' }}
                            </td>
                            <td
                                class="py-2 pr-3 text-xs"
                                :class="
                                    v.telugu
                                        ? 'text-success'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ v.telugu ? 'Approved' : 'Missing' }}
                            </td>
                            <td class="py-2 pr-3 text-xs">{{ v.bookings }}</td>
                            <td class="py-2 text-right">
                                <Link
                                    :href="
                                        edit.url({ type: 'policy', id: v.id })
                                    "
                                    class="text-xs font-medium text-primary hover:underline"
                                    >Open</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
