<script setup lang="ts">
import {
    BookOpen,
    CalendarDays,
    EyeOff,
    FileText,
    LayoutTemplate,
    Landmark,
    MapPin,
    ShieldCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import { renderMarkdown } from './markdown';
import type {
    BodyBlock,
    CancellationTier,
    Occurrence,
    Option,
    ReferenceRef,
    ReviewableType,
    SourceRef,
} from '@/types/admin-editorial';

const props = withDefaults(
    defineProps<{
        type: ReviewableType;
        values: Record<string, any>;
        locale?: string;
        cities?: Option<number>[];
        categories?: Option<number>[];
        occurrences?: Occurrence[] | null;
        compact?: boolean;
    }>(),
    {
        locale: 'en',
        cities: () => [],
        categories: () => [],
        occurrences: null,
        compact: false,
    },
);

const title = computed(
    () => props.values.name ?? props.values.title ?? 'Untitled',
);
const city = computed(
    () =>
        props.cities.find((c) => c.value === Number(props.values.city_id))
            ?.label,
);
const category = computed(
    () =>
        props.categories.find(
            (c) => c.value === Number(props.values.library_category_id),
        )?.label,
);
const blocks = computed<BodyBlock[]>(() =>
    Array.isArray(props.values.body) ? props.values.body : [],
);
const sources = computed<SourceRef[]>(() => props.values.sources ?? []);
const references = computed<ReferenceRef[]>(
    () => props.values.references ?? [],
);
const tiers = computed<CancellationTier[]>(() =>
    [...(props.values.rules?.tiers ?? [])].sort(
        (a, b) => b.hours_before - a.hours_before,
    ),
);
const lang = computed(() => (props.locale === 'te' ? 'te' : 'en'));
const imageSrc = computed(() => {
    const path: unknown =
        props.values.image_path ?? props.values.settings?.image;

    if (typeof path !== 'string' || !path) {
        return null;
    }

    return path.startsWith('http') ? path : `/${path.replace(/^\/+/, '')}`;
});
const eyebrow = computed(() => {
    switch (props.type) {
        case 'temple':
            return props.values.deity;
        case 'article':
            return category.value ?? 'Dharma library';
        case 'festival':
            return 'Festival';
        case 'help':
            return 'Help';
        case 'page':
            return 'Page';
        case 'placement':
            return (
                props.values.eyebrow ??
                props.values.settings?.eyebrow ??
                'Homepage section'
            );
        default:
            return 'Policy';
    }
});
const placementWords = computed<string[]>(() =>
    Array.isArray(props.values.settings?.words)
        ? props.values.settings.words
        : [],
);
const placementItems = computed<(string | number)[]>(() =>
    Array.isArray(props.values.items) ? props.values.items : [],
);
</script>

<template>
    <article
        class="overflow-hidden rounded-2xl border border-border bg-background"
        :lang="lang"
        aria-label="Preview"
    >
        <div
            class="flex items-center justify-between gap-2 border-b border-dashed border-gold/40 bg-gold/10 px-4 py-2 text-xs font-semibold tracking-wide text-gold uppercase"
        >
            <span class="inline-flex items-center gap-1.5"
                ><EyeOff class="size-3.5" aria-hidden="true" /> Preview —
                noindex</span
            >
            <span class="font-normal normal-case"
                >{{ locale === 'te' ? 'Telugu' : 'English' }} · not public</span
            >
        </div>

        <img
            v-if="imageSrc"
            :src="imageSrc"
            alt=""
            class="aspect-[3/1] w-full object-cover"
        />
        <div
            class="relative px-5 pt-6 pb-5 bg-aurora"
            :class="compact ? '' : 'sm:px-8 sm:pt-10'"
        >
            <p
                class="mb-2 inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.18em] text-gold uppercase"
            >
                <Landmark
                    v-if="type === 'temple'"
                    class="size-3.5"
                    aria-hidden="true"
                />
                <CalendarDays
                    v-else-if="type === 'festival'"
                    class="size-3.5"
                    aria-hidden="true"
                />
                <BookOpen
                    v-else-if="type === 'article'"
                    class="size-3.5"
                    aria-hidden="true"
                />
                <FileText
                    v-else-if="type === 'page'"
                    class="size-3.5"
                    aria-hidden="true"
                />
                <LayoutTemplate
                    v-else-if="type === 'placement'"
                    class="size-3.5"
                    aria-hidden="true"
                />
                <ShieldCheck v-else class="size-3.5" aria-hidden="true" />
                {{ eyebrow }}
            </p>
            <h2
                class="text-2xl leading-tight font-bold tracking-tight sm:text-3xl"
            >
                {{ title }}
            </h2>
            <p
                v-if="values.local_name"
                class="mt-1 text-sm text-muted-foreground"
            >
                {{ values.local_name }}
            </p>
            <p
                v-if="values.summary || values.subtitle"
                class="mt-3 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                {{ values.summary ?? values.subtitle }}
            </p>
            <div
                class="mt-3 flex flex-wrap gap-2 text-xs text-muted-foreground"
            >
                <span
                    v-if="city"
                    class="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1"
                    ><MapPin class="size-3" aria-hidden="true" />{{
                        city
                    }}</span
                >
                <span
                    v-if="values.tradition"
                    class="rounded-full bg-muted px-2.5 py-1"
                    >{{ values.tradition }}</span
                >
                <span
                    v-if="values.reading_minutes"
                    class="rounded-full bg-muted px-2.5 py-1"
                    >{{ values.reading_minutes }} min read</span
                >
                <span
                    v-if="values.content_nature"
                    class="rounded-full bg-muted px-2.5 py-1 capitalize"
                    >{{ values.content_nature }}</span
                >
                <span
                    v-for="tag in values.tags ?? []"
                    :key="tag"
                    class="rounded-full bg-primary/10 px-2.5 py-1 text-info"
                    >#{{ tag }}</span
                >
            </div>
        </div>

        <div
            class="prose-preview flex flex-col gap-5 px-5 pb-6 text-sm leading-relaxed"
            :class="compact ? '' : 'sm:px-8'"
        >
            <template v-if="type === 'temple'">
                <section v-if="values.introduction">
                    <p class="whitespace-pre-line">{{ values.introduction }}</p>
                </section>
                <section v-if="values.opening_notes">
                    <h3>Visiting</h3>
                    <p class="whitespace-pre-line">
                        {{ values.opening_notes }}
                    </p>
                </section>
                <section v-if="values.etiquette">
                    <h3>Etiquette</h3>
                    <p class="whitespace-pre-line">{{ values.etiquette }}</p>
                </section>
                <section v-if="values.accessibility_info">
                    <h3>Accessibility</h3>
                    <p class="whitespace-pre-line">
                        {{ values.accessibility_info }}
                    </p>
                </section>
                <section
                    v-if="
                        values.address ||
                        values.contact_phone ||
                        values.official_url
                    "
                    class="rounded-xl border border-border p-3 text-xs"
                >
                    <p v-if="values.address">{{ values.address }}</p>
                    <p v-if="values.contact_phone">
                        {{ values.contact_phone }}
                    </p>
                    <p v-if="values.official_url">
                        {{ values.official_url }} ·
                        {{
                            values.official_url_verified
                                ? 'verified official site'
                                : 'unverified — will not be shown as official'
                        }}
                    </p>
                </section>
                <p
                    class="rounded-xl bg-muted/50 p-3 text-xs text-muted-foreground"
                >
                    Informational listing. Temple Astro is not affiliated with
                    this temple and does not sell temple services.
                </p>
            </template>

            <template v-else-if="type === 'festival'">
                <section v-if="values.significance">
                    <h3>Significance</h3>
                    <p class="whitespace-pre-line">{{ values.significance }}</p>
                </section>
                <section v-if="(values.observances ?? []).length">
                    <h3>Customary observances</h3>
                    <ul>
                        <li v-for="o in values.observances" :key="o">
                            {{ o }}
                        </li>
                    </ul>
                </section>
                <section v-if="occurrences?.length">
                    <h3>Dates</h3>
                    <ul>
                        <li
                            v-for="o in occurrences.filter(
                                (x) => x.status === 'published',
                            )"
                            :key="o.id"
                        >
                            {{ o.year }} · {{ o.region
                            }}<span v-if="o.convention">
                                ({{ o.convention }})</span
                            >: {{ o.starts_on
                            }}<span v-if="o.ends_on"> – {{ o.ends_on }}</span>
                        </li>
                    </ul>
                </section>
            </template>

            <template v-else-if="type === 'article'">
                <template v-for="(block, i) in blocks" :key="i">
                    <h3
                        v-if="block.type === 'heading'"
                        :class="block.level === 3 ? 'text-base' : ''"
                    >
                        {{ block.text }}
                    </h3>
                    <p
                        v-else-if="block.type === 'paragraph'"
                        class="whitespace-pre-line"
                    >
                        {{ block.text }}
                    </p>
                    <figure
                        v-else-if="block.type === 'verse'"
                        class="rounded-2xl border border-gold/30 bg-gold/5 p-4"
                    >
                        <p
                            class="text-lg leading-loose whitespace-pre-line"
                            :lang="block.script_lang"
                        >
                            {{ block.original }}
                        </p>
                        <p
                            v-if="block.transliteration"
                            class="mt-2 whitespace-pre-line text-muted-foreground italic"
                            lang="sa-Latn"
                        >
                            {{ block.transliteration }}
                        </p>
                        <figcaption
                            v-if="block.meaning"
                            class="mt-2 border-t border-gold/20 pt-2 whitespace-pre-line"
                        >
                            <span
                                class="text-xs font-semibold text-gold uppercase"
                                >Meaning · </span
                            >{{ block.meaning }}
                        </figcaption>
                    </figure>
                    <ul v-else-if="block.type === 'list'">
                        <li
                            v-for="(item, j) in (block.items ?? []).filter(
                                Boolean,
                            )"
                            :key="j"
                        >
                            {{ item }}
                        </li>
                    </ul>
                    <blockquote
                        v-else-if="block.type === 'quote'"
                        class="border-l-4 border-primary/50 pl-4 italic"
                    >
                        {{ block.text }}
                        <footer
                            v-if="block.cite"
                            class="mt-1 text-xs text-muted-foreground not-italic"
                        >
                            — {{ block.cite }}
                        </footer>
                    </blockquote>
                    <aside
                        v-else-if="block.type === 'note'"
                        class="rounded-xl bg-primary/8 p-3 ring-1 ring-primary/20"
                    >
                        {{ block.text }}
                    </aside>
                </template>
                <p v-if="!blocks.length" class="text-muted-foreground italic">
                    No body blocks yet.
                </p>
                <section
                    v-if="values.rights?.holder || values.rights?.attribution"
                    class="rounded-xl bg-muted/50 p-3 text-xs text-muted-foreground"
                >
                    {{
                        values.rights?.attribution ||
                        `© ${values.rights?.holder}`
                    }}<span v-if="values.rights?.license">
                        · {{ values.rights.license }}</span
                    >
                </section>
            </template>

            <template v-else-if="type === 'placement'">
                <section v-if="placementWords.length">
                    <h3>Rotating words</h3>
                    <ul>
                        <li v-for="word in placementWords" :key="word">
                            {{ word }}
                        </li>
                    </ul>
                </section>
                <p
                    v-if="placementItems.length"
                    class="rounded-xl bg-muted/50 p-3 text-xs text-muted-foreground"
                >
                    {{ placementItems.length }} featured item{{
                        placementItems.length === 1 ? '' : 's'
                    }}
                    in this order: {{ placementItems.join(', ') }}
                </p>
                <p
                    v-if="!placementWords.length && !placementItems.length"
                    class="text-muted-foreground italic"
                >
                    Headline and copy only. The live homepage fills the section
                    from published content.
                </p>
            </template>

            <template v-else>
                <div class="md-preview" v-html="renderMarkdown(values.body)" />
                <section
                    v-if="type === 'policy' && tiers.length"
                    class="rounded-xl border border-border p-3"
                >
                    <h3>Refund tiers</h3>
                    <ul>
                        <li v-for="tier in tiers" :key="tier.hours_before">
                            {{ tier.hours_before }}+ hours before:
                            {{ tier.refund_percent }}% refund
                        </li>
                        <li>Later: no refund</li>
                    </ul>
                </section>
            </template>

            <section
                v-if="sources.length"
                class="border-t border-border pt-4 text-xs text-muted-foreground"
            >
                <h3 class="!text-xs !tracking-wide uppercase">Sources</h3>
                <ul>
                    <li v-for="(s, i) in sources" :key="i">
                        {{ s.label
                        }}<span v-if="s.checked_at">
                            · checked {{ s.checked_at }}</span
                        >
                    </li>
                </ul>
            </section>
            <section
                v-if="references.length"
                class="border-t border-border pt-4 text-xs text-muted-foreground"
            >
                <h3 class="!text-xs !tracking-wide uppercase">References</h3>
                <ol>
                    <li v-for="(r, i) in references" :key="i">
                        {{ r.label }}<span v-if="r.note"> — {{ r.note }}</span>
                    </li>
                </ol>
            </section>
        </div>
    </article>
</template>

<style scoped>
.prose-preview :deep(h3),
.md-preview :deep(h2),
.md-preview :deep(h3),
.md-preview :deep(h4) {
    margin-bottom: 0.4rem;
    font-size: 1.05rem;
    font-weight: 700;
}
.prose-preview :deep(ul),
.md-preview :deep(ul) {
    list-style: disc;
    padding-left: 1.25rem;
}
.prose-preview :deep(ol),
.md-preview :deep(ol) {
    list-style: decimal;
    padding-left: 1.25rem;
}
.md-preview :deep(p) {
    margin-bottom: 0.75rem;
}
</style>
