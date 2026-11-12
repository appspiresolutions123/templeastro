<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/profile';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Profile', href: edit() }],
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
</script>

<template>
    <Head title="Profile" />

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Profile"
            description="The name and work email other staff see in assignments and the audit log."
        />

        <Form
            v-if="user"
            v-bind="ProfileController.update.form()"
            class="space-y-5"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Full name</Label>
                <Input
                    id="name"
                    name="name"
                    class="h-11"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    :aria-invalid="!!errors.name"
                    :aria-describedby="errors.name ? 'name-error' : undefined"
                />
                <InputError id="name-error" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Work email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    class="h-11"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    :aria-invalid="!!errors.email"
                    :aria-describedby="errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" :message="errors.email" />
            </div>

            <Button :disabled="processing" data-test="update-profile-button">
                <Spinner v-if="processing" />
                Save profile
            </Button>
        </Form>

        <p class="text-xs text-muted-foreground">
            Role changes and deactivation are handled by an administrator.
        </p>
    </div>
</template>
