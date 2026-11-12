import { ref, watch } from 'vue';

export type TableDensity = 'comfortable' | 'compact';

const STORAGE_KEY = 'admin.table.density';

const read = (): TableDensity => {
    try {
        return localStorage.getItem(STORAGE_KEY) === 'compact'
            ? 'compact'
            : 'comfortable';
    } catch {
        return 'comfortable';
    }
};

/** Row density shared by every admin table, remembered per browser. */
export const tableDensity = ref<TableDensity>(
    typeof window === 'undefined' ? 'comfortable' : read(),
);

watch(tableDensity, (value) => {
    try {
        localStorage.setItem(STORAGE_KEY, value);
    } catch {
        // Storage can be unavailable (private mode); density then lasts for the visit.
    }
});
