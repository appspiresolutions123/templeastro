<script setup lang="ts">
import { Info, Quote } from '@lucide/vue';
import { useTrans } from '@/composables/useTrans';
import type { ArticleBlock } from '@/types/public';

/**
 * Structured library blocks. Verses keep original script, transliteration and meaning distinct,
 * each with its own language tag (REQ L02, N03).
 */
defineProps<{ blocks: ArticleBlock[]; lang: string }>();

const { t } = useTrans();

const scriptLang = (tag: string) => tag || 'sa';
</script>

<template>
    <div class="grid gap-5" :lang="lang">
        <template v-for="(block, index) in blocks" :key="index">
            <h2
                v-if="block.type === 'heading'"
                :id="block.id"
                class="mt-4 scroll-mt-28 text-[1.35em] leading-snug font-bold text-foreground"
            >
                {{ block.text }}
            </h2>

            <p
                v-else-if="block.type === 'paragraph'"
                class="leading-[1.8] text-foreground/85"
            >
                {{ block.text }}
            </p>

            <component
                :is="block.ordered ? 'ol' : 'ul'"
                v-else-if="block.type === 'list'"
                class="grid gap-2 pl-6 leading-relaxed text-foreground/85"
                :class="
                    block.ordered
                        ? 'list-decimal'
                        : 'list-disc marker:text-gold'
                "
            >
                <li v-for="(item, i) in block.items" :key="i">{{ item }}</li>
            </component>

            <figure
                v-else-if="block.type === 'quote'"
                class="rounded-2xl border-l-4 border-gold bg-gold/6 px-5 py-4"
            >
                <Quote class="size-5 text-gold" aria-hidden="true" />
                <blockquote class="mt-2 text-[1.1em] font-medium">
                    {{ block.text }}
                </blockquote>
                <figcaption
                    v-if="block.cite"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    — {{ block.cite }}
                </figcaption>
            </figure>

            <aside
                v-else-if="block.type === 'note'"
                class="flex gap-3 rounded-2xl border border-info/30 bg-info/6 p-4 text-[0.95em] text-muted-foreground"
                role="note"
            >
                <Info
                    class="mt-0.5 size-5 shrink-0 text-info"
                    aria-hidden="true"
                />
                <p>{{ block.text }}</p>
            </aside>

            <figure
                v-else-if="block.type === 'verse'"
                class="overflow-hidden rounded-3xl border border-border bg-card"
            >
                <div
                    class="relative bg-gradient-to-br from-gold/12 via-vermilion/6 to-primary/10 px-5 py-6 sm:px-8"
                >
                    <p
                        class="text-[11px] font-semibold tracking-[0.2em] text-gold uppercase"
                    >
                        {{ t('Original') }}
                    </p>
                    <p
                        :lang="scriptLang(block.script_lang)"
                        class="mt-3 text-[1.35em] leading-[1.9] font-medium whitespace-pre-line"
                    >
                        {{ block.original }}
                    </p>
                </div>
                <div class="grid gap-5 px-5 py-5 sm:px-8">
                    <div>
                        <p
                            class="text-[11px] font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            {{ t('Transliteration (IAST)') }}
                        </p>
                        <p
                            lang="sa-Latn"
                            class="mt-2 leading-relaxed whitespace-pre-line italic"
                        >
                            {{ block.transliteration }}
                        </p>
                    </div>
                    <div>
                        <p
                            class="text-[11px] font-semibold tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            {{ t('Meaning') }}
                        </p>
                        <p
                            lang="en"
                            class="mt-2 leading-relaxed text-foreground/85"
                        >
                            {{ block.meaning }}
                        </p>
                    </div>
                </div>
            </figure>
        </template>
    </div>
</template>
