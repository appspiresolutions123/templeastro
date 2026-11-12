<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Check, MapPin } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTrans } from '@/composables/useTrans';
import { localePath } from '@/lib/links';

const open = defineModel<boolean>('open', { default: false });

const page = usePage();
const { t } = useTrans();

const city = ref(page.props.city?.slug ?? '');
const locale = ref(page.props.locale);
const saving = ref(false);

watch(open, (isOpen) => {
    if (isOpen) {
        city.value = page.props.city?.slug ?? '';
        locale.value = page.props.locale;
    }
});

function save() {
    saving.value = true;
    router.post(
        localePath(page.props.locale, '/preferences'),
        {
            city: city.value || null,
            locale: locale.value,
            return: window.location.pathname + window.location.search,
        },
        {
            onFinish: () => {
                saving.value = false;
                open.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ t('City and language') }}</DialogTitle>
                <DialogDescription>
                    {{
                        t(
                            'Your city sets service availability and Panchangam timings. Language changes the text you read — it never changes appointment times.',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-semibold">
                    {{ t('City') }}
                </legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label
                        v-for="option in page.props.cities"
                        :key="option.slug"
                        class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition has-[:checked]:border-primary has-[:checked]:bg-primary/10 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                    >
                        <input
                            v-model="city"
                            type="radio"
                            name="city"
                            :value="option.slug"
                            class="sr-only"
                        />
                        <MapPin
                            class="mt-0.5 size-4 shrink-0 text-gold"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium">{{
                                option.name
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                option.state
                            }}</span>
                            <span
                                class="mt-1.5 inline-block rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="
                                    option.is_service_zone
                                        ? 'bg-success/15 text-success'
                                        : 'bg-muted text-muted-foreground'
                                "
                                >{{
                                    option.is_service_zone
                                        ? t('Home services available')
                                        : t('Information & online services')
                                }}</span
                            >
                        </span>
                        <Check
                            v-if="city === option.slug"
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />
                    </label>
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-semibold">
                    {{ t('Language') }}
                </legend>
                <div class="grid grid-cols-2 gap-2">
                    <label
                        v-for="option in page.props.locales"
                        :key="option.code"
                        class="flex cursor-pointer items-center justify-between rounded-xl border p-3 transition has-[:checked]:border-primary has-[:checked]:bg-primary/10 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                        :lang="option.code"
                    >
                        <input
                            v-model="locale"
                            type="radio"
                            name="locale"
                            :value="option.code"
                            class="sr-only"
                        />
                        <span>
                            <span class="block text-sm font-medium">{{
                                option.native
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                option.label
                            }}</span>
                        </span>
                        <Check
                            v-if="locale === option.code"
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />
                    </label>
                </div>
            </fieldset>

            <DialogFooter class="gap-2">
                <Button variant="ghost" @click="open = false">{{
                    t('Cancel')
                }}</Button>
                <Button :disabled="saving" @click="save">{{
                    t('Save choice')
                }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
