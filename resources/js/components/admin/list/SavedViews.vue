<script setup lang="ts">
/*
 * Saved views for a console list: name the current filters and sort, then switch back to
 * them in one click. Views are private to the signed-in staff member and stored server-side
 * (App\Http\Controllers\Admin\Operations\SavedViewController).
 */
import { router, usePage } from '@inertiajs/vue3';
import { Bookmark, BookmarkPlus, Check, Trash2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { xsrfToken } from '@/components/admin/editorial/filters';
import ActionDialog from '@/components/admin/ops/ActionDialog.vue';
import FormField from '@/components/admin/ops/FormField.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';

type SavedView = { id: number; name: string; query: string };

const props = defineProps<{
    /** List key: bookings, support, providers or content. */
    list: string;
    /** The list's base URL, e.g. /admin/bookings. */
    url: string;
}>();

const page = usePage();
const views = ref<SavedView[]>([]);
const loaded = ref(false);
const dialogOpen = ref(false);
const name = ref('');
const error = ref('');
const saving = ref(false);

/** Decoded, sorted key/value pairs without paging, for comparing queries. */
const normalize = (query: string) =>
    JSON.stringify(
        [...new URLSearchParams(query).entries()]
            .filter(
                ([key, value]) =>
                    value !== '' && !['page', 'message'].includes(key),
            )
            .sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)),
    );

/** Current query without paging. */
const currentQuery = computed(() => {
    const entries = JSON.parse(
        normalize(page.url.split('?')[1] ?? ''),
    ) as string[][];

    return new URLSearchParams(entries).toString();
});

const activeView = computed(() =>
    views.value.find(
        (view) => normalize(view.query) === normalize(currentQuery.value),
    ),
);

const request = async (input: string, init: RequestInit = {}) => {
    const response = await fetch(input, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...init.headers,
        },
    });
    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(
            body?.errors?.name?.[0] ?? body?.message ?? 'Something went wrong.',
        );
    }

    return body as { views: SavedView[] };
};

const load = async () => {
    try {
        const body = await request(
            `/admin/saved-views?list=${encodeURIComponent(props.list)}`,
        );
        views.value = body.views;
    } catch {
        views.value = [];
    } finally {
        loaded.value = true;
    }
};

onMounted(load);

const openSave = () => {
    name.value = activeView.value?.name ?? '';
    error.value = '';
    dialogOpen.value = true;
};

const save = async () => {
    if (name.value.trim().length < 2) {
        error.value = 'Give the view a name of at least 2 characters.';

        return;
    }

    saving.value = true;

    try {
        const body = await request('/admin/saved-views', {
            method: 'POST',
            body: JSON.stringify({
                list: props.list,
                name: name.value.trim(),
                query: currentQuery.value,
            }),
        });
        views.value = body.views;
        dialogOpen.value = false;
        toast.success(`Saved view “${name.value.trim()}”.`);
    } catch (exception) {
        error.value = (exception as Error).message;
    } finally {
        saving.value = false;
    }
};

const remove = async (view: SavedView) => {
    if (!window.confirm(`Delete the saved view “${view.name}”?`)) {
        return;
    }

    try {
        const body = await request(`/admin/saved-views/${view.id}`, {
            method: 'DELETE',
        });
        views.value = body.views;
        toast.success(`Deleted “${view.name}”.`);
    } catch (exception) {
        toast.error((exception as Error).message);
    }
};

const apply = (view: SavedView) =>
    router.visit(view.query ? `${props.url}?${view.query}` : props.url, {
        preserveScroll: true,
    });
</script>

<template>
    <div>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    size="sm"
                    class="h-9"
                    :aria-label="
                        activeView
                            ? `Saved views (current: ${activeView.name})`
                            : 'Saved views'
                    "
                >
                    <Bookmark
                        class="size-4"
                        :class="activeView ? 'fill-gold text-gold' : ''"
                        aria-hidden="true"
                    />
                    <span class="hidden max-w-32 truncate sm:inline">{{
                        activeView ? activeView.name : 'Views'
                    }}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-64">
                <DropdownMenuLabel class="text-xs text-muted-foreground"
                    >Your saved views</DropdownMenuLabel
                >
                <p
                    v-if="loaded && !views.length"
                    class="px-2 py-1.5 text-xs text-muted-foreground"
                >
                    None yet. Set filters, then save them here.
                </p>
                <div
                    v-for="view in views"
                    :key="view.id"
                    class="flex items-center gap-1"
                >
                    <DropdownMenuItem
                        class="min-w-0 flex-1"
                        @select="apply(view)"
                    >
                        <Check
                            class="size-4"
                            :class="
                                activeView?.id === view.id
                                    ? 'opacity-100'
                                    : 'opacity-0'
                            "
                            aria-hidden="true"
                        />
                        <span class="truncate">{{ view.name }}</span>
                    </DropdownMenuItem>
                    <button
                        type="button"
                        class="grid size-7 shrink-0 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-vermilion"
                        :aria-label="`Delete saved view ${view.name}`"
                        @click.stop="remove(view)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>
                <DropdownMenuSeparator />
                <DropdownMenuItem @select="openSave">
                    <BookmarkPlus class="size-4" aria-hidden="true" />
                    {{
                        activeView ? 'Update this view…' : 'Save current view…'
                    }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <ActionDialog
            v-model:open="dialogOpen"
            title="Save current view"
            description="Saves the current filters and sort for this list. Only you can see your saved views. Saving with an existing name replaces it."
            submit-label="Save view"
            :processing="saving"
            @submit="save"
        >
            <FormField
                :id="`saved-view-name-${list}`"
                label="Name"
                required
                :error="error"
                hint="For example: Hyderabad poojas this week."
            >
                <template #default="{ id, describedBy, invalid }">
                    <Input
                        :id="id"
                        v-model="name"
                        maxlength="60"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        @keydown.enter.prevent="save"
                    />
                </template>
            </FormField>
        </ActionDialog>
    </div>
</template>
