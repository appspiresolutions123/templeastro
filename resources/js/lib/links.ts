import type { ProviderCard, ServiceCard, ServiceDomain } from '@/types/domain';
import { basePath, withBasePath } from '@/lib/basePath';

/**
 * Locale-prefixed URL helpers for the public shell and shared cards.
 * Paths follow the PRD route table (section 03).
 */
export const localePath = (locale: string, path = '') =>
    withBasePath(
        `/${locale}${path ? (path.startsWith('/') ? path : `/${path}`) : ''}`,
    );

export const domainPath: Record<ServiceDomain, string> = {
    pooja: withBasePath('/poojas'),
    astrology: withBasePath('/astrology'),
    vastu: withBasePath('/vastu'),
};

export const serviceUrl = (
    locale: string,
    service: Pick<ServiceCard, 'domain' | 'slug'>,
) =>
    localePath(
        locale,
        service.domain === 'pooja'
            ? `/poojas/${service.slug}`
            : `/${service.domain}/services/${service.slug}`,
    );

export const providerUrl = (
    locale: string,
    provider: Pick<ProviderCard, 'type' | 'slug'>,
) =>
    localePath(
        locale,
        provider.type === 'priest'
            ? `/priests/${provider.slug}`
            : provider.type === 'astrologer'
              ? `/astrology/experts/${provider.slug}`
              : provider.type === 'tour_operator'
                ? `/pilgrimages?operator=${provider.slug}`
                : `/vastu/experts/${provider.slug}`,
    );

export const bookUrl = (locale: string, serviceId: number, query = '') =>
    localePath(locale, `/book/${serviceId}/details${query}`);

/** Switch the locale segment of the current path, keeping the rest. */
export const switchLocalePath = (currentPath: string, nextLocale: string) => {
    const base = basePath();
    const appPath =
        currentPath.startsWith(base) &&
        (currentPath.length === base.length || currentPath[base.length] === '/')
            ? currentPath.slice(base.length) || '/'
            : currentPath;
    const parts = appPath.split('/');

    if (parts.length > 1 && /^(en|te)$/.test(parts[1])) {
        parts[1] = nextLocale;

        return withBasePath(parts.join('/') || `/${nextLocale}`);
    }

    return withBasePath(`/${nextLocale}`);
};
