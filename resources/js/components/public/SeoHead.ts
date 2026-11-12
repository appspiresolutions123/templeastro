import { Head } from '@inertiajs/vue3';
import { defineComponent, h } from 'vue';
import type { PropType } from 'vue';
import type { SeoMeta } from '@/types/public';

/**
 * Renders title, description, canonical, hreflang alternates, Open Graph/Twitter tags,
 * robots and JSON-LD for a public page (REQ N06–N08). JSON-LD is pre-escaped server-side.
 */
export default defineComponent({
    name: 'SeoHead',
    props: {
        seo: { type: Object as PropType<SeoMeta>, required: true },
    },
    setup(props) {
        return () => {
            const seo = props.seo;
            const tags = [
                h('meta', {
                    'head-key': 'description',
                    name: 'description',
                    content: seo.description,
                }),
                h('link', {
                    'head-key': 'canonical',
                    rel: 'canonical',
                    href: seo.canonical,
                }),
                ...seo.alternates.map((alternate) =>
                    h('link', {
                        'head-key': `alternate-${alternate.locale}`,
                        rel: 'alternate',
                        hreflang: alternate.locale,
                        href: alternate.href,
                    }),
                ),
                h('meta', {
                    'head-key': 'og:title',
                    property: 'og:title',
                    content: seo.title,
                }),
                h('meta', {
                    'head-key': 'og:description',
                    property: 'og:description',
                    content: seo.description,
                }),
                h('meta', {
                    'head-key': 'og:type',
                    property: 'og:type',
                    content: seo.type,
                }),
                h('meta', {
                    'head-key': 'og:url',
                    property: 'og:url',
                    content: seo.canonical,
                }),
                h('meta', {
                    'head-key': 'og:site_name',
                    property: 'og:site_name',
                    content: seo.site_name,
                }),
                h('meta', {
                    'head-key': 'og:locale',
                    property: 'og:locale',
                    content: seo.locale,
                }),
                h('meta', {
                    'head-key': 'twitter:card',
                    name: 'twitter:card',
                    content: seo.image ? 'summary_large_image' : 'summary',
                }),
                h('meta', {
                    'head-key': 'twitter:title',
                    name: 'twitter:title',
                    content: seo.title,
                }),
                h('meta', {
                    'head-key': 'twitter:description',
                    name: 'twitter:description',
                    content: seo.description,
                }),
                ...(seo.image
                    ? [
                          h('meta', {
                              'head-key': 'og:image',
                              property: 'og:image',
                              content: seo.image,
                          }),
                      ]
                    : []),
                ...(seo.noindex
                    ? [
                          h('meta', {
                              'head-key': 'robots',
                              name: 'robots',
                              content: 'noindex, follow',
                          }),
                      ]
                    : []),
                ...seo.json_ld.map((json, index) =>
                    h(
                        'script',
                        {
                            'head-key': `ld-${index}`,
                            type: 'application/ld+json',
                        },
                        json,
                    ),
                ),
            ];

            return h(Head, { title: seo.title }, () => tags);
        };
    },
});
