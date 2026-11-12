<script setup lang="ts">
/*
 * Image field for partner profile photos and service images. Partners upload through
 * POST /partner/media (scanned by the media library) and pick only from their own uploads.
 * The model stores the public path ("storage/…") that models render with asset().
 */
import { useHttp } from '@inertiajs/vue3';
import { ImageIcon, ImagePlus, Loader2, Trash2, Upload } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    index as mediaIndex,
    store as mediaStore,
} from '@/actions/App/Http/Controllers/Partner/MediaController';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/composables/useTrans';
import type { PartnerMediaAsset } from '@/types/partner';

const model = defineModel<string | null>({ default: null });

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        help?: string;
        error?: string;
        currentUrl?: string | null;
        aspect?: string;
    }>(),
    { help: '', error: '', currentUrl: null, aspect: 'aspect-video' },
);

const { t } = useTrans();
const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const assets = ref<PartnerMediaAsset[]>([]);

const list = useHttp<Record<string, never>, { data: PartnerMediaAsset[] }>({});
const upload = useHttp<
    { file: File | null; alt_text: string },
    { data: PartnerMediaAsset }
>({ file: null, alt_text: '' });

const preview = computed(() => {
    if (!model.value) {
        return null;
    }

    const known = assets.value.find((asset) => asset.path === model.value);

    if (known?.url) {
        return known.url;
    }

    return `/${model.value.replace(/^\/+/, '')}`;
});

async function load() {
    loading.value = true;
    failed.value = false;

    try {
        const response = await list.get(mediaIndex.url());
        assets.value = response.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(open, (isOpen) => {
    if (isOpen && !assets.value.length) {
        void load();
    }
});

const fileInput = ref<HTMLInputElement | null>(null);

const onFile = (event: Event) => {
    upload.file = (event.target as HTMLInputElement).files?.[0] ?? null;
};

async function submitUpload() {
    try {
        const response = await upload.post(mediaStore.url());
        assets.value = [response.data, ...assets.value];
        model.value = response.data.path;
        upload.reset();

        if (fileInput.value) {
            fileInput.value.value = '';
        }

        open.value = false;
    } catch {
        // Validation errors are shown from upload.errors.
    }
}

function choose(asset: PartnerMediaAsset) {
    model.value = asset.path;
    open.value = false;
}
</script>

<template>
    <div class="space-y-2">
        <p :id="`${props.id}-label`" class="text-sm font-medium">{{ label }}</p>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
            <div
                class="relative w-full overflow-hidden rounded-xl border border-dashed border-border bg-muted/40 sm:w-48"
                :class="aspect"
            >
                <img
                    v-if="preview"
                    :src="preview"
                    alt=""
                    class="size-full object-cover"
                />
                <div
                    v-else
                    class="grid size-full place-items-center text-muted-foreground"
                >
                    <ImageIcon class="size-8" aria-hidden="true" />
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :aria-describedby="help ? `${props.id}-help` : undefined"
                    @click="open = true"
                >
                    <ImagePlus class="size-4" aria-hidden="true" />
                    {{ model ? t('Change image') : t('Add image') }}
                </Button>
                <Button
                    v-if="model"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="model = null"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ t('Remove') }}
                </Button>
            </div>
        </div>
        <p
            v-if="help"
            :id="`${props.id}-help`"
            class="text-xs text-muted-foreground"
        >
            {{ help }}
        </p>
        <p v-if="error" class="text-sm text-vermilion" role="alert">
            {{ error }}
        </p>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[88svh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{
                        t('Choose or upload an image')
                    }}</DialogTitle>
                    <DialogDescription>
                        {{
                            t(
                                'Upload a clear JPG, PNG or WebP photo (up to 5 MB). Only you and the Temple Astro team can see your uploads until an approved change uses them.',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>

                <form
                    class="grid gap-3 rounded-xl border border-border p-3"
                    novalidate
                    @submit.prevent="submitUpload"
                >
                    <div class="grid gap-1.5">
                        <label
                            :for="`${props.id}-file`"
                            class="text-sm font-medium"
                            >{{ t('Image file') }}</label
                        >
                        <input
                            :id="`${props.id}-file`"
                            ref="fileInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-background file:px-3 file:py-1.5 file:text-sm"
                            @change="onFile"
                        />
                        <p
                            v-if="upload.errors.file"
                            class="text-sm text-vermilion"
                            role="alert"
                        >
                            {{ upload.errors.file }}
                        </p>
                    </div>
                    <div class="grid gap-1.5">
                        <label
                            :for="`${props.id}-alt`"
                            class="text-sm font-medium"
                            >{{ t('Describe the image') }}</label
                        >
                        <Input
                            :id="`${props.id}-alt`"
                            v-model="upload.alt_text"
                            maxlength="200"
                            :placeholder="
                                t('e.g. Pandit performing Ganapathi homam')
                            "
                        />
                        <p
                            v-if="upload.errors.alt_text"
                            class="text-sm text-vermilion"
                            role="alert"
                        >
                            {{ upload.errors.alt_text }}
                        </p>
                    </div>
                    <div>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="upload.processing || !upload.file"
                        >
                            <Loader2
                                v-if="upload.processing"
                                class="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            <Upload v-else class="size-4" aria-hidden="true" />
                            {{ t('Upload and use') }}
                        </Button>
                    </div>
                </form>

                <h3 class="text-sm font-semibold">{{ t('Your uploads') }}</h3>
                <p
                    v-if="failed"
                    class="rounded-lg bg-vermilion/10 p-3 text-sm text-vermilion"
                    role="alert"
                >
                    {{ t('Images could not be loaded. Please try again.') }}
                </p>
                <ul
                    v-if="assets.length"
                    class="grid grid-cols-2 gap-3 sm:grid-cols-3"
                >
                    <li v-for="asset in assets" :key="asset.id">
                        <button
                            type="button"
                            class="w-full overflow-hidden rounded-xl border text-left transition hover:border-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                model === asset.path
                                    ? 'border-primary ring-2 ring-primary/40'
                                    : 'border-border'
                            "
                            @click="choose(asset)"
                        >
                            <img
                                v-if="asset.url"
                                :src="asset.url"
                                :alt="asset.alt_text ?? ''"
                                class="aspect-video w-full object-cover"
                                loading="lazy"
                            />
                            <span class="block truncate px-2 py-1.5 text-xs">{{
                                asset.alt_text || asset.name
                            }}</span>
                        </button>
                    </li>
                </ul>
                <p
                    v-else-if="!loading && !failed"
                    class="rounded-lg border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
                >
                    {{ t('You have not uploaded any images yet.') }}
                </p>
                <div v-if="loading" class="flex justify-center">
                    <Loader2
                        class="size-5 animate-spin text-muted-foreground"
                        :aria-label="t('Loading')"
                    />
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
