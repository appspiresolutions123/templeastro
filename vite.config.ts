import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import type { Plugin } from 'vite';
import { loadEnv } from 'vite';
import { defineConfig, lazyPlugins } from 'vite-plus';

const isProductionBuild = process.argv.includes('build');
const appFolder = isProductionBuild
    ? (
          process.env.APP_FOLDER ??
          loadEnv('production', process.cwd(), '').APP_FOLDER ??
          ''
      )
          .trim()
          .replace(/^\/*/, '/')
          .replace(/\/+$/, '')
    : '';

function quotePath(path: string): string {
    return `'${path.replaceAll('\\', '\\\\').replaceAll("'", "\\'")}'`;
}

function prefixRootRelativeUrls(): Plugin {
    const generatedFile = /resources[\\/]js[\\/](routes|actions)[\\/]/;
    const rootRelativeAttribute =
        /(^|\s)(href|src|action|formaction|poster)="(\/[^"]*)"/g;
    const rootRelativeProperty =
        /\b(href|url|action|src|poster|image|video|thumbnail|cover):\s*(['"])(\/[^'"]*)\2/g;
    const rootRelativeTemplateProperty =
        /\b(href|url|action|src|poster|image|video|thumbnail|cover):\s*(`\/[^`]*`)/g;
    const rootRelativeCall =
        /\b(fetch|[\w$]+\.(?:get|post|put|patch|delete|visit)|(?:window\.)?location\.(?:assign|replace))\(\s*(['"])(\/[^'"]*)\2/g;
    const rootRelativeTemplateCall =
        /\b(fetch|[\w$]+\.(?:get|post|put|patch|delete|visit)|(?:window\.)?location\.(?:assign|replace))\(\s*(`\/[^`]*`)/g;
    const locationHref =
        /(\b(?:window\.)?location\.href\s*=\s*)(['"])(\/[^'"]*)\2/g;

    return {
        name: 'prefix-root-relative-urls',
        enforce: 'pre',
        transform(code, id) {
            if (
                !/resources[\\/]js[\\/]/.test(id) ||
                id.includes('?vue&type=')
            ) {
                return null;
            }

            const isVueFile = id.endsWith('.vue');
            let transformed = code;

            if (isVueFile) {
                transformed = transformed.replace(
                    rootRelativeAttribute,
                    (
                        _match,
                        whitespace: string,
                        attribute: string,
                        url: string,
                    ) =>
                        `${whitespace}:${attribute}="__withBasePath(${quotePath(url)})"`,
                );
            }

            if (!generatedFile.test(id)) {
                transformed = transformed
                    .replace(
                        rootRelativeProperty,
                        (
                            _match,
                            property: string,
                            _quote: string,
                            url: string,
                        ) => `${property}: __withBasePath(${quotePath(url)})`,
                    )
                    .replace(
                        rootRelativeTemplateProperty,
                        (_match, property: string, url: string) =>
                            `${property}: __withBasePath(${url})`,
                    )
                    .replace(
                        rootRelativeCall,
                        (
                            _match,
                            invocation: string,
                            _quote: string,
                            url: string,
                        ) => `${invocation}(__withBasePath(${quotePath(url)})`,
                    )
                    .replace(
                        rootRelativeTemplateCall,
                        (_match, invocation: string, url: string) =>
                            `${invocation}(__withBasePath(${url})`,
                    )
                    .replace(
                        locationHref,
                        (
                            _match,
                            assignment: string,
                            _quote: string,
                            url: string,
                        ) => `${assignment}__withBasePath(${quotePath(url)})`,
                    );
            } else {
                transformed = transformed
                    .replace(
                        rootRelativeProperty,
                        (
                            _match,
                            property: string,
                            _quote: string,
                            url: string,
                        ) => `${property}: __withBasePath(${quotePath(url)})`,
                    )
                    .replace(
                        rootRelativeTemplateProperty,
                        (_match, property: string, url: string) =>
                            `${property}: __withBasePath(${url})`,
                    );
            }

            if (transformed === code) {
                return null;
            }

            const importStatement =
                "import { withBasePath as __withBasePath } from '@/lib/basePath';\n";

            if (isVueFile) {
                const scriptSetup = /<script setup\b[^>]*>/;
                const scriptMatch = transformed.match(scriptSetup);

                if (scriptMatch?.index !== undefined) {
                    const insertAt = scriptMatch.index + scriptMatch[0].length;

                    transformed =
                        transformed.slice(0, insertAt) +
                        `\n${importStatement}` +
                        transformed.slice(insertAt);
                } else {
                    transformed = `<script setup lang="ts">\n${importStatement}</script>\n${transformed}`;
                }
            } else {
                transformed = importStatement + transformed;
            }

            return { code: transformed, map: null };
        },
    };
}

export default defineConfig({
    ...(appFolder !== '' ? { base: `${appFolder}/build/` } : {}),
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Poppins', {
                    weights: [300, 400, 500, 600, 700, 800],
                }),
                bunny('Noto Sans Telugu', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
        prefixRootRelativeUrls(),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
