<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ClipboardCheck,
    Eye,
    EyeOff,
    ExternalLink,
    ImageIcon,
    Pencil,
    Clapperboard,
    Send,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AdminPageHeader from '@/components/admin/AdminPageHeader.vue';
import ActionMenu from '@/components/admin/list/ActionMenu.vue';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import MediaPicker from '@/components/admin/MediaPicker.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type Option = { value: number; label: string };
type VideoOption = { value: string; label: string; poster: string | null };
type Pending = {
    id: number;
    version: number;
    locale: string;
    status: string;
    status_label: string;
    author: string | null;
    author_id: number | null;
    review_note: string | null;
    data: Record<string, unknown>;
};
type Section = {
    id: number;
    key: string;
    label: string;
    description: string;
    image: string | null;
    video: string | null;
    items: 'words' | 'poojas' | 'temples' | 'articles' | 'astrologers' | null;
    max_items: number;
    visible: boolean;
    sort: number;
    values: {
        en: {
            eyebrow: string | null;
            title: string | null;
            subtitle: string | null;
            image: string | null;
            video: string | null;
            words: string[];
            items: number[];
        };
        te: {
            eyebrow: string | null;
            title: string | null;
            subtitle: string | null;
            approved: boolean;
        };
    };
    pending: Pending[];
};

const props = defineProps<{
    sections: Section[];
    options: Record<
        'poojas' | 'temples' | 'articles' | 'astrologers',
        Option[]
    >;
    videos: VideoOption[];
    can: { review: boolean };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Homepage', href: '/admin/homepage' }] },
});

const toneFor = (status: string) =>
    ({
        draft: 'muted',
        in_review: 'info',
        returned: 'danger',
        scheduled: 'action',
    })[status] ?? 'muted';

/* ---------- Ordering (reviewers) ---------- */
const order = ref<string[]>(props.sections.map((s) => s.key));
watch(
    () => props.sections,
    (sections) => (order.value = sections.map((s) => s.key)),
);
const orderedSections = computed(() =>
    order.value
        .map((key) => props.sections.find((s) => s.key === key)!)
        .filter(Boolean),
);
const orderChanged = computed(
    () => order.value.join() !== props.sections.map((s) => s.key).join(),
);

function move(index: number, delta: number) {
    const next = [...order.value];
    const target = index + delta;

    if (target < 0 || target >= next.length) {
        return;
    }

    [next[index], next[target]] = [next[target], next[index]];
    order.value = next;
}

function saveOrder() {
    router.put(
        '/admin/homepage-order',
        { order: order.value },
        { preserveScroll: true },
    );
}

/* ---------- Visibility (reviewers) ---------- */
const visibilityTarget = ref<Section | null>(null);
const visibilityForm = useForm({ visible: true, reason: '' });

function askVisibility(section: Section) {
    visibilityTarget.value = section;
    visibilityForm.visible = !section.visible;
    visibilityForm.reason = '';
    visibilityForm.clearErrors();
}

function submitVisibility() {
    if (!visibilityTarget.value) {
        return;
    }

    visibilityForm.put(
        `/admin/homepage/${visibilityTarget.value.key}/visibility`,
        {
            preserveScroll: true,
            onSuccess: () => (visibilityTarget.value = null),
        },
    );
}

/* ---------- Editing ---------- */
const editing = ref<Section | null>(null);
const locale = ref<'en' | 'te'>('en');
const form = useForm({
    locale: 'en' as 'en' | 'te',
    eyebrow: '',
    title: '',
    subtitle: '',
    image: null as string | null,
    video: '',
    words: [] as string[],
    items: [] as number[],
    change_summary: '',
    send_for_review: false,
});

const ownDraft = (section: Section, loc: string) =>
    section.pending.find(
        (p) =>
            p.locale === loc &&
            (p.status === 'draft' || p.status === 'returned'),
    );

function fill(section: Section, loc: 'en' | 'te') {
    const draft = ownDraft(section, loc)?.data as
        | Record<string, any>
        | undefined;
    const live = section.values[loc] as Record<string, any>;
    const settings = (draft?.settings ?? {}) as Record<string, any>;

    form.locale = loc;
    form.eyebrow =
        (loc === 'en'
            ? (settings.eyebrow ?? live.eyebrow)
            : (draft?.eyebrow ?? live.eyebrow)) ?? '';
    form.title = draft?.title ?? live.title ?? '';
    form.subtitle = draft?.subtitle ?? live.subtitle ?? '';
    form.image = loc === 'en' ? (settings.image ?? live.image ?? null) : null;
    form.video =
        loc === 'en' && section.video !== null
            ? ((settings.video as string | undefined) ?? live.video ?? '')
            : '';
    form.words =
        loc === 'en'
            ? [
                  ...((settings.words as string[] | undefined) ??
                      live.words ??
                      []),
              ]
            : [];
    form.items =
        loc === 'en'
            ? [...((draft?.items as number[] | undefined) ?? live.items ?? [])]
            : [];
    form.change_summary = '';
    form.defaults();
    form.clearErrors();
}

