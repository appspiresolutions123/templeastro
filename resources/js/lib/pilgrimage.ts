import { stock } from '@/lib/imagery';

/**
 * Stock photo for a pilgrimage package without its own cover image. Photos illustrate the kind
 * of trip; they never depict the specific temple or operator.
 */
const rules: [RegExp, string][] = [
    [/kashi|varanasi|prayag|ganga/, stock.diyasRow],
    [/arunachal|girivalam|tiruvannamalai/, stock.gopuram],
    [/srisailam|mahanandi|mallikarjuna/, stock.gopuram2],
    [/tirumala|tirupati|balaji/, stock.templeTowers],
];

export const pilgrimageImage = (slug: string, imageUrl?: string | null) =>
    imageUrl ??
    rules.find(([pattern]) => pattern.test(slug))?.[1] ??
    stock.templeBell;
