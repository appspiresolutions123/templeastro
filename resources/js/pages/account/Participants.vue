<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Lock, Pencil, Plus, Trash2, UserRound, Users } from '@lucide/vue';
import { nextTick, onMounted, ref } from 'vue';
import AccountHeader from '@/components/account/AccountHeader.vue';
import { confirmAction } from '@/components/account/confirm';
import FieldError from '@/components/account/FieldError.vue';
import NativeSelect from '@/components/account/NativeSelect.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import InfoCallout from '@/components/site/InfoCallout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import { dashboard, family } from '@/routes/account';
import { destroy, store, update } from '@/routes/account/participants';
import type { SavedParticipant } from '@/types/account';

const props = defineProps<{
    participants: SavedParticipant[];
    relations: string[];
    nakshatras: string[];
    rashis: string[];
    maxBirthDate: string;
}>();

const { t } = useTrans();
const { date, clock } = useFormat();

const editing = ref<number | null>(null);
const showForm = ref(false);

const blank = () => ({
    display_name: '',
    relation: '' as string,
    birth_date: '',
    birth_time: '',
    birth_time_certainty: 'unknown' as SavedParticipant['birth_time_certainty'],
    birth_place: '',
    gotra: '',
    gotra_unknown: false,
    nakshatra: '',
    rashi: '',
    permission: false,
});

const form = useForm(blank());

const certainties = [
    { value: 'known', label: 'Known exactly' },
    { value: 'approximate', label: 'Approximate' },
    { value: 'unknown', label: 'Not known' },
] as const;

async function openCreate() {
    editing.value = null;
    form.defaults(blank());
    form.reset();
    form.clearErrors();
    showForm.value = true;
    await nextTick();
    document.getElementById('display_name')?.focus();
}

async function openEdit(participant: SavedParticipant) {
    editing.value = participant.id;
    form.defaults({
        display_name: participant.display_name,
        relation: participant.relation ?? '',
        birth_date: participant.birth_date ?? '',
        birth_time: participant.birth_time ?? '',
        birth_time_certainty: participant.birth_time_certainty,
        birth_place: participant.birth_place ?? '',
        gotra: participant.gotra === 'Unknown' ? '' : (participant.gotra ?? ''),
        gotra_unknown: participant.gotra === 'Unknown',
        nakshatra: participant.nakshatra ?? '',
        rashi: participant.rashi ?? '',
        permission: false,
    });
    form.reset();
    form.clearErrors();
    showForm.value = true;
    await nextTick();
    document
        .getElementById('participant-form')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.getElementById('display_name')?.focus();
}

function closeForm() {
    showForm.value = false;
    editing.value = null;
}

function closeAfterSave() {
    closeForm();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function submit() {
    const payload = (data: ReturnType<typeof blank>) => ({
        ...data,
        relation: data.relation || null,
        birth_date: data.birth_date || null,
        birth_time:
            data.birth_time_certainty === 'unknown'
                ? null
                : data.birth_time || null,
        gotra: data.gotra_unknown ? null : data.gotra || null,
        nakshatra: data.nakshatra || null,
        rashi: data.rashi || null,
    });

    if (editing.value) {
        form.transform(payload).put(
            update.url({ participant: editing.value }),
            { preserveScroll: true, onSuccess: closeAfterSave },
        );
    } else {
        form.transform(payload).post(store.url(), {
            preserveScroll: true,
            onSuccess: closeAfterSave,
        });
    }
}

async function remove(participant: SavedParticipant) {
    const confirmed = await confirmAction({
        title: t('Delete the profile for :name?', {
            name: participant.display_name,
        }),
        description: t(
            'This removes the stored details and withdraws your consent to keep them. Bookings you already made keep their own copy.',
        ),
        confirmLabel: t('Delete profile'),
    });

    if (!confirmed) {
        return;
    }

    router.delete(destroy.url({ participant: participant.id }), {
        preserveScroll: true,
    });
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const editId = Number(params.get('edit'));
    const target = props.participants.find((p) => p.id === editId);

    if (target) {
        openEdit(target);
    } else if (params.has('new')) {
        openCreate();
    }
});

