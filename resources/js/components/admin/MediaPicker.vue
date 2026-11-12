<script setup lang="ts">
import {
    ImageIcon,
    ImagePlus,
    Loader2,
    RefreshCw,
    Search,
    Trash2,
    Upload,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/*
 * Reusable admin image field. Stores a public-relative path (e.g. "storage/media/abc.webp")
 * that models render with asset(). Only clean, scanned media-library images can be chosen.
 */
type PickerAsset = {
    id: number;
    url: string | null;
    path: string;
    alt_text: string | null;
    is_decorative: boolean;
    name: string;
    credit: string | null;
};

const model = defineModel<string | null>({ default: null });

const props = withDefaults(
    defineProps<{
        label?: string;
        help?: string;
        id?: string;
        error?: string | null;
        aspect?: string;
    }>(),
    {
        label: 'Image',
        help: '',
        id: 'media-picker',
        error: null,
        aspect: 'aspect-video',
    },
);

const open = ref(false);
const loading = ref(false);
const search = ref('');
const assets = ref<PickerAsset[]>([]);
const nextPage = ref<number | null>(null);
const failed = ref(false);

const preview = computed(() => {
    if (!model.value) {
        return null;
    }

    return model.value.startsWith('http')
        ? model.value
        : `/${model.value.replace(/^\/+/, '')}`;
});

async function load(page = 1) {
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(
            `/admin/media/picker?page=${page}&q=${encodeURIComponent(search.value)}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        const json = (await response.json()) as {
            data: PickerAsset[];
            next_page: number | null;
        };
        assets.value = page === 1 ? json.data : [...assets.value, ...json.data];
        nextPage.value = json.next_page;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

let debounce: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(debounce);
    debounce = setTimeout(() => load(1), 300);
});

watch(open, (isOpen) => {
    if (isOpen && !assets.value.length) {
        void load(1);
    }
});

function choose(asset: PickerAsset) {
    model.value = asset.path;
    open.value = false;
}
</script>

<template>
    <div class="space-y-2">
        <p :id="`${props.id}-label`" class="text-sm font-medium">{{ label }}</p>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
            <div
                class="relative w-full overflow-hidden rounded-xl border border-dashed border-border bg-muted/40 sm:w-56"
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
                    <ImagePlus class="size-4" />
                    {{ model ? 'Change image' : 'Choose image' }}
                </Button>
                <Button
                    v-if="model"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="model = null"
                >
                    <Trash2 class="size-4" /> Remove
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
        <p v-if="error" class="text-xs text-vermilion" role="alert">
            {{ error }}
        </p>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[88vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Choose an image</DialogTitle>
                    <DialogDescription>
                        Only scanned images with rights recorded in the media
                        library can be used.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex flex-wrap items-center gap-2">
                    <label class="relative min-w-48 flex-1">
                        <span class="sr-only">Search images</span>
                        <Search
                            class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            class="h-9 w-full rounded-lg border border-input bg-transparent pr-3 pl-9 text-sm"
                            placeholder="Name, alt text or credit"
                        />
                    </label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="load(1)"
                        ><RefreshCw class="size-4" /> Refresh</Button
                    >
                    <Button as-child variant="outline" size="sm">
                        <a href="/admin/media" target="_blank" rel="noopener"
                            ><Upload class="size-4" /> Upload new</a
                        >
                    </Button>
                </div>

                <p
                    v-if="failed"
                    class="rounded-lg bg-vermilion/10 p-3 text-sm text-vermilion"
                    role="alert"
                >
                    Images could not be loaded. Check your connection and try
                    again.
                </p>

                <ul
                    v-if="assets.length"
                    class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4"
                >
                    <li v-for="asset in assets" :key="asset.id">
                        <button
                            type="button"
                            class="group w-full overflow-hidden rounded-xl border text-left transition hover:border-primary focus-visible:ring-2 focus-visible:ring-ring"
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
                    class="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground"
                >
                    No images match. Upload one in the media library, then
                    refresh.
                </p>

                <div class="flex justify-center">
                    <Loader2
                        v-if="loading"
                        class="size-5 animate-spin text-muted-foreground"
                        aria-label="Loading"
                    />
                    <Button
                        v-else-if="nextPage"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="load(nextPage)"
                        >Load more</Button
                    >
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
