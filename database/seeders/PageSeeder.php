<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Page;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Editorial static pages (About, Accessibility) carried over from the original hand-built pages.
 */
class PageSeeder extends Seeder
{
    /**
     * Seed published pages.
     */
    public function run(): void
    {
        foreach ($this->pages() as $sort => $page) {
            Page::updateOrCreate(['slug' => $page['slug']], [
                ...$page,
                'status' => 'published',
                'published_at' => now()->subDays(12),
                'reviewed_at' => Carbon::parse('2026-10-24'),
                'sort' => $sort,
            ]);
        }
    }

    /**
     * @return list<array{slug: string, title: string, summary: string, seo_description: string, image_path: string|null, body: string, translations: array<string, array<string, mixed>>}>
     */
    private function pages(): array
    {
        $email = (string) config('temple.support.email');
        $zones = City::query()->serviceZones()->orderBy('sort')->get();
        $zoneLine = $zones->isNotEmpty() ? "\n\nCurrent service zones: ".$zones->pluck('name')->implode(', ').'.' : '';
        $teZoneLine = $zones->isNotEmpty() ? "\n\nప్రస్తుత సేవా ప్రాంతాలు: ".$zones->map(fn (City $city): string => (string) $city->translated('name', 'te'))->implode(', ').'.' : '';

        return [
            [
                'slug' => 'about',
                'title' => 'About Temple Astro',
                'summary' => 'A careful way to arrange Hindu religious services and find trustworthy information — built around honesty, verification and respect for tradition.',
                'seo_description' => 'Our mission, how we work with independent providers and reviewers, and the relationships we do and do not have.',
                'image_path' => 'images/stock/aarti.webp',
                'body' => <<<MD
## Our mission

Families want to observe rituals properly, consult knowledgeable people and understand their traditions — without uncertainty about who is coming, what it costs or whether information is reliable. Temple Astro brings verified providers, exact offers and reviewed information together in one place.

## How we work

### Providers are independent and verified

Priests, astrologers and Vastu experts are independent professionals. Before they appear, our operations team checks identity and the scope we publish on their profile, with the date of that check.

### Information is reviewed and sourced

Temple, festival, Panchangam and library pages are written or checked by editors and approved by a separate reviewer. Each shows its source and review date.

### Prices are exact before payment

Every booking starts as a request. We confirm a provider and send an exact offer; you pay only after you accept it.

### We do not promise outcomes

Rituals and consultations are acts of faith and guidance. We never guarantee spiritual, health, relationship, legal or financial results.

## Relationships we do and do not have

**Temples.** Temple listings are informational only. Listing a temple or linking to its official website does not mean Temple Astro is affiliated with, endorsed by or acting for that temple. We do not sell darshan, seva or donations.

**Providers.** Providers are independent. Pooja services shown near a temple are independent provider services, not temple services.

**Payment partner.** Payments are processed on our payment partner’s hosted page. We never see or store card numbers, CVV or UPI PINs.

## Where we operate

Home services are offered only in staffed service zones. Online consultations and reading content are available everywhere.{$zoneLine}

## Operating entity

Temple Astro (pilot). Registered entity details will be published here before commercial launch.

## Contact

Write to [{$email}](mailto:{$email}) or [use the contact form](/en/contact).

## Policies

- [Terms of service](/en/policies/terms)
- [Privacy notice](/en/policies/privacy)
- [Cancellation & refunds](/en/policies/cancellation-refunds)
- [Accessibility](/en/accessibility)
MD,
                'translations' => ['te' => [
                    'title' => 'Temple Astro గురించి',
                    'summary' => 'హిందూ ధార్మిక సేవలను ఏర్పాటు చేసుకోవడానికి మరియు నమ్మదగిన సమాచారం పొందడానికి జాగ్రత్తైన మార్గం — నిజాయితీ, ధృవీకరణ మరియు సంప్రదాయ గౌరవంపై నిర్మించబడింది.',
                    'seo_description' => 'మా లక్ష్యం, స్వతంత్ర సేవాదాతలు మరియు సమీక్షకులతో మేము ఎలా పని చేస్తాము, మాకు ఉన్న మరియు లేని సంబంధాలు.',
                    'body' => <<<MD
## మా లక్ష్యం

కుటుంబాలు విధులను సరిగ్గా ఆచరించాలని, జ్ఞానులను సంప్రదించాలని, తమ సంప్రదాయాలను అర్థం చేసుకోవాలని కోరుకుంటాయి — ఎవరు వస్తారు, ఎంత ఖర్చవుతుంది, సమాచారం నమ్మదగినదా అనే అనిశ్చితి లేకుండా. Temple Astro ధృవీకరించిన సేవాదాతలు, ఖచ్చితమైన ఆఫర్లు మరియు సమీక్షించిన సమాచారాన్ని ఒకే చోటకు తెస్తుంది.

## మేము ఎలా పని చేస్తాము

### సేవాదాతలు స్వతంత్రులు మరియు ధృవీకరించబడినవారు

పురోహితులు, జ్యోతిష్కులు మరియు వాస్తు నిపుణులు స్వతంత్ర నిపుణులు. వారు సైట్‌లో కనిపించే ముందు, మా ఆపరేషన్స్ బృందం వారి గుర్తింపును మరియు వారి ప్రొఫైల్‌లో మేము ప్రచురించే పరిధిని తనిఖీ చేస్తుంది — ఆ తనిఖీ తేదీతో సహా.

### సమాచారం సమీక్షించబడి, మూలాలతో ఉంటుంది

దేవాలయ, పండుగ, పంచాంగ మరియు గ్రంథాలయ పేజీలను సంపాదకులు రాస్తారు లేదా తనిఖీ చేస్తారు, వేరే సమీక్షకులు ఆమోదిస్తారు. ప్రతి పేజీ దాని మూలం మరియు సమీక్ష తేదీని చూపుతుంది.

### చెల్లింపుకు ముందే ధరలు ఖచ్చితం

ప్రతి బుకింగ్ ఒక అభ్యర్థనగా మొదలవుతుంది. మేము సేవాదాతను నిర్ధారించి ఖచ్చితమైన ఆఫర్ పంపుతాము; మీరు దాన్ని అంగీకరించిన తర్వాతే చెల్లిస్తారు.

### మేము ఫలితాలకు హామీ ఇవ్వము

పూజలు మరియు సంప్రదింపులు విశ్వాసం మరియు మార్గదర్శనానికి సంబంధించినవి. ఆధ్యాత్మిక, ఆరోగ్య, సంబంధ, న్యాయ లేదా ఆర్థిక ఫలితాలకు మేము ఎప్పుడూ హామీ ఇవ్వము.

## మాకు ఉన్న మరియు లేని సంబంధాలు

**దేవాలయాలు.** దేవాలయ జాబితాలు సమాచారం కోసం మాత్రమే. దేవాలయాన్ని జాబితాలో చేర్చడం లేదా దాని అధికారిక వెబ్‌సైట్‌కు లింక్ ఇవ్వడం అంటే Temple Astro ఆ దేవాలయంతో అనుబంధం కలిగి ఉందని, దాని ఆమోదం పొందిందని లేదా దాని తరఫున పని చేస్తోందని కాదు. మేము దర్శనం, సేవ లేదా విరాళాలను విక్రయించము.

**సేవాదాతలు.** సేవాదాతలు స్వతంత్రులు. దేవాలయం దగ్గర చూపిన పూజా సేవలు స్వతంత్ర సేవాదాతల సేవలు, దేవాలయ సేవలు కావు.

**చెల్లింపు భాగస్వామి.** చెల్లింపులు మా చెల్లింపు భాగస్వామి పేజీలో జరుగుతాయి. కార్డ్ నంబర్లు, CVV లేదా UPI PINలను మేము ఎప్పుడూ చూడము లేదా నిల్వ చేయము.

## మేము ఎక్కడ పని చేస్తాము

ఇంటి వద్ద సేవలు సిబ్బంది ఉన్న సేవా ప్రాంతాల్లో మాత్రమే అందించబడతాయి. ఆన్‌లైన్ సంప్రదింపులు మరియు పఠన విషయం అన్ని చోట్లా అందుబాటులో ఉంటాయి.{$teZoneLine}

## నిర్వహణ సంస్థ

Temple Astro (పైలట్). వాణిజ్య ప్రారంభానికి ముందు నమోదిత సంస్థ వివరాలు ఇక్కడ ప్రచురించబడతాయి.

## సంప్రదించండి

[{$email}](mailto:{$email}) కు రాయండి లేదా [సంప్రదింపు ఫారమ్ ఉపయోగించండి](/en/contact).

## విధానాలు

- [సేవా నిబంధనలు](/en/policies/terms)
- [గోప్యతా ప్రకటన](/en/policies/privacy)
- [రద్దు & వాపసు](/en/policies/cancellation-refunds)
- [యాక్సెసిబిలిటీ](/en/accessibility)
MD,
                    'approved' => true,
                ]],
            ],
            [
                'slug' => 'accessibility',
                'title' => 'Accessibility statement',
                'summary' => 'We want everyone to be able to book services and read our information, whatever device, language or assistive technology they use.',
                'seo_description' => 'Our accessibility target, how we test, known limitations and how to report a barrier.',
                'image_path' => null,
                'body' => <<<'MD'
## Our target

We aim to meet the Web Content Accessibility Guidelines (WCAG) 2.2 at level AA across the public site, booking journey and account area.

## What we do

- Every page works with a keyboard, with a visible focus indicator and a “Skip to content” link.
- Form fields have visible labels, and errors are announced and linked to the field.
- Status is never shown by colour alone; badges include text.
- Calendars always have a list alternative, and dates can be typed.
- Pages reflow at 320 pixels wide and remain usable at 200% zoom.
- Telugu text uses a font that covers the script, with correct language tags.
- Library articles have a reading-size control, and verses separate original script, transliteration and meaning.
- No media plays automatically.

## How we test

We combine automated checks with manual testing using keyboards, screen readers on desktop and mobile, browser zoom and narrow screens — on both English and Telugu content.

## Known limitations

- Our payment partner’s hosted page and external meeting tools are operated by third parties; we review their accessibility but cannot fix issues on their pages directly. Our support team can help you complete a booking another way.
- Some older library content is available in English only; we show a notice when a Telugu version is not yet reviewed.
- Floor-plan files uploaded for Vastu consultations may not be accessible to screen readers; experts provide a written text summary.

## Tell us about a barrier

If something does not work for you, please tell us. We aim to reply within two working days and will help you complete your task another way in the meantime.

**Report an accessibility problem:** [use the contact form](/en/contact?topic=general&about=Accessibility).
MD,
                'translations' => ['te' => [
                    'title' => 'యాక్సెసిబిలిటీ ప్రకటన',
                    'summary' => 'ఏ పరికరం, భాష లేదా సహాయక సాంకేతికత ఉపయోగించినా, ప్రతి ఒక్కరూ సేవలను బుక్ చేయగలగాలి మరియు మా సమాచారాన్ని చదవగలగాలి అని కోరుకుంటున్నాము.',
                    'seo_description' => 'మా యాక్సెసిబిలిటీ లక్ష్యం, మేము ఎలా పరీక్షిస్తాము, తెలిసిన పరిమితులు మరియు అడ్డంకిని ఎలా తెలియజేయాలి.',
                    'body' => <<<'MD'
## మా లక్ష్యం

పబ్లిక్ సైట్, బుకింగ్ ప్రక్రియ మరియు ఖాతా విభాగమంతా వెబ్ కంటెంట్ యాక్సెసిబిలిటీ మార్గదర్శకాలు (WCAG) 2.2 AA స్థాయిని అందుకోవడం మా లక్ష్యం.

## మేము ఏమి చేస్తాము

- ప్రతి పేజీ కీబోర్డ్‌తో పని చేస్తుంది — కనిపించే ఫోకస్ సూచిక మరియు “విషయానికి వెళ్ళండి” లింక్‌తో.
- ఫారమ్ ఫీల్డ్‌లకు కనిపించే లేబుళ్ళు ఉంటాయి; లోపాలు ప్రకటించబడి ఆ ఫీల్డ్‌కు అనుసంధానించబడతాయి.
- స్థితి కేవలం రంగుతో చూపబడదు; బ్యాడ్జ్‌లలో పాఠం ఉంటుంది.
- క్యాలెండర్లకు ఎల్లప్పుడూ జాబితా ప్రత్యామ్నాయం ఉంటుంది, తేదీలను టైప్ చేయవచ్చు.
- పేజీలు 320 పిక్సెల్ వెడల్పులో సర్దుకుంటాయి, 200% జూమ్‌లో కూడా ఉపయోగించవచ్చు.
- తెలుగు పాఠం లిపికి సరిపోయే ఫాంట్ మరియు సరైన భాషా ట్యాగ్‌లను ఉపయోగిస్తుంది.
- గ్రంథాలయ వ్యాసాలకు అక్షర పరిమాణ నియంత్రణ ఉంది; శ్లోకాలలో మూల లిపి, లిప్యంతరీకరణ మరియు అర్థం విడివిడిగా ఉంటాయి.
- ఏ మీడియా స్వయంచాలకంగా ప్లే కాదు.

## మేము ఎలా పరీక్షిస్తాము

స్వయంచాలక తనిఖీలతో పాటు కీబోర్డ్‌లు, డెస్క్‌టాప్ మరియు మొబైల్ స్క్రీన్ రీడర్లు, బ్రౌజర్ జూమ్ మరియు చిన్న స్క్రీన్‌లతో — ఆంగ్ల మరియు తెలుగు విషయం రెండింటిపై — మాన్యువల్‌గా పరీక్షిస్తాము.

## తెలిసిన పరిమితులు

- మా చెల్లింపు భాగస్వామి పేజీ మరియు బాహ్య మీటింగ్ సాధనాలను మూడవ పక్షాలు నిర్వహిస్తాయి; వాటి యాక్సెసిబిలిటీని సమీక్షిస్తాము కానీ ఆ పేజీలలోని సమస్యలను నేరుగా సరిచేయలేము. మా సహాయ బృందం మరో విధంగా బుకింగ్ పూర్తి చేయడంలో సహాయపడుతుంది.
- కొంత పాత గ్రంథాలయ విషయం ఆంగ్లంలో మాత్రమే ఉంది; తెలుగు రూపం ఇంకా సమీక్షించకపోతే సూచన చూపుతాము.
- వాస్తు సంప్రదింపుల కోసం అప్‌లోడ్ చేసిన ఫ్లోర్ ప్లాన్‌లు స్క్రీన్ రీడర్లకు అందుబాటులో ఉండకపోవచ్చు; నిపుణులు రాతపూర్వక సారాంశం అందిస్తారు.

## అడ్డంకి గురించి మాకు చెప్పండి

ఏదైనా మీకు పని చేయకపోతే మాకు తెలియజేయండి. రెండు పని దినాల్లో సమాధానం ఇవ్వడానికి ప్రయత్నిస్తాము, ఈలోగా మీ పనిని మరో విధంగా పూర్తి చేయడంలో సహాయం చేస్తాము.

**యాక్సెసిబిలిటీ సమస్యను తెలియజేయండి:** [సంప్రదింపు ఫారమ్ ఉపయోగించండి](/en/contact?topic=general&about=Accessibility).
MD,
                    'approved' => true,
                ]],
            ],
        ];
    }
}
