<script setup lang="ts">
import { Plus, Trash2, UserPlus } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import FormField from '@/components/booking/FormField.vue';
import { useTrans } from '@/composables/useTrans';
import type { PoojaParticipant, SavedParticipant } from '@/types/services';

const participants = defineModel<PoojaParticipant[]>({ required: true });

defineProps<{
    errors: Record<string, string | undefined>;
    saved: SavedParticipant[];
    max?: number;
}>();

const { t } = useTrans();

const blank = (): PoojaParticipant => ({
    name: '',
    relation: null,
    gotra: null,
    gotra_unknown: false,
});

function add(from?: SavedParticipant) {
    participants.value = [
        ...participants.value,
        from
            ? {
                  name: from.name,
                  relation: from.relation,
                  gotra: from.gotra,
                  gotra_unknown: !from.gotra,
              }
            : blank(),
    ];
}

function removeAt(index: number) {
    participants.value = participants.value.filter((_, i) => i !== index);
}

function update(index: number, patch: Partial<PoojaParticipant>) {
    participants.value = participants.value.map((p, i) =>
        i === index ? { ...p, ...patch } : p,
    );
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div
            v-for="(participant, index) in participants"
            :key="index"
            class="flex flex-col gap-4 rounded-2xl border border-border bg-card/60 p-4"
        >
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm font-semibold">
                    {{ t('Participant :n', { n: index + 1 }) }}
                </p>
                <Button
                    v-if="participants.length > 1"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-9"
                    @click="removeAt(index)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ t('Remove') }}
                </Button>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField
                    :id="`field-participants-${index}-name`"
                    :label="t('Name used in the sankalpam')"
                    :error="errors[`participants.${index}.name`]"
                    v-slot="{ describedBy, invalid }"
                >
                    <Input
                        :id="`field-participants-${index}-name`"
                        :model-value="participant.name"
                        autocomplete="off"
                        class="h-11"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        @update:model-value="
                            update(index, { name: String($event) })
                        "
                    />
                </FormField>
                <FormField
                    :id="`field-participants-${index}-relation`"
                    :label="t('Relation to you')"
                    optional
                    :error="errors[`participants.${index}.relation`]"
                    v-slot="{ describedBy }"
                >
                    <Input
                        :id="`field-participants-${index}-relation`"
                        :model-value="participant.relation ?? ''"
                        :placeholder="t('e.g. Self, Spouse, Son')"
                        class="h-11"
                        :aria-describedby="describedBy"
                        @update:model-value="
                            update(index, { relation: String($event) || null })
                        "
                    />
                </FormField>
                <FormField
                    :id="`field-participants-${index}-gotra`"
                    :label="t('Gotra')"
                    optional
                    :hint="
                        t('Used only in the sankalpam. Not sure? That is fine.')
                    "
                    :error="errors[`participants.${index}.gotra`]"
                    class="sm:col-span-2"
                    v-slot="{ describedBy }"
                >
                    <div
                        class="flex flex-col gap-2 sm:flex-row sm:items-center"
                    >
                        <Input
                            :id="`field-participants-${index}-gotra`"
                            :model-value="participant.gotra ?? ''"
                            :disabled="participant.gotra_unknown"
                            class="h-11 sm:max-w-xs"
                            :aria-describedby="describedBy"
                            @update:model-value="
                                update(index, { gotra: String($event) || null })
                            "
                        />
                        <label
                            class="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm"
                        >
                            <input
                                type="checkbox"
                                class="size-4 accent-primary"
                                :checked="participant.gotra_unknown"
                                @change="
                                    update(index, {
                                        gotra_unknown: (
                                            $event.target as HTMLInputElement
                                        ).checked,
                                        gotra: null,
                                    })
                                "
                            />
                            {{ t('Unknown / prefer not to say') }}
                        </label>
                    </div>
                </FormField>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                variant="outline"
                class="h-11"
                :disabled="participants.length >= (max ?? 8)"
                @click="add()"
            >
                <Plus class="size-4" aria-hidden="true" />
                {{ t('Add participant') }}
            </Button>
            <Button
                v-for="person in saved"
                :key="person.id"
                type="button"
                variant="ghost"
                class="h-11"
                :disabled="participants.length >= (max ?? 8)"
                @click="add(person)"
            >
                <UserPlus class="size-4" aria-hidden="true" />
                {{ t('Add :name (saved)', { name: person.name }) }}
            </Button>
        </div>
        <p
            v-if="errors.participants"
            id="field-participants"
            tabindex="-1"
            class="text-sm font-medium text-vermilion"
        >
            {{ errors.participants }}
        </p>
    </div>
</template>
