<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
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
import { store } from '@/routes/admin/content';
import FormField from './FormField.vue';
import NativeSelect from './NativeSelect.vue';
import type { ContentType, Option } from '@/types/admin-editorial';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
    type: ContentType | null;
    options: {
        cities: Option<number>[];
        categories: Option<number>[];
        helpCategories: Option[];
        policySlugs: Option[];
    };
}>();

const labels: Record<ContentType, string> = {
    temple: 'temple listing',
    festival: 'festival definition',
    article: 'library article',
    help: 'help article',
    policy: 'policy version',
    page: 'page',
};

const form = useForm({
    title: '',
    deity: '',
    city_id: null as number | null,
    library_category_id: null as number | null,
    article_type: 'article',
    category: null as string | null,
    slug: null as string | null,
});

watch(open, (value) => {
    if (value) {
        form.reset();
        form.clearErrors();
    }
});

const heading = computed(() =>
    props.type ? `New ${labels[props.type]}` : 'New content',
);

const suggestSlug = () => {
    if (props.type === 'page' && !form.slug && form.title) {
        form.slug = form.title
            .toLowerCase()
            .normalize('NFKD')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }
};

const submit = () => {
    if (props.type) {
        form.post(store.url(props.type));
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ heading }}</DialogTitle>
                    <DialogDescription>
                        {{
                            type === 'policy'
                                ? 'Starts a draft copy of the latest version. Publishing creates a new version; accepted bookings keep theirs.'
                                : 'Creates a draft record and opens the structured editor. Nothing is public until a reviewer approves it.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <FormField
                    v-if="type !== 'policy'"
                    id="create-title"
                    :label="
                        type === 'temple' || type === 'festival'
                            ? 'Name'
                            : 'Title'
                    "
                    :error="form.errors.title"
                    required
                >
                    <template #default="{ id, describedby, invalid }">
                        <Input
                            :id="id"
                            v-model="form.title"
                            :aria-describedby="describedby"
                            :aria-invalid="invalid || undefined"
                            autofocus
                            @blur="suggestSlug"
                        />
                    </template>
                </FormField>

                <FormField
                    v-if="type === 'page'"
                    id="create-page-slug"
                    label="Address (slug)"
                    :error="form.errors.slug"
                    hint="Lowercase letters, numbers and hyphens. The page will live at /en/pages/your-slug and cannot be renamed later."
                    required
                >
                    <template #default="{ id, describedby, invalid }">
                        <Input
                            :id="id"
                            :model-value="form.slug ?? ''"
                            placeholder="e.g. community-guidelines"
                            @update:model-value="(v) => (form.slug = String(v))"
                            :aria-describedby="describedby"
                            :aria-invalid="invalid || undefined"
                        />
                    </template>
                </FormField>

                <template v-if="type === 'temple'">
                    <FormField
                        id="create-deity"
                        label="Presiding deity"
                        :error="form.errors.deity"
                        required
                    >
                        <template #default="{ id, describedby, invalid }">
                            <Input
                                :id="id"
                                v-model="form.deity"
                                :aria-describedby="describedby"
                                :aria-invalid="invalid || undefined"
                            />
                        </template>
                    </FormField>
                    <FormField
                        id="create-city"
                        label="City"
                        :error="form.errors.city_id"
                        required
                    >
                        <template #default="{ id, describedby, invalid }">
                            <NativeSelect
                                :id="id"
                                v-model="form.city_id"
                                :options="options.cities"
                                placeholder="Choose a city"
                                :describedby="describedby"
                                :invalid="invalid"
                            />
                        </template>
                    </FormField>
                </template>

                <template v-if="type === 'article'">
                    <FormField
                        id="create-category"
                        label="Library category"
                        :error="form.errors.library_category_id"
                        required
                    >
                        <template #default="{ id, describedby, invalid }">
                            <NativeSelect
                                :id="id"
                                v-model="form.library_category_id"
                                :options="options.categories"
                                placeholder="Choose a category"
                                :describedby="describedby"
                                :invalid="invalid"
                            />
                        </template>
                    </FormField>
                    <FormField id="create-article-type" label="Format">
                        <template #default="{ id }">
                            <NativeSelect
                                :id="id"
                                v-model="form.article_type"
                                :options="[
                                    { value: 'article', label: 'Article' },
                                    {
                                        value: 'verse',
                                        label: 'Verse / sloka selection',
                                    },
                                ]"
                            />
                        </template>
                    </FormField>
                </template>

                <FormField
                    v-if="type === 'help'"
                    id="create-help-category"
                    label="Help category"
                    :error="form.errors.category"
                    required
                >
                    <template #default="{ id, describedby, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.category"
                            :options="options.helpCategories"
                            placeholder="Choose a category"
                            :describedby="describedby"
                            :invalid="invalid"
                        />
                    </template>
                </FormField>

                <FormField
                    v-if="type === 'policy'"
                    id="create-policy"
                    label="Policy"
                    :error="form.errors.slug"
                    required
                >
                    <template #default="{ id, describedby, invalid }">
                        <NativeSelect
                            :id="id"
                            v-model="form.slug"
                            :options="options.policySlugs"
                            placeholder="Choose a policy"
                            :describedby="describedby"
                            :invalid="invalid"
                        />
                    </template>
                </FormField>

                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Create draft</Button
                    >
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
