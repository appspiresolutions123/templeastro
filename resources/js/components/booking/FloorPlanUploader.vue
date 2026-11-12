<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    FileText,
    Loader2,
    LogIn,
    RefreshCw,
    ShieldAlert,
    ShieldCheck,
    Trash2,
    UploadCloud,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useFormat } from '@/composables/useFormat';
import { useTrans } from '@/composables/useTrans';
import {
    destroy as destroyAttachment,
    store as storeAttachment,
} from '@/routes/booking/attachments';
import type { AttachmentSummary } from '@/types/domain';
import type { AttachmentPolicy } from '@/types/services';

const props = defineProps<{
    serviceId: number;
    attachments: AttachmentSummary[];
    policy: AttachmentPolicy;
    signInUrl: string;
    /** Saves the details already entered before leaving to sign in. */
    saveBeforeSignIn?: boolean;
}>();

const emit = defineEmits<{ signIn: [] }>();

type QueueItem = {
    key: string;
    file: File;
    status: 'queued' | 'uploading' | 'scanning' | 'error';
    progress: number;
    error: string | null;
};

const page = usePage();
const { t } = useTrans();
const { fileSize } = useFormat();

const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);
const queue = ref<QueueItem[]>([]);
const upload = useForm<{ file: File | null }>({ file: null });
const removing = ref<string | null>(null);

const signedIn = computed(() => !!page.props.auth?.user);
const remaining = computed(
    () =>
        props.policy.max_files -
        props.attachments.filter((a) => a.id !== removing.value).length -
        queue.value.filter((i) => i.status !== 'error').length,
);
const maxMb = computed(() => Math.round(props.policy.max_bytes / 1024 / 1024));

const allowed = ['application/pdf', 'image/jpeg', 'image/png'];

function pick() {
    input.value?.click();
}

function addFiles(files: FileList | File[] | null) {
    if (!files) {
        return;
    }

    for (const file of Array.from(files)) {
        const item: QueueItem = {
            key: `${file.name}-${file.size}-${Math.random()}`,
            file,
            status: 'queued',
            progress: 0,
            error: null,
        };

        if (remaining.value <= 0) {
            item.status = 'error';
            item.error = t('You can attach up to :max files.', {
                max: props.policy.max_files,
            });
        } else if (
            !allowed.includes(file.type) &&
            !/\.(pdf|jpe?g|png)$/i.test(file.name)
        ) {
            item.status = 'error';
            item.error = t('Only PDF, JPG or PNG files are accepted.');
        } else if (file.size > props.policy.max_bytes) {
            item.status = 'error';
            item.error = t('Files must be 10 MB or smaller.');
        }

        queue.value.push(item);
    }

    if (input.value) {
        input.value.value = '';
    }

    next();
}

function next() {
    if (upload.processing) {
        return;
    }

    const item = queue.value.find((i) => i.status === 'queued');

    if (!item) {
        return;
    }

    item.status = 'uploading';
    upload.file = item.file;

    upload.post(storeAttachment.url({ serviceId: props.serviceId }), {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onProgress: (event) => {
            item.progress = event?.percentage ?? 0;

            if (item.progress >= 100) {
                item.status = 'scanning';
            }
        },
        onSuccess: () => {
            queue.value = queue.value.filter((i) => i.key !== item.key);
        },
        onError: (errors) => {
            item.status = 'error';
            item.error =
                errors.file ??
                errors.domain ??
                t('The upload did not complete. Please try again.');
        },
        onCancel: () => {
            queue.value = queue.value.filter((i) => i.key !== item.key);
        },
        onFinish: () => {
            upload.reset();
            next();
        },
    });
}

function cancel(item: QueueItem) {
    if (item.status === 'uploading') {
        upload.cancel();
    } else {
        queue.value = queue.value.filter((i) => i.key !== item.key);
    }
}

function retry(item: QueueItem) {
    queue.value = queue.value.filter((i) => i.key !== item.key);
    addFiles([item.file]);
}

