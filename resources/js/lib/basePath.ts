const buildBasePath = import.meta.env.BASE_URL.replace(
    /\/build\/$/,
    '',
).replace(/\/+$/, '');

export function basePath(): string {
    if (typeof document === 'undefined') {
        return buildBasePath;
    }

    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="app-base-path"]')
            ?.content.replace(/\/+$/, '') ?? buildBasePath
    );
}

export function withBasePath(path: string): string {
    const base = basePath();

    if (
        base === '' ||
        !path.startsWith('/') ||
        path.startsWith('//') ||
        path === base ||
        path.startsWith(`${base}/`)
    ) {
        return path;
    }

    return path === '/' ? base : `${base}${path}`;
}
