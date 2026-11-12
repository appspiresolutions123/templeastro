/**
 * Licensed stock photography (Unsplash licence, see public/images/stock/CREDITS.md)
 * mapped to content by slug/keyword. Photos illustrate the kind of service or
 * occasion; they never depict a specific listed temple or provider.
 */
const base = '/images/stock';

export const stock = {
    heroDiyas: `${base}/hero-diyas.webp`,
    diyaTray: `${base}/diya-tray.webp`,
    diyasRow: `${base}/diyas-row.webp`,
    gopuram: `${base}/temple-gopuram.webp`,
    gopuram2: `${base}/temple-gopuram-2.webp`,
    templeTowers: `${base}/temple-towers.webp`,
    templeBell: `${base}/temple-bell.webp`,
    ganesha: `${base}/ganesha.webp`,
    deviIdol: `${base}/devi-idol.webp`,
    havan: `${base}/havan-fire.webp`,
    fireRitual: `${base}/fire-ritual.webp`,
    aarti: `${base}/aarti.webp`,
    flame: `${base}/sacred-flame.webp`,
    thali: `${base}/pooja-thali.webp`,
    lightingDiya: `${base}/lighting-diya.webp`,
    zodiac: `${base}/zodiac-chart.webp`,
    nightSky: `${base}/night-sky.webp`,
    moonPhases: `${base}/moon-phases.webp`,
    livingRoom: `${base}/living-room.webp`,
    floorPlan: `${base}/floor-plan.webp`,
    newHouse: `${base}/new-house.webp`,
    rangoli: `${base}/rangoli-om.webp`,
    lakshmiDiyas: `${base}/lakshmi-diyas.webp`,
    festivalWomen: `${base}/festival-women.webp`,
    marigold: `${base}/marigold.webp`,
    family: `${base}/family.webp`,
} as const;

/**
 * Bundled silent video loops (Pixabay Content License, see public/videos/CREDITS.md), each with a
 * WebP poster of the same name. Used as fallbacks and for the fixed "Sacred moments" tiles.
 */
const clip = (name: string) => ({
    src: `/videos/${name}.mp4`,
    poster: `/videos/${name}.webp`,
});

export const videos = {
    hero: clip('hero'),
    aarti: clip('aarti'),
    torchAarti: clip('torch-aarti'),
    brassLamp: clip('brass-lamp'),
    ghats: clip('ghats'),
    diyaMandala: clip('diya-mandala'),
    templeDrone: clip('temple-drone'),
    haridwar: clip('haridwar'),
    stars: clip('stars'),
} as const;

export type VideoSource = { src: string | null; poster: string | null };

/**
 * A managed section's background video. Without CMS content the bundled default is used; with
 * content, `video: null` means the editor chose "None" and only the photo is shown.
 */
export const sectionVideo = (
    content:
        | { video: string | null; poster: string | null; image: string | null }
        | null
        | undefined,
    fallback: { src: string; poster: string },
): VideoSource =>
    content
        ? { src: content.video, poster: content.poster ?? content.image }
        : { src: fallback.src, poster: fallback.poster };

const serviceRules: [RegExp, string][] = [
    [/ganapathi|ganesh|vinayaka/, stock.ganesha],
    [/satyanarayana|vratham|vratam/, stock.thali],
    [/navagraha|homam|havan/, stock.havan],
    [/rudra|abhishek|shiva/, stock.flame],
    [/lakshmi|kubera/, stock.lakshmiDiyas],
    [/gruhapravesam|griha|house/, stock.livingRoom],
    [/annaprasana|namakaranam|naming/, stock.lightingDiya],
    [/vahana|vehicle/, stock.diyasRow],
    [/birth-chart|kundli|chart/, stock.zodiac],
    [/career|education/, stock.nightSky],
    [/marriage|compatibility/, stock.festivalWomen],
    [/muhurtham/, stock.moonPhases],
    [/plot|construction/, stock.newHouse],
    [/commercial|office|shop/, stock.newHouse],
    [/residential|vastu/, stock.floorPlan],
];

export const serviceImage = (slug: string, domain?: string) =>
    serviceRules.find(([pattern]) => pattern.test(slug))?.[1] ??
    (domain === 'astrology'
        ? stock.nightSky
        : domain === 'vastu'
          ? stock.floorPlan
          : stock.aarti);

const festivalRules: [RegExp, string][] = [
    [/deepavali|diwali|naraka/, stock.diyaTray],
    [/karthika|deepam|purnima/, stock.diyasRow],
    [/sankranti|pongal|bhogi/, stock.marigold],
    [/vinayaka|ganesh/, stock.ganesha],
    [/navaratri|dussehra|vijaya|durga|bathukamma|bonalu/, stock.deviIdol],
    [/varalakshmi|lakshmi/, stock.lakshmiDiyas],
    [/ugadi|new-year/, stock.rangoli],
    [/shivaratri|shiva/, stock.flame],
    [/rama|hanuman|krishna|janmashtami/, stock.aarti],
    [/ekadashi|vaikuntha/, stock.templeTowers],
];

export const festivalImage = (slug: string) =>
    festivalRules.find(([pattern]) => pattern.test(slug))?.[1] ??
    stock.festivalWomen;
