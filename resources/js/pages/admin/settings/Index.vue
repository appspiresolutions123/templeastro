<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ReasonDialog from '@/components/admin/editorial/ReasonDialog.vue';
import SettingsNav from '@/components/admin/editorial/SettingsNav.vue';
import Panel from '@/components/admin/ops/Panel.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { useFormat } from '@/composables/useFormat';
import { index as auditIndex } from '@/routes/admin/audit';
import { update } from '@/routes/admin/settings/flags';
import type { SettingItem } from '@/types/admin-editorial';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Settings', href: '/admin/settings' }] },
});

const props = defineProps<{
    flags: SettingItem[];
    operations: SettingItem[];
    vendors: SettingItem[];
    recent: {
        id: number;
        label: string | null;
        actor: string | null;
        reason: string | null;
        meta: { from?: boolean; to?: boolean } | null;
        at: string | null;
    }[];
}>();

const { relative } = useFormat();

const flagGroups = computed(() =>
    [
        { key: 'feature', label: 'Feature flags' },
        { key: 'data', label: 'Data flags' },
    ]
        .map((group) => ({
            ...group,
            items: props.flags.filter((flag) => flag.group === group.key),
        }))
        .filter((group) => group.items.length),
);

const pendingFlag = ref<SettingItem | null>(null);
const dialogOpen = ref(false);
const nextValue = computed(() => !(pendingFlag.value?.value as boolean));

const askToggle = (flag: SettingItem) => {
    pendingFlag.value = flag;
    dialogOpen.value = true;
};

type Vendor = { status?: string; name?: string; note?: string };
const vendor = (item: SettingItem) => (item.value ?? {}) as Vendor;

const vendorTone = (status: string | undefined) =>
    ({
        live: 'success',
        sandbox: 'action',
        development: 'info',
        manual: 'info',
        missing: 'danger',
    })[status ?? ''] ?? 'muted';
</script>

<template>
    <Head title="Settings" />

    <div class="flex flex-col gap-5">
        <AdminPageHeader
            title="Settings"
            description="Feature flags, vendors and platform values. Every change needs a reason and is audited."
        />
        <SettingsNav />

        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="flex min-w-0 flex-col gap-5">
                <Panel
                    v-for="group in flagGroups"
                    :key="group.key"
                    :title="group.label"
                    flush
                >
                    <ul class="divide-y divide-border/70">
                        <li
                            v-for="flag in group.items"
                            :key="flag.id"
                            class="flex items-start justify-between gap-4 px-5 py-4"
                        >
                            <div class="min-w-0">
                                <p class="font-medium">{{ flag.label }}</p>
                                <p
                                    v-if="flag.description"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ flag.description }}
                                </p>
                                <p
                                    v-if="flag.updated_by"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    Changed by {{ flag.updated_by }}
                                    {{ relative(flag.updated_at) }}
                                </p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="!!flag.value"
                                :aria-label="`${flag.label}: ${flag.value ? 'on' : 'off'}`"
                                class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                :class="
                                    flag.value
                                        ? 'bg-success'
                                        : 'bg-muted-foreground/30'
                                "
                                @click="askToggle(flag)"
                            >
                                <span
                                    class="block size-5 rounded-full bg-white shadow transition-transform"
                                    :class="
                                        flag.value
                                            ? 'translate-x-5.5'
                                            : 'translate-x-0.5'
                                    "
                                />
                            </button>
                        </li>
                    </ul>
                </Panel>

                <Panel v-if="vendors.length" title="Vendors" flush>
                    <ul class="divide-y divide-border/70">
                        <li
                            v-for="item in vendors"
                            :key="item.id"
                            class="flex items-start justify-between gap-3 px-5 py-3.5"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-medium">
                                    {{ item.label }}
                                    <span
                                        v-if="vendor(item).name"
                                        class="font-normal text-muted-foreground"
                                        >· {{ vendor(item).name }}</span
                                    >
                                </p>
                                <p
                                    v-if="vendor(item).note"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ vendor(item).note }}
                                </p>
                            </div>
                            <StatusBadge
                                :tone="vendorTone(vendor(item).status)"
                                :label="vendor(item).status ?? 'unknown'"
                            />
                        </li>
                    </ul>
                </Panel>
            </div>

            <div class="flex min-w-0 flex-col gap-5">
                <Panel v-if="operations.length" title="Operations values">
                    <dl class="flex flex-col gap-2 text-sm">
                        <div
                            v-for="item in operations"
                            :key="item.id"
                            class="grid gap-0.5 border-b border-border/60 pb-2 last:border-0 last:pb-0"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ item.label }}
                            </dt>
                            <dd class="font-medium">
                                {{ item.value }}
                            </dd>
                        </div>
                    </dl>
                </Panel>

                <Panel title="Recent flag changes">
                    <template #actions>
                        <Link
                            :href="
                                auditIndex.url({
                                    query: { action: 'settings' },
                                })
                            "
                            class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                            >Audit log <ChevronRight class="size-4"
                        /></Link>
                    </template>
                    <p
                        v-if="!recent.length"
                        class="text-sm text-muted-foreground"
                    >
                        No flag changes yet.
                    </p>
                    <ol class="flex flex-col gap-3 text-sm">
                        <li
                            v-for="event in recent"
                            :key="event.id"
                            class="border-l-2 pl-3"
                            :class="
                                event.meta?.to
                                    ? 'border-success/60'
                                    : 'border-vermilion/60'
                            "
                        >
                            <p>
                                <strong>{{ event.label }}</strong>
                                {{ event.meta?.to ? 'on' : 'off' }}
                                <span class="text-xs text-muted-foreground"
                                    >· {{ event.actor ?? 'unknown' }}
                                    {{ relative(event.at) }}</span
                                >
                            </p>
                            <p
                                v-if="event.reason"
                                class="line-clamp-2 text-xs text-muted-foreground"
                            >
                                “{{ event.reason }}”
                            </p>
                        </li>
                    </ol>
                </Panel>
            </div>
        </div>

        <ReasonDialog
            v-if="pendingFlag"
            v-model:open="dialogOpen"
            :title="`${nextValue ? 'Enable' : 'Disable'} ${pendingFlag.label}`"
            :description="pendingFlag.description ?? ''"
            :url="update.url(pendingFlag.id)"
            method="put"
            :extra="{ value: nextValue }"
            :confirm-label="nextValue ? 'Enable' : 'Disable'"
            :destructive="!nextValue"
        />
    </div>
</template>