function remove(attachment: AttachmentSummary) {
    removing.value = attachment.id;
    router.delete(
        destroyAttachment.url({
            serviceId: props.serviceId,
            attachmentId: attachment.id,
        }),
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (removing.value = null),
        },
    );
}

/** Replace a rejected file: remove it and open the picker in the same click. */
function replace(attachment: AttachmentSummary) {
    remove(attachment);
    pick();
}

function onDrop(event: DragEvent) {
    dragging.value = false;
    addFiles(event.dataTransfer?.files ?? null);
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div
            class="rounded-xl border border-primary/25 bg-primary/5 p-4 text-sm"
            role="note"
        >
            <p class="flex items-center gap-2 font-semibold">
                <ShieldCheck class="size-4 text-success" aria-hidden="true" />
                {{ t('Who can see your files') }}
            </p>
            <p class="mt-1 text-muted-foreground">
                {{
                    t(
                        'Only the operations staff handling your request and your assigned expert. Files are scanned before anyone can open them, shared only through short-lived private links and never published. Remove names, phone numbers or other personal details that are not about the property. Files are reviewed for deletion 90 days after your consultation, and you can remove them from this draft at any time.',
                    )
                }}
            </p>
        </div>

        <div
            v-if="!signedIn"
            class="flex flex-col items-start gap-3 rounded-2xl border border-dashed border-border bg-card/50 p-5 sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-sm text-muted-foreground">
                {{
                    t(
                        'Sign in to attach floor plans securely. You can also continue now and add plans after you sign in, before submitting.',
                    )
                }}
            </p>
            <Button
                v-if="saveBeforeSignIn"
                type="button"
                variant="outline"
                class="h-11 shrink-0"
                @click="emit('signIn')"
            >
                <LogIn class="size-4" aria-hidden="true" />
                {{ t('Save and sign in to upload') }}
            </Button>
            <Button v-else as-child variant="outline" class="h-11 shrink-0">
                <Link :href="signInUrl"
                    ><LogIn class="size-4" aria-hidden="true" />
                    {{ t('Sign in to upload') }}</Link
                >
            </Button>
        </div>

        <template v-else>
            <div
                class="flex flex-col items-center justify-center gap-3 rounded-2xl border-2 border-dashed p-6 text-center transition"
                :class="
                    dragging
                        ? 'border-primary bg-primary/10'
                        : 'border-border bg-card/50'
                "
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="onDrop"
            >
                <span
                    class="grid size-12 grid-cols-1 place-items-center rounded-2xl bg-primary/12 ring-1 ring-primary/25"
                >
                    <UploadCloud class="size-6 text-gold" aria-hidden="true" />
                </span>
                <p class="font-medium">
                    {{ t('Drag floor plans here or choose files') }}
                </p>
                <p id="floor-plan-rules" class="text-xs text-muted-foreground">
                    {{
                        t(':types · up to :mb MB each · up to :max files', {
                            types: policy.types.join(', '),
                            mb: maxMb,
                            max: policy.max_files,
                        })
                    }}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    class="h-11"
                    :disabled="remaining <= 0"
                    @click="pick"
                    >{{ t('Choose files') }}</Button
                >
                <input
                    id="field-file"
                    ref="input"
                    type="file"
                    class="sr-only"
                    multiple
                    accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                    aria-describedby="floor-plan-rules"
                    :aria-label="t('Choose floor plan files')"
                    @change="
                        addFiles(($event.target as HTMLInputElement).files)
                    "
                />
                <p v-if="remaining <= 0" class="text-xs text-warning">
                    {{
                        t(
                            'You have reached the limit of :max files. Remove one to add another.',
                            { max: policy.max_files },
                        )
                    }}
                </p>
            </div>

            <ul
                v-if="queue.length || attachments.length"
                class="flex flex-col gap-2"
                aria-live="polite"
            >
                <li
                    v-for="item in queue"
                    :key="item.key"
                    class="flex flex-col gap-2 rounded-xl border border-border bg-card p-3"
                >
                    <div class="flex items-center gap-3">
                        <FileText
                            class="size-5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">
                                {{ item.file.name }}
                            </p>
                            <p
                                class="text-xs"
                                :class="
                                    item.status === 'error'
                                        ? 'text-vermilion'
                                        : 'text-muted-foreground'
                                "
                            >
                                <template v-if="item.status === 'queued'">{{
                                    t('Waiting…')
                                }}</template>
                                <template
                                    v-else-if="item.status === 'uploading'"
                                    >{{
                                        t('Uploading :percent%', {
                                            percent: item.progress,
                                        })
                                    }}</template
                                >
                                <template
                                    v-else-if="item.status === 'scanning'"
                                >
                                    <span class="inline-flex items-center gap-1"
                                        ><Loader2
                                            class="size-3 animate-spin"
                                            aria-hidden="true"
                                        />{{ t('Scanning for safety…') }}</span
                                    >
                                </template>
                                <template v-else>{{ item.error }}</template>
                            </p>
                        </div>
                        <Button
                            v-if="item.status === 'error'"
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="t('Try again')"
                            @click="retry(item)"
                            ><RefreshCw class="size-4"
                        /></Button>
                        <Button
                            v-if="item.status !== 'scanning'"
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="
                                item.status === 'uploading'
                                    ? t('Cancel upload')
                                    : t('Dismiss')
                            "
                            @click="cancel(item)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <div
                        v-if="item.status === 'uploading'"
                        class="h-1.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="item.progress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="t('Upload progress')"
                    >
                        <div
                            class="h-full rounded-full bg-primary transition-all"
                            :style="{ width: `${item.progress}%` }"
                        />
                    </div>
                </li>
                <li
                    v-for="attachment in attachments"
                    :key="attachment.id"
                    class="flex items-center gap-3 rounded-xl border p-3"
                    :class="
                        attachment.scan_status === 'rejected'
                            ? 'border-vermilion/40 bg-vermilion/5'
                            : 'border-border bg-card'
                    "
                >
                    <component
                        :is="
                            attachment.scan_status === 'clean'
                                ? CheckCircle2
                                : attachment.scan_status === 'rejected'
                                  ? ShieldAlert
                                  : Loader2
                        "
                        class="size-5 shrink-0"
                        :class="
                            attachment.scan_status === 'clean'
                                ? 'text-success'
                                : attachment.scan_status === 'rejected'
                                  ? 'text-vermilion'
                                  : 'animate-spin text-muted-foreground'
                        "
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">
                            {{ attachment.name }}
                        </p>
                        <p
                            class="text-xs"
                            :class="
                                attachment.scan_status === 'rejected'
                                    ? 'text-vermilion'
                                    : 'text-muted-foreground'
                            "
                        >
                            <template
                                v-if="attachment.scan_status === 'clean'"
                                >{{
                                    t(
                                        'Clean · :size · ready to share with your expert',
                                        { size: fileSize(attachment.size) },
                                    )
                                }}</template
                            >
                            <template
                                v-else-if="
                                    attachment.scan_status === 'rejected'
                                "
                                >{{
                                    t(
                                        'Rejected: :reason It will not be shared.',
                                        {
                                            reason:
                                                attachment.rejected_reason ??
                                                '',
                                        },
                                    )
                                }}</template
                            >
                            <template v-else>{{
                                t('Scanning for safety…')
                            }}</template>
                        </p>
                    </div>
                    <Button
                        v-if="attachment.scan_status === 'rejected'"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-9"
                        :disabled="
                            upload.processing || removing === attachment.id
                        "
                        @click="replace(attachment)"
                        >{{ t('Replace') }}</Button
                    >
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :disabled="
                            upload.processing || removing === attachment.id
                        "
                        :aria-label="
                            t('Remove :name', { name: attachment.name })
                        "
                        @click="remove(attachment)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                {{
                    t(
                        'A plan is optional. You can submit without one if your package supports a verbal consultation.',
                    )
                }}
            </p>
        </template>
    </div>
</template>
