import type { Option } from '@/types/admin';

/** Projection from App\Http\Controllers\Admin\Operations\CategoryController::serviceGroups(). */
export type ServiceCategoryRow = {
    id: number;
    domain: 'pooja' | 'astrology' | 'vastu';
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
    sort: number;
    name_te: string | null;
    description_te: string | null;
    services_count: number;
    published_services_count: number;
    updated_at: string | null;
};

export type ServiceCategoryGroup = {
    domain: ServiceCategoryRow['domain'];
    label: string;
    categories: ServiceCategoryRow[];
};

/** Projection from App\Http\Controllers\Admin\Operations\CategoryController::libraryRows(). */
export type LibraryCategoryRow = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
    accent: string | null;
    sort: number;
    name_te: string | null;
    description_te: string | null;
    articles_count: number;
    published_articles_count: number;
    updated_at: string | null;
};

export type CategoryTab = {
    key: 'services' | 'library';
    label: string;
    count: number;
};

export type CategoryPageProps = {
    tab: CategoryTab['key'];
    tabs: CategoryTab[];
    serviceGroups: ServiceCategoryGroup[];
    libraryCategories: LibraryCategoryRow[];
    canManageServices: boolean;
    canManageLibrary: boolean;
    icons: Option[];
    domains: Option[];
};