/** Closing the editor with unsaved edits asks first. */
function closeEditor(open: boolean) {
    if (
        !open &&
        (!form.isDirty ||
            window.confirm('Discard your unsaved changes to this section?'))
    ) {
        editing.value = null;
    }
}

function edit(section: Section) {
    editing.value = section;
    locale.value = 'en';
    fill(section, 'en');
}

watch(locale, (loc) => editing.value && fill(editing.value, loc));

const itemOptions = computed(() =>
    editing.value?.items && editing.value.items !== 'words'
        ? props.options[editing.value.items]
        : [],
);

function toggleItem(id: number) {
    const index = form.items.indexOf(id);

    if (index >= 0) {
        form.items.splice(index, 1);
    } else if (editing.value && form.items.length < editing.value.max_items) {
        form.items.push(id);
    }
}

const wordsText = computed({
    get: () => form.words.join('\n'),
    set: (value: string) =>
        (form.words = value
            .split('\n')
            .map((w) => w.trim())
            .filter(Boolean)),
});

function save(submit: boolean) {
    if (!editing.value) {
        return;
    }

    form.send_for_review = submit;
    form.transform((data) => {
        const payload: Record<string, unknown> = { ...data };

        if (data.locale !== 'en' || editing.value?.items !== 'words') {
            delete payload.words;
        }

        if (
            data.locale !== 'en' ||
            !editing.value?.items ||
            editing.value.items === 'words'
        ) {
            delete payload.items;
        }

        if (data.locale !== 'en') {
            delete payload.image;
        }

        if (data.locale !== 'en' || editing.value?.video === null) {
            delete payload.video;
        }

        return payload;
    }).put(`/admin/homepage/${editing.value.key}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function submitDraft(version: Pending) {
    router.post(
        `/admin/homepage/versions/${version.id}/submit`,
        {},
        { preserveScroll: true },
    );
}

const discardTarget = ref<Pending | null>(null);
const discarding = ref(false);

function discard() {
    if (!discardTarget.value) {
        return;
    }

    router.delete(`/admin/homepage/versions/${discardTarget.value.id}`, {
        preserveScroll: true,
        onStart: () => (discarding.value = true),
        onFinish: () => (discarding.value = false),
        onSuccess: () => (discardTarget.value = null),
    });
}

const headerMenu = [
    {
        label: 'View homepage',
        icon: ExternalLink,
        href: '/en',
        external: true,
    },
    {
        label: 'Homepage versions in review',
        icon: ClipboardCheck,
        href: '/admin/reviews?type=placement',
    },
];

const thumb = (path: string | null) =>
    path ? `/${path.replace(/^\/+/, '')}` : null;

const videoOption = (path: string | null | undefined) =>
    path ? props.videos.find((v) => v.value === path) : undefined;
const videoLabel = (path: string | null | undefined) =>
    path ? (videoOption(path)?.label ?? path) : 'None';
</script>

<template>
    <Head title="Homepage" />

    <div class="space-y-5">
        <AdminPageHeader
            title="Homepage"
            description="Text, images, videos and featured items for each landing-page section; a different reviewer publishes every change."
        >
            <template #actions>
                <Button
                    v-if="can.review"
                    :disabled="!orderChanged"
                    @click="saveOrder"
                    >Save order</Button
                >
                <ActionMenu :items="headerMenu" />
            </template>
        </AdminPageHeader>

        <p
            v-if="orderChanged"
            class="rounded-lg border border-gold/30 bg-gold/10 px-3 py-2 text-sm"
            role="status"
        >
            Section order changed — choose <b>Save order</b> to apply it.
        </p>

        <ol class="space-y-3">
            <li
                v-for="(section, index) in orderedSections"
                :key="section.key"
                class="rounded-2xl border bg-card p-4 transition sm:p-5"
                :class="
                    section.visible
                        ? 'border-border'
                        : 'border-dashed border-border opacity-70'
                "
            >
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
                    <div class="flex items-center gap-2 lg:flex-col">
                        <span
                            class="grid size-8 place-items-center rounded-lg bg-muted text-sm font-bold"
                            >{{ index + 1 }}</span
                        >
                        <template v-if="can.review">
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :disabled="index === 0"
                                :aria-label="`Move ${section.label} up`"
                                @click="move(index, -1)"
                                ><ArrowUp class="size-4"
                            /></Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :disabled="index === orderedSections.length - 1"
                                :aria-label="`Move ${section.label} down`"
                                @click="move(index, 1)"
                                ><ArrowDown class="size-4"
                            /></Button>
                        </template>
                    </div>

                    <div
                        v-if="section.image !== null || section.video !== null"
                        class="relative h-20 w-32 shrink-0 overflow-hidden rounded-xl bg-muted"
                    >
                        <img
                            v-if="videoOption(section.values.en.video)?.poster"
                            :src="videoOption(section.values.en.video)!.poster!"
                            alt=""
                            class="size-full object-cover"
                        />
                        <img
                            v-else-if="
                                thumb(section.values.en.image ?? section.image)
                            "
                            :src="
                                thumb(section.values.en.image ?? section.image)!
                            "
                            alt=""
                            class="size-full object-cover"
                        />
                        <ImageIcon
                            v-else
                            class="m-auto size-6 text-muted-foreground"
                        />
                        <span
                            v-if="section.values.en.video"
                            class="absolute right-1.5 bottom-1.5 grid size-6 place-items-center rounded-full bg-black/60 text-white"
                            ><Clapperboard class="size-3.5"
                        /></span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold">{{ section.label }}</h2>
                            <StatusBadge
                                v-if="!section.visible"
                                tone="muted"
                                label="Hidden"
                            />
                            <StatusBadge
                                v-if="!section.values.te.approved"
                                tone="warning"
                                label="Telugu missing"
                                :dot="false"
                            />
                            <StatusBadge
                                v-for="p in section.pending"
                                :key="p.id"
                                :tone="toneFor(p.status)"
                                :label="`${p.locale.toUpperCase()} v${p.version} · ${p.status_label}`"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ section.description }}
                        </p>
                        <dl class="mt-2 space-y-0.5 text-sm">
                            <div
                                v-if="section.values.en.eyebrow"
                                class="text-xs font-semibold tracking-wide text-gold uppercase"
                            >
                                {{ section.values.en.eyebrow }}
                            </div>
                            <div class="font-medium">
                                {{ section.values.en.title }}
                            </div>
                            <div
                                v-if="section.values.en.subtitle"
                                class="line-clamp-2 text-muted-foreground"
                            >
                                {{ section.values.en.subtitle }}
                            </div>
                            <div
                                v-if="section.video !== null"
                                class="flex items-center gap-1 text-xs text-muted-foreground"
                            >
                                <Clapperboard class="size-3.5" />
                                Background video:
                                {{ videoLabel(section.values.en.video) }}
                            </div>
                            <div
                                v-if="
                                    section.items && section.items !== 'words'
                                "
                                class="text-xs text-muted-foreground"
                            >
                                Featured:
                                {{
                                    section.values.en.items.length
                                        ? `${section.values.en.items.length} chosen`
                                        : 'automatic selection'
                                }}
                            </div>
                        </dl>
                        <ul class="mt-2 space-y-1">
                            <li
                                v-for="p in section.pending.filter(
                                    (x) => x.status === 'returned',
                                )"
                                :key="p.id"
                                class="rounded-lg bg-vermilion/8 px-3 py-2 text-xs"
                            >
                                <b>Returned:</b> {{ p.review_note }}
                            </li>
                        </ul>
                    </div>

                    <div
                        class="flex flex-wrap gap-2 lg:flex-col lg:items-stretch"
                    >
                        <Button size="sm" @click="edit(section)"
                            ><Pencil class="size-4" /> Edit</Button
                        >
                        <template
                            v-for="p in section.pending"
                            :key="`a-${p.id}`"
                        >
                            <Button
                                v-if="
                                    p.status === 'draft' ||
                                    p.status === 'returned'
                                "
                                size="sm"
                                variant="outline"
                                @click="submitDraft(p)"
                                ><Send class="size-4" /> Submit
                                {{ p.locale.toUpperCase() }}</Button
                            >
                            <Button
                                v-if="
                                    p.status === 'draft' ||
                                    p.status === 'returned'
                                "
                                size="sm"
                                variant="ghost"
                                @click="discardTarget = p"
                                ><Trash2 class="size-4" /> Discard</Button
                            >
                        </template>
                        <Button
                            v-if="can.review"
                            size="sm"
                            variant="ghost"
                            @click="askVisibility(section)"
                        >
                            <component
                                :is="section.visible ? EyeOff : Eye"
                                class="size-4"
                            />
                            {{ section.visible ? 'Hide' : 'Show' }}
                        </Button>
                    </div>
                </div>
            </li>
        </ol>
    </div>

    <!-- Editor -->
    <Sheet :open="editing !== null" @update:open="closeEditor">
        <SheetContent side="right" class="w-full overflow-y-auto sm:max-w-xl">
            <SheetHeader>
                <SheetTitle>Edit · {{ editing?.label }}</SheetTitle>
                <SheetDescription
                    >Saved as a draft. Publishing needs approval from a
                    different reviewer.</SheetDescription
                >
            </SheetHeader>

            <div v-if="editing" class="space-y-5 px-4 pb-6">
                <div
                    class="inline-flex rounded-full bg-muted p-1"
                    role="tablist"
                    aria-label="Language"
                >
                    <button
                        v-for="loc in ['en', 'te'] as const"
                        :key="loc"
                        type="button"
                        role="tab"
                        :aria-selected="locale === loc"
                        class="rounded-full px-4 py-1.5 text-sm font-medium transition"
                        :class="
                            locale === loc
                                ? 'bg-background shadow'
                                : 'text-muted-foreground'
                        "
                        @click="locale = loc"
                    >
                        {{ loc === 'en' ? 'English' : 'తెలుగు' }}
                    </button>
                </div>

                <p
                    v-if="locale === 'te'"
                    class="rounded-lg bg-muted p-3 text-xs text-muted-foreground"
                >
                    Leave a field empty to use the reviewed Telugu interface
                    translation. English: “{{ editing.values.en.title }}”
                </p>

                <div class="space-y-1.5">
                    <Label for="hp-eyebrow"
                        >Eyebrow (small label above the title)</Label
                    >
                    <Input
                        id="hp-eyebrow"
                        v-model="form.eyebrow"
                        maxlength="120"
                        :lang="locale"
                    />
                    <p
                        v-if="form.errors.eyebrow"
                        class="text-xs text-vermilion"
                    >
                        {{ form.errors.eyebrow }}
                    </p>
                </div>
                <div class="space-y-1.5">
                    <Label for="hp-title">{{
                        editing.key === 'hero'
                            ? 'Headline second line'
                            : 'Title'
                    }}</Label>
                    <Input
                        id="hp-title"
                        v-model="form.title"
                        maxlength="160"
                        :lang="locale"
                        :required="locale === 'en'"
                    />
                    <p v-if="form.errors.title" class="text-xs text-vermilion">
                        {{ form.errors.title }}
                    </p>
                </div>
                <div class="space-y-1.5">
                    <Label for="hp-subtitle">Introduction</Label>
                    <textarea
                        id="hp-subtitle"
                        v-model="form.subtitle"
                        rows="4"
                        maxlength="500"
                        :lang="locale"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                    />
                    <p
                        v-if="form.errors.subtitle"
                        class="text-xs text-vermilion"
                    >
                        {{ form.errors.subtitle }}
                    </p>
                </div>

                <template v-if="locale === 'en'">
                    <MediaPicker
                        v-if="editing.image !== null"
                        id="hp-image"
                        v-model="form.image"
                        label="Section photo"
                        help="Choose a photo with recorded rights. Never use a photo that implies a relationship with a specific temple or person."
                        :error="form.errors.image"
                    />

                    <div v-if="editing.video !== null" class="space-y-1.5">
                        <Label for="hp-video">Background video</Label>
                        <select
                            id="hp-video"
                            v-model="form.video"
                            class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm"
                        >
                            <option value="">
                                None (show the section photo)
                            </option>
                            <option
                                v-for="video in videos"
                                :key="video.value"
                                :value="video.value"
                            >
                                {{ video.label }}
                            </option>
                        </select>
                        <p class="text-xs text-muted-foreground">
                            Silent looping clips bundled with the site. They
                            pause off-screen and show the poster when visitors
                            prefer reduced motion.
                        </p>
                        <video
                            v-if="form.video"
                            :key="form.video"
                            :src="thumb(form.video) ?? undefined"
                            :poster="
                                videoOption(form.video)?.poster ?? undefined
                            "
                            class="aspect-video w-full rounded-xl bg-muted object-cover"
                            muted
                            loop
                            autoplay
                            playsinline
                            controls
                            preload="metadata"
                            aria-label="Background video preview"
                        />
                        <p
                            v-if="form.errors.video"
                            class="text-xs text-vermilion"
                        >
                            {{ form.errors.video }}
                        </p>
                    </div>

                    <div v-if="editing.items === 'words'" class="space-y-1.5">
                        <Label for="hp-words"
                            >Rotating headline words (one per line, up to
                            {{ editing.max_items }})</Label
                        >
                        <textarea
                            id="hp-words"
                            v-model="wordsText"
                            rows="5"
                            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                        />
                        <p class="text-xs text-muted-foreground">
                            Shown after “Book …”. Telugu uses the interface
                            translations.
                        </p>
                        <p
                            v-if="form.errors.words"
                            class="text-xs text-vermilion"
                        >
                            {{ form.errors.words }}
                        </p>
                    </div>

                    <fieldset v-if="itemOptions.length" class="space-y-2">
                        <legend class="text-sm font-medium">
                            Featured items ({{ form.items.length }}/{{
                                editing.max_items
                            }}, in the order chosen)
                        </legend>
                        <p class="text-xs text-muted-foreground">
                            Leave all unticked to use the automatic selection.
                            Unpublished items never appear.
                        </p>
                        <ul
                            class="max-h-64 space-y-1 overflow-y-auto rounded-lg border border-border p-2"
                        >
                            <li v-for="opt in itemOptions" :key="opt.value">
                                <label
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-muted"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="
                                            form.items.includes(opt.value)
                                        "
                                        :disabled="
                                            !form.items.includes(opt.value) &&
                                            form.items.length >=
                                                editing.max_items
                                        "
                                        @change="toggleItem(opt.value)"
                                    />
                                    <span class="flex-1">{{ opt.label }}</span>
                                    <span
                                        v-if="form.items.includes(opt.value)"
                                        class="text-xs font-semibold text-gold"
                                        >#{{
                                            form.items.indexOf(opt.value) + 1
                                        }}</span
                                    >
                                </label>
                            </li>
                        </ul>
                        <p
                            v-if="form.errors.items"
                            class="text-xs text-vermilion"
                        >
                            {{ form.errors.items }}
                        </p>
                    </fieldset>
                </template>

                <div class="space-y-1.5">
                    <Label for="hp-summary"
                        >What changed? (for the reviewer)</Label
                    >
                    <Input
                        id="hp-summary"
                        v-model="form.change_summary"
                        maxlength="300"
                    />
                </div>

                <div class="flex flex-wrap gap-2 border-t border-border pt-4">
                    <Button
                        :disabled="form.processing"
                        variant="outline"
                        @click="save(false)"
                        >Save draft</Button
                    >
                    <Button :disabled="form.processing" @click="save(true)"
                        ><Send class="size-4" /> Save & submit for
                        review</Button
                    >
                </div>
            </div>
        </SheetContent>
    </Sheet>

    <!-- Visibility reason -->
    <Dialog
        :open="visibilityTarget !== null"
        @update:open="(v) => !v && (visibilityTarget = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle
                    >{{ visibilityForm.visible ? 'Show' : 'Hide' }} “{{
                        visibilityTarget?.label
                    }}”</DialogTitle
                >
                <DialogDescription
                    >This takes effect immediately and is recorded in the audit
                    log.</DialogDescription
                >
            </DialogHeader>
            <div class="space-y-1.5">
                <Label for="hp-reason">Reason</Label>
                <Input
                    id="hp-reason"
                    v-model="visibilityForm.reason"
                    maxlength="300"
                />
                <p
                    v-if="visibilityForm.errors.reason"
                    class="text-xs text-vermilion"
                >
                    {{ visibilityForm.errors.reason }}
                </p>
            </div>
            <DialogFooter>
                <Button variant="ghost" @click="visibilityTarget = null"
                    >Cancel</Button
                >
                <Button
                    :disabled="visibilityForm.processing"
                    @click="submitVisibility"
                    >Confirm</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <ActionDialog
        :open="discardTarget !== null"
        title="Discard this draft?"
        :description="`${discardTarget?.locale.toUpperCase()} v${discardTarget?.version} is deleted. The live section is unchanged.`"
        submit-label="Discard draft"
        destructive
        :processing="discarding"
        @update:open="(v) => !v && (discardTarget = null)"
        @submit="discard"
    />
</template>