const certaintyLabel = (value: string) =>
    t(certainties.find((c) => c.value === value)?.label ?? value);
</script>

<template>
    <Head :title="t('Family members')">
        <meta name="robots" content="noindex" />
    </Head>

    <AccountHeader
        :title="t('Family members')"
        :description="
            t(
                'Optional profiles you can reuse when booking for yourself or another adult. Saving is never required to book.',
            )
        "
        :breadcrumbs="[
            { label: t('My account'), href: dashboard.url() },
            { label: t('My family'), href: family.url() },
            { label: t('Family members') },
        ]"
    >
        <template #actions>
            <Button
                v-if="!showForm"
                class="h-11 rounded-xl"
                @click="openCreate"
            >
                <Plus class="size-4" aria-hidden="true" />
                {{ t('Add a profile') }}
            </Button>
        </template>
    </AccountHeader>

    <div class="space-y-6">
        <InfoCallout tone="gold" :title="t('How we protect these details')">
            {{
                t(
                    'Birth details and gotra are encrypted and visible only to you. They are shared with a provider only when you add the person to a booking. Profiles are for adults (18+) who gave you permission. Deleting a profile erases it and withdraws consent; bookings you already made keep their own copy for that service.',
                )
            }}
        </InfoCallout>

        <form
            v-if="showForm"
            id="participant-form"
            class="scroll-mt-24 space-y-5 rounded-2xl border border-primary/30 bg-card p-5 sm:p-6 lg:scroll-mt-32"
            novalidate
            @submit.prevent="submit"
        >
            <h2 class="text-lg font-semibold">
                {{ editing ? t('Edit profile') : t('New profile') }}
            </h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <Label for="display_name" class="mb-1.5">{{
                        t('Name')
                    }}</Label>
                    <Input
                        id="display_name"
                        v-model="form.display_name"
                        maxlength="80"
                        class="h-11 rounded-xl"
                        :aria-invalid="!!form.errors.display_name || undefined"
                        aria-describedby="display_name-error"
                    />
                    <FieldError
                        id="display_name-error"
                        :message="form.errors.display_name"
                    />
                </div>
                <div>
                    <Label for="relation" class="mb-1.5">{{
                        t('Relation to you (optional)')
                    }}</Label>
                    <NativeSelect
                        id="relation"
                        v-model="form.relation"
                        :invalid="!!form.errors.relation"
                    >
                        <option value="">{{ t('Not specified') }}</option>
                        <option
                            v-for="relation in relations"
                            :key="relation"
                            :value="relation"
                        >
                            {{ t(relation) }}
                        </option>
                    </NativeSelect>
                    <FieldError
                        id="relation-error"
                        :message="form.errors.relation"
                    />
                </div>
                <div>
                    <Label for="birth_date" class="mb-1.5">{{
                        t('Birth date (optional)')
                    }}</Label>
                    <Input
                        id="birth_date"
                        v-model="form.birth_date"
                        type="date"
                        :max="maxBirthDate"
                        class="h-11 rounded-xl"
                        :aria-invalid="!!form.errors.birth_date || undefined"
                        aria-describedby="birth_date-error"
                    />
                    <FieldError
                        id="birth_date-error"
                        :message="form.errors.birth_date"
                    />
                </div>
                <fieldset>
                    <legend class="mb-1.5 text-sm font-medium">
                        {{ t('Birth time') }}
                    </legend>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="certainty in certainties"
                            :key="certainty.value"
                            class="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-3 text-sm"
                            :class="
                                form.birth_time_certainty === certainty.value
                                    ? 'border-primary bg-primary/10'
                                    : 'border-border'
                            "
                        >
                            <input
                                v-model="form.birth_time_certainty"
                                type="radio"
                                name="birth_time_certainty"
                                :value="certainty.value"
                                class="size-4 accent-primary"
                            />
                            {{ t(certainty.label) }}
                        </label>
                    </div>
                    <div
                        v-if="form.birth_time_certainty !== 'unknown'"
                        class="mt-3"
                    >
                        <Label for="birth_time" class="mb-1.5">{{
                            form.birth_time_certainty === 'approximate'
                                ? t('Approximate time')
                                : t('Time of birth')
                        }}</Label>
                        <Input
                            id="birth_time"
                            v-model="form.birth_time"
                            type="time"
                            class="h-11 w-40 rounded-xl"
                            :aria-invalid="
                                !!form.errors.birth_time || undefined
                            "
                            aria-describedby="birth_time-error"
                        />
                        <FieldError
                            id="birth_time-error"
                            :message="form.errors.birth_time"
                        />
                    </div>
                    <p v-else class="mt-2 text-xs text-muted-foreground">
                        {{
                            t(
                                'That is fine — astrologers note unknown birth times and adjust their reading.',
                            )
                        }}
                    </p>
                </fieldset>
                <div>
                    <Label for="birth_place" class="mb-1.5">{{
                        t('Birth place (optional)')
                    }}</Label>
                    <Input
                        id="birth_place"
                        v-model="form.birth_place"
                        maxlength="120"
                        class="h-11 rounded-xl"
                        :aria-invalid="!!form.errors.birth_place || undefined"
                        aria-describedby="birth_place-error"
                    />
                    <FieldError
                        id="birth_place-error"
                        :message="form.errors.birth_place"
                    />
                </div>
                <div>
                    <Label for="gotra" class="mb-1.5">{{
                        t('Gotra (optional)')
                    }}</Label>
                    <Input
                        id="gotra"
                        v-model="form.gotra"
                        maxlength="80"
                        :disabled="form.gotra_unknown"
                        class="h-11 rounded-xl"
                        :aria-invalid="!!form.errors.gotra || undefined"
                        aria-describedby="gotra-help gotra-error"
                    />
                    <label
                        class="mt-2 flex min-h-11 items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.gotra_unknown"
                            type="checkbox"
                            class="size-5 accent-primary"
                        />
                        {{ t('I do not know the gotra') }}
                    </label>
                    <p id="gotra-help" class="text-xs text-muted-foreground">
                        {{
                            t(
                                'Unknown is accepted — priests use a traditional alternative.',
                            )
                        }}
                    </p>
                    <FieldError id="gotra-error" :message="form.errors.gotra" />
                </div>
                <div>
                    <Label for="nakshatra" class="mb-1.5">{{
                        t('Janma nakshatra (optional)')
                    }}</Label>
                    <NativeSelect
                        id="nakshatra"
                        v-model="form.nakshatra"
                        :invalid="!!form.errors.nakshatra"
                    >
                        <option value="">{{ t('Not specified') }}</option>
                        <option
                            v-for="item in nakshatras"
                            :key="item"
                            :value="item"
                        >
                            {{ t(item) }}
                        </option>
                    </NativeSelect>
                    <FieldError
                        id="nakshatra-error"
                        :message="form.errors.nakshatra"
                    />
                </div>
                <div>
                    <Label for="rashi" class="mb-1.5">{{
                        t('Janma rashi (optional)')
                    }}</Label>
                    <NativeSelect
                        id="rashi"
                        v-model="form.rashi"
                        :invalid="!!form.errors.rashi"
                    >
                        <option value="">{{ t('Not specified') }}</option>
                        <option
                            v-for="item in rashis"
                            :key="item"
                            :value="item"
                        >
                            {{ t(item) }}
                        </option>
                    </NativeSelect>
                    <FieldError id="rashi-error" :message="form.errors.rashi" />
                </div>
            </div>
            <div class="rounded-xl border border-border bg-background/50 p-4">
                <label class="flex items-start gap-3 text-sm">
                    <input
                        id="permission"
                        v-model="form.permission"
                        type="checkbox"
                        class="mt-0.5 size-5 shrink-0 accent-primary"
                        :aria-invalid="!!form.errors.permission || undefined"
                        aria-describedby="permission-error"
                    />
                    <span>{{
                        t(
                            'I am this person, or this adult has given me permission to save and use their details for bookings.',
                        )
                    }}</span>
                </label>
                <FieldError
                    id="permission-error"
                    :message="form.errors.permission"
                />
            </div>
            <div class="flex flex-wrap gap-3">
                <Button
                    type="submit"
                    class="h-11 rounded-xl"
                    :disabled="form.processing"
                >
                    <Spinner v-if="form.processing" />
                    {{ editing ? t('Save changes') : t('Save profile') }}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    class="h-11 rounded-xl"
                    @click="closeForm"
                    >{{ t('Cancel') }}</Button
                >
            </div>
        </form>

        <ul v-if="participants.length" class="grid gap-4 md:grid-cols-2">
            <li
                v-for="participant in props.participants"
                :key="participant.id"
                class="flex flex-col rounded-2xl border border-border bg-card p-5"
            >
                <div class="flex items-start gap-3">
                    <span
                        class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary/12 ring-1 ring-primary/25"
                    >
                        <UserRound
                            class="size-5 text-primary"
                            aria-hidden="true"
                        />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h3 class="truncate font-semibold">
                            {{ participant.display_name }}
                        </h3>
                        <p class="text-xs text-muted-foreground">
                            {{
                                participant.relation
                                    ? t(participant.relation)
                                    : t('Relation not specified')
                            }}
                        </p>
                    </div>
                    <Lock
                        class="size-4 text-muted-foreground"
                        :aria-label="t('Encrypted')"
                    />
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Birth date') }}
                        </dt>
                        <dd>
                            {{
                                participant.birth_date
                                    ? date(participant.birth_date)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Birth time') }}
                        </dt>
                        <dd>
                            <template
                                v-if="
                                    participant.birth_time &&
                                    participant.birth_time_certainty !==
                                        'unknown'
                                "
                                >{{
                                    clock(participant.birth_time)
                                }}
                                · </template
                            >{{
                                certaintyLabel(participant.birth_time_certainty)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Birth place') }}
                        </dt>
                        <dd>{{ participant.birth_place || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Gotra') }}
                        </dt>
                        <dd>
                            {{
                                participant.gotra === 'Unknown'
                                    ? t('Unknown')
                                    : participant.gotra || '—'
                            }}
                        </dd>
                    </div>
                    <div v-if="participant.nakshatra || participant.rashi">
                        <dt class="text-xs text-muted-foreground">
                            {{ t('Nakshatra · Rashi') }}
                        </dt>
                        <dd>
                            {{
                                participant.nakshatra
                                    ? t(participant.nakshatra)
                                    : '—'
                            }}
                            ·
                            {{ participant.rashi ? t(participant.rashi) : '—' }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="participant.permission_confirmed_at"
                    class="mt-3 text-xs text-muted-foreground"
                >
                    {{
                        t('Permission confirmed :date', {
                            date: date(participant.permission_confirmed_at),
                        })
                    }}
                </p>
                <div class="mt-4 flex gap-2 border-t border-border pt-4">
                    <Button
                        variant="outline"
                        class="h-11 flex-1 rounded-xl"
                        @click="openEdit(participant)"
                    >
                        <Pencil class="size-4" aria-hidden="true" />
                        {{ t('Edit') }}
                    </Button>
                    <Button
                        variant="outline"
                        class="h-11 flex-1 rounded-xl text-vermilion hover:text-vermilion"
                        @click="remove(participant)"
                    >
                        <Trash2 class="size-4" aria-hidden="true" />
                        {{ t('Delete') }}
                    </Button>
                </div>
            </li>
        </ul>
        <EmptyState
            v-else-if="!showForm"
            :icon="Users"
            :title="t('No saved profiles')"
            :description="
                t(
                    'Save details for family members only if you book for them often. You can always enter details just for one booking instead.',
                )
            "
        >
            <Button class="h-11 rounded-xl" @click="openCreate"
                ><Plus class="size-4" aria-hidden="true" />
                {{ t('Add a profile') }}</Button
            >
        </EmptyState>
    </div>
</template>
