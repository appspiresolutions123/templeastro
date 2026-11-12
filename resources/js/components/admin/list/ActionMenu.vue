<script setup lang="ts">
/*
 * "More" menu for secondary page or row actions, so headers keep one primary button.
 * Items either link (`href`, optional `download` for plain file links) or run `onSelect`.
 */
import { Link } from '@inertiajs/vue3';
import { MoreHorizontal } from '@lucide/vue';
import type { Component } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type ActionMenuItem = {
    label: string;
    icon?: Component;
    href?: string;
    /** Plain anchor (no Inertia visit), e.g. CSV downloads. */
    external?: boolean;
    onSelect?: () => void;
    destructive?: boolean;
    disabled?: boolean;
    /** Draw a separator above this item. */
    separated?: boolean;
};

withDefaults(
    defineProps<{
        items: ActionMenuItem[];
        label?: string;
        /** Show the label next to the icon (page headers) instead of icon-only (rows). */
        showLabel?: boolean;
        align?: 'start' | 'end';
    }>(),
    { label: 'More actions', showLabel: false, align: 'end' },
);
</script>

<template>
    <DropdownMenu v-if="items.length">
        <DropdownMenuTrigger as-child>
            <Button
                variant="outline"
                :size="showLabel ? 'default' : 'icon'"
                :aria-label="showLabel ? undefined : label"
            >
                <MoreHorizontal class="size-4" aria-hidden="true" />
                <span v-if="showLabel">{{ label }}</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent :align="align" class="min-w-52">
            <template v-for="item in items" :key="item.label">
                <DropdownMenuSeparator v-if="item.separated" />
                <DropdownMenuItem
                    v-if="item.href && item.external"
                    as-child
                    :disabled="item.disabled"
                >
                    <a :href="item.href" class="cursor-pointer">
                        <component
                            :is="item.icon"
                            v-if="item.icon"
                            class="size-4"
                        />
                        {{ item.label }}
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-else-if="item.href"
                    as-child
                    :disabled="item.disabled"
                >
                    <Link :href="item.href" class="cursor-pointer">
                        <component
                            :is="item.icon"
                            v-if="item.icon"
                            class="size-4"
                        />
                        {{ item.label }}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-else
                    :disabled="item.disabled"
                    :class="
                        item.destructive
                            ? 'text-vermilion focus:text-vermilion'
                            : ''
                    "
                    @select="item.onSelect?.()"
                >
                    <component
                        :is="item.icon"
                        v-if="item.icon"
                        class="size-4"
                    />
                    {{ item.label }}
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
