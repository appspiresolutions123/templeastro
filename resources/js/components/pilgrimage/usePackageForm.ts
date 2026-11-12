import { useForm } from '@inertiajs/vue3';
import type { PackageFormValues } from '@/types/pilgrimage';

/**
 * Package form state shared by the operator portal and the admin pages.
 */
export function usePackageForm(pkg: PackageFormValues | null) {
    return useForm({
        title: pkg?.title ?? '',
        summary: pkg?.summary ?? '',
        description: pkg?.description ?? '',
        temple_ids: [...(pkg?.temple_ids ?? [])] as number[],
        departure_city_ids: [...(pkg?.departure_city_ids ?? [])] as number[],
        duration_days: pkg?.duration_days ?? 3,
        duration_nights: pkg?.duration_nights ?? 2,
        itinerary: (pkg?.itinerary.length
            ? pkg.itinerary.map((day) => ({ ...day }))
            : [
                  { title: '', details: '', te_title: '', te_details: '' },
              ]) as PackageFormValues['itinerary'],
        inclusions: [...(pkg?.inclusions ?? [])],
        exclusions: [...(pkg?.exclusions ?? ['Darshan and seva tickets'])],
        transport_mode: pkg?.transport_mode ?? 'bus',
        stay_category: pkg?.stay_category ?? 'standard',
        group_size_min: (pkg?.group_size_min ?? '') as number | string,
        group_size_max: (pkg?.group_size_max ?? '') as number | string,
        elderly_friendly: pkg?.elderly_friendly ?? false,
        accessibility_notes: pkg?.accessibility_notes ?? '',
        cover_image_path: pkg?.cover_image_path ?? null,
        price_adult_rupees: (pkg?.price_adult_rupees ?? '') as number | string,
        price_child_rupees: (pkg?.price_child_rupees ?? '') as number | string,
        cancellation_terms: pkg?.cancellation_terms ?? '',
        te_title: pkg?.te.title ?? '',
        te_summary: pkg?.te.summary ?? '',
        te_description: pkg?.te.description ?? '',
        te_cancellation_terms: pkg?.te.cancellation_terms ?? '',
        te_accessibility_notes: pkg?.te.accessibility_notes ?? '',
    });
}

export type PackageForm = ReturnType<typeof usePackageForm>;
