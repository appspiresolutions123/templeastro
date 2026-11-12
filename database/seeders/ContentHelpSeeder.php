<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use Illuminate\Database\Seeder;

/**
 * Help centre articles describing how this product actually works (REQ H01, PRD section 22).
 */
class ContentHelpSeeder extends Seeder
{
    /**
     * Seed help articles.
     */
    public function run(): void
    {
        foreach ($this->articles() as $sort => [$category, $slug, $title, $summary, $body, $action, $te]) {
            HelpArticle::updateOrCreate(['slug' => $slug], [
                'category' => $category,
                'title' => $title,
                'summary' => $summary,
                'body' => $body,
                'support_action' => $action,
                'status' => 'published',
                'reviewed_at' => now()->subDays(5 + $sort),
                'sort' => $sort,
                'translations' => $te ? ['te' => [...$te, 'approved' => true]] : null,
            ]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string|null, 6: array{title: string, summary: string, body: string}|null}>
     */
    private function articles(): array
    {
        return [
            ['booking', 'how-booking-works', 'How booking works', 'Request, exact offer, payment, confirmation — the four steps behind every Temple Astro booking.', <<<'MD'
Every pooja, astrology appointment and Vastu consultation follows the same four steps. Nothing is charged until you accept an exact offer.

1. **Send a request.** Choose a service, add the details it needs (for example participant names for a pooja, or birth details for astrology) and a preferred date and time window. You need to sign in with a one-time code to submit.
2. **We review it.** Our operations team checks the details, finds a verified provider who can take it and confirms the exact time, mode and every fee. If something is unclear we ask you a question first.
3. **Accept the exact offer.** You receive an offer with the total price, provider, time and the cancellation policy that applies. Offers are valid for a limited time (usually 48 hours) — the expiry is shown on the offer.
4. **Pay securely.** You pay through our payment partner's hosted page. Your booking is **confirmed only after our server verifies the payment** — not just because the payment page redirected you back.

You can follow every step on the booking's timeline in **My bookings**.
MD, 'bookings', [
                'title' => 'బుకింగ్ ఎలా పని చేస్తుంది',
                'summary' => 'అభ్యర్థన, ఖచ్చితమైన ఆఫర్, చెల్లింపు, నిర్ధారణ — ప్రతి బుకింగ్ వెనుక ఉన్న నాలుగు దశలు.',
                'body' => <<<'MD'
ప్రతి పూజ, జ్యోతిష అపాయింట్‌మెంట్ మరియు వాస్తు సంప్రదింపు ఒకే నాలుగు దశలను అనుసరిస్తుంది. మీరు ఖచ్చితమైన ఆఫర్‌ను అంగీకరించే వరకు ఏదీ వసూలు చేయబడదు.

1. **అభ్యర్థన పంపండి.** ఒక సేవను ఎంచుకుని, దానికి అవసరమైన వివరాలు (ఉదాహరణకు పూజకు పాల్గొనేవారి పేర్లు, లేదా జ్యోతిషానికి జనన వివరాలు) మరియు మీకు నచ్చిన తేదీ, సమయ వ్యవధిని జోడించండి. సమర్పించడానికి వన్-టైమ్ కోడ్‌తో సైన్ ఇన్ చేయాలి.
2. **మేము దాన్ని సమీక్షిస్తాము.** మా ఆపరేషన్స్ బృందం వివరాలను తనిఖీ చేసి, దాన్ని చేపట్టగల ధృవీకరించిన సేవాదాతను కనుగొని, ఖచ్చితమైన సమయం, విధానం మరియు ప్రతి ఫీజును నిర్ధారిస్తుంది. ఏదైనా స్పష్టంగా లేకపోతే ముందుగా మిమ్మల్ని ఒక ప్రశ్న అడుగుతాము.
3. **ఖచ్చితమైన ఆఫర్‌ను అంగీకరించండి.** మొత్తం ధర, సేవాదాత, సమయం మరియు వర్తించే రద్దు విధానంతో కూడిన ఆఫర్ మీకు అందుతుంది. ఆఫర్లు పరిమిత సమయం (సాధారణంగా 48 గంటలు) మాత్రమే చెల్లుతాయి — గడువు ఆఫర్‌పై చూపబడుతుంది.
4. **సురక్షితంగా చెల్లించండి.** మా చెల్లింపు భాగస్వామి పేజీ ద్వారా మీరు చెల్లిస్తారు. **మా సర్వర్ చెల్లింపును ధృవీకరించిన తర్వాత మాత్రమే** మీ బుకింగ్ నిర్ధారించబడుతుంది — చెల్లింపు పేజీ మిమ్మల్ని తిరిగి పంపినంత మాత్రాన కాదు.

ప్రతి దశను **నా బుకింగ్‌లు** విభాగంలో బుకింగ్ టైమ్‌లైన్‌పై చూడవచ్చు.
MD,
            ]],

            ['booking', 'what-is-an-exact-offer', 'What is an exact offer?', 'Why we send a confirmed price, provider and time before you pay — and what happens when an offer expires.', <<<'MD'
An **exact offer** is our confirmed proposal for your request: the provider, the date and time (with timezone), the delivery mode, an itemised price and the cancellation policy version that will apply.

- The total on the offer is the total you pay. There are no hidden charges added at checkout.
- Each offer shows when it **expires**. After that, the provider's time can no longer be held, and you can ask us to refresh it.
- If we need to change anything, we send a **revised offer**. The earlier version stays in your booking history.

A request on its own is not a booking, and a festival date shown on the site does not reserve a priest.
MD, 'bookings', [
                'title' => 'ఖచ్చితమైన ఆఫర్ అంటే ఏమిటి?',
                'summary' => 'మీరు చెల్లించే ముందే నిర్ధారించిన ధర, సేవాదాత మరియు సమయాన్ని ఎందుకు పంపుతాము — ఆఫర్ గడువు ముగిస్తే ఏమవుతుంది.',
                'body' => <<<'MD'
**ఖచ్చితమైన ఆఫర్** అంటే మీ అభ్యర్థనకు మేము నిర్ధారించి పంపే ప్రతిపాదన: సేవాదాత, తేదీ మరియు సమయం (టైమ్‌జోన్‌తో), సేవ అందించే విధానం, అంశాలవారీ ధర, మరియు వర్తించే రద్దు విధాన వెర్షన్.

- ఆఫర్‌పై ఉన్న మొత్తమే మీరు చెల్లించే మొత్తం. చెక్అవుట్‌లో దాచిన ఛార్జీలు ఏవీ జోడించబడవు.
- ప్రతి ఆఫర్ ఎప్పుడు **గడువు ముగుస్తుందో** చూపిస్తుంది. ఆ తర్వాత సేవాదాత సమయాన్ని ఇక నిలిపి ఉంచలేము; దాన్ని తాజాపరచమని మీరు మమ్మల్ని అడగవచ్చు.
- ఏదైనా మార్చాల్సి వస్తే, మేము **సవరించిన ఆఫర్** పంపుతాము. పాత వెర్షన్ మీ బుకింగ్ చరిత్రలో అలాగే ఉంటుంది.

అభ్యర్థన మాత్రమే బుకింగ్ కాదు, సైట్‌లో చూపిన పండుగ తేదీ పురోహితులను రిజర్వ్ చేయదు.
MD,
            ]],

            ['booking', 'booking-without-gotra', 'Booking a pooja when you do not know your gotra', 'Gotra is always optional. Here is how priests handle the sankalpam without it.', <<<'MD'
Many families do not know their gotra — that is completely normal.

When you request a pooja, the gotra field is **optional** and you can choose **Unknown**. Priests have a customary way to perform the sankalpam in that case, and your booking is not affected.

If your family follows a particular custom, add a note in the request and the operations team will share it with the priest.
MD, null, [
                'title' => 'గోత్రం తెలియకపోయినా పూజ బుక్ చేయడం',
                'summary' => 'గోత్రం ఎల్లప్పుడూ ఐచ్ఛికం. అది లేకుండా పురోహితులు సంకల్పం ఎలా చెబుతారో ఇక్కడ చూడండి.',
                'body' => <<<'MD'
చాలా కుటుంబాలకు తమ గోత్రం తెలియదు — అది పూర్తిగా సాధారణం.

పూజను అభ్యర్థించేటప్పుడు గోత్రం ఫీల్డ్ **ఐచ్ఛికం**, మీరు **తెలియదు** అని ఎంచుకోవచ్చు. అలాంటప్పుడు సంకల్పం చెప్పడానికి పురోహితులకు ఒక సంప్రదాయ పద్ధతి ఉంది, మీ బుకింగ్‌పై ఎలాంటి ప్రభావం ఉండదు.

మీ కుటుంబం ఏదైనా ప్రత్యేక ఆచారాన్ని పాటిస్తే, అభ్యర్థనలో ఒక గమనిక జోడించండి — ఆపరేషన్స్ బృందం దాన్ని పురోహితులకు తెలియజేస్తుంది.
MD,
            ]],

            ['booking', 'choosing-a-date-and-time', 'Choosing a date and time', 'How preferred windows, provider availability and muhurtham requests work.', <<<'MD'
When you request a service you choose a **preferred date and time window** (morning, afternoon or evening). This is a preference, not a reservation.

- Our team confirms an exact time with an available provider and sends it in the offer.
- All times are shown with their timezone (IST for our current cities).
- If you need a specific muhurtham, mention it in your request. Temple Astro does not compute auspicious times automatically; a priest or astrologer advises on them.
- Daily Panchangam pages on this site are for reading only and are marked when they are demo data.
MD, null, [
                'title' => 'తేదీ మరియు సమయం ఎంచుకోవడం',
                'summary' => 'మీకు నచ్చిన సమయ వ్యవధులు, సేవాదాత లభ్యత మరియు ముహూర్త అభ్యర్థనలు ఎలా పని చేస్తాయి.',
                'body' => <<<'MD'
సేవను అభ్యర్థించేటప్పుడు మీరు **మీకు నచ్చిన తేదీ మరియు సమయ వ్యవధిని** (ఉదయం, మధ్యాహ్నం లేదా సాయంత్రం) ఎంచుకుంటారు. ఇది మీ ప్రాధాన్యత మాత్రమే, రిజర్వేషన్ కాదు.

- మా బృందం అందుబాటులో ఉన్న సేవాదాతతో ఖచ్చితమైన సమయాన్ని నిర్ధారించి, దాన్ని ఆఫర్‌లో పంపుతుంది.
- అన్ని సమయాలు వాటి టైమ్‌జోన్‌తో చూపబడతాయి (మా ప్రస్తుత నగరాలకు IST).
- మీకు నిర్దిష్ట ముహూర్తం కావాలంటే, మీ అభ్యర్థనలో పేర్కొనండి. Temple Astro శుభ సమయాలను స్వయంచాలకంగా లెక్కించదు; పురోహితులు లేదా జ్యోతిష్కులు వాటిపై సలహా ఇస్తారు.
- ఈ సైట్‌లోని రోజువారీ పంచాంగ పేజీలు చదవడానికి మాత్రమే; అవి డెమో డేటా అయినప్పుడు ఆ విషయం గుర్తించబడుతుంది.
MD,
            ]],

            ['preparation', 'preparing-your-home-for-a-pooja', 'Preparing your home for a pooja', 'Space, materials and timing — a simple checklist before the priest arrives.', <<<'MD'
Your offer lists exactly what is included and what you need to arrange. As a general guide:

- **Space:** a clean area, about 6 × 6 feet for most poojas, with ventilation if a homam is included.
- **Materials:** check whether the samagri kit is included in your offer. Keep flowers, fruits, a lamp and a plate ready unless the offer says otherwise.
- **People:** have the names of participants ready for the sankalpam.
- **Timing:** be ready 15 minutes before the start time shown on your booking.

If something changes on the day, contact support from the booking page so the priest is informed.
MD, null, [
                'title' => 'పూజ కోసం మీ ఇంటిని సిద్ధం చేయడం',
                'summary' => 'స్థలం, సామగ్రి మరియు సమయం — పురోహితులు రాకముందు ఒక సులభమైన చెక్‌లిస్ట్.',
                'body' => <<<'MD'
మీ ఆఫర్‌లో ఏమి చేర్చబడిందో, మీరు ఏమి ఏర్పాటు చేయాలో ఖచ్చితంగా పేర్కొనబడుతుంది. సాధారణ మార్గదర్శిగా:

- **స్థలం:** చాలా పూజలకు సుమారు 6 × 6 అడుగుల శుభ్రమైన స్థలం; హోమం కూడా ఉంటే గాలి బాగా ఆడే చోటు ఉండాలి.
- **సామగ్రి:** మీ ఆఫర్‌లో సామగ్రి కిట్ చేర్చబడిందో లేదో చూసుకోండి. ఆఫర్‌లో వేరే విధంగా చెప్పకపోతే పూలు, పండ్లు, దీపం మరియు ఒక పళ్ళెం సిద్ధంగా ఉంచండి.
- **వ్యక్తులు:** సంకల్పం కోసం పాల్గొనేవారి పేర్లు సిద్ధంగా ఉంచుకోండి.
- **సమయం:** మీ బుకింగ్‌లో చూపిన ప్రారంభ సమయానికి 15 నిమిషాల ముందే సిద్ధంగా ఉండండి.

ఆ రోజు ఏదైనా మారితే, పురోహితులకు తెలిసేలా బుకింగ్ పేజీ నుండి సహాయ బృందాన్ని సంప్రదించండి.
MD,
            ]],

            ['preparation', 'online-appointment-checklist', 'Getting ready for an online astrology or Vastu appointment', 'Connection, documents and questions to prepare before your session.', <<<'MD'
- The meeting link appears on your booking page shortly before the appointment. We never send it to anyone else.
- Use a quiet place with a stable connection. Test your camera and microphone in advance.
- **Astrology:** keep your birth date, time and place ready. An approximate birth time is accepted — the astrologer will explain any limitations.
- **Vastu:** keep your floor plan and the direction of the main entrance handy.
- Write down up to three clear questions so you can make the most of the session.

Sessions are scheduled appointments with a fixed price. They are never billed per minute.
MD, null, [
                'title' => 'ఆన్‌లైన్ జ్యోతిష లేదా వాస్తు అపాయింట్‌మెంట్‌కు సిద్ధం కావడం',
                'summary' => 'మీ సెషన్‌కు ముందు సిద్ధం చేసుకోవలసిన కనెక్షన్, పత్రాలు మరియు ప్రశ్నలు.',
                'body' => <<<'MD'
- మీటింగ్ లింక్ అపాయింట్‌మెంట్‌కు కొద్దిసేపు ముందు మీ బుకింగ్ పేజీలో కనిపిస్తుంది. దాన్ని మేము ఎప్పుడూ ఇంకెవరికీ పంపము.
- నిశ్శబ్దమైన చోటు, స్థిరమైన కనెక్షన్ ఉపయోగించండి. మీ కెమెరా మరియు మైక్రోఫోన్‌ను ముందుగానే పరీక్షించుకోండి.
- **జ్యోతిషం:** మీ జనన తేదీ, సమయం మరియు స్థలం సిద్ధంగా ఉంచుకోండి. సుమారు జనన సమయం కూడా అంగీకరించబడుతుంది — ఏవైనా పరిమితులు ఉంటే జ్యోతిష్కులు వివరిస్తారు.
- **వాస్తు:** మీ ఫ్లోర్ ప్లాన్ మరియు ప్రధాన ద్వారం ఏ దిశలో ఉందో దగ్గర ఉంచుకోండి.
- సెషన్‌ను పూర్తిగా సద్వినియోగం చేసుకోవడానికి గరిష్ఠంగా మూడు స్పష్టమైన ప్రశ్నలు రాసి పెట్టుకోండి.

సెషన్‌లు స్థిర ధరతో షెడ్యూల్ చేసిన అపాయింట్‌మెంట్‌లు. వాటికి ఎప్పుడూ నిమిషాల లెక్కన బిల్ చేయబడదు.
MD,
            ]],

            ['preparation', 'sharing-a-floor-plan-for-vastu', 'Sharing a floor plan for Vastu', 'Which files we accept, how they are checked and who can see them.', <<<'MD'
You can upload floor plans as **PDF, JPG or PNG** when you request a Vastu consultation.

- Every file is scanned before anyone can open it. You will see **Scanning**, then **Clean** or **Rejected** with a reason.
- Only the assigned expert and authorised operations staff can view your files, through short-lived private links.
- Mark the north direction and the main entrance if you can. Hand-drawn plans are fine.

Vastu consultations are human assessments. They do not include structural certification and do not guarantee any result.
MD, null, [
                'title' => 'వాస్తు కోసం ఫ్లోర్ ప్లాన్ పంచుకోవడం',
                'summary' => 'మేము ఏ ఫైళ్లను అంగీకరిస్తాము, వాటిని ఎలా తనిఖీ చేస్తాము, వాటిని ఎవరు చూడగలరు.',
                'body' => <<<'MD'
వాస్తు సంప్రదింపును అభ్యర్థించేటప్పుడు మీరు ఫ్లోర్ ప్లాన్‌లను **PDF, JPG లేదా PNG** ఫైళ్లుగా అప్‌లోడ్ చేయవచ్చు.

- ఎవరైనా తెరవడానికి ముందే ప్రతి ఫైల్ స్కాన్ చేయబడుతుంది. మీకు **స్కాన్ చేస్తోంది**, తర్వాత **సురక్షితం** లేదా కారణంతో సహా **తిరస్కరించబడింది** అని కనిపిస్తుంది.
- కేటాయించిన నిపుణులు మరియు అధీకృత ఆపరేషన్స్ సిబ్బంది మాత్రమే, కొద్దిసేపు మాత్రమే పని చేసే ప్రైవేట్ లింక్‌ల ద్వారా మీ ఫైళ్లను చూడగలరు.
- వీలైతే ఉత్తర దిశను మరియు ప్రధాన ద్వారాన్ని గుర్తించండి. చేతితో గీసిన ప్లాన్‌లు కూడా సరిపోతాయి.

వాస్తు సంప్రదింపులు నిపుణులు స్వయంగా చేసే అంచనాలు. వాటిలో నిర్మాణ ధృవీకరణ (స్ట్రక్చరల్ సర్టిఫికేషన్) ఉండదు, ఏ ఫలితానికీ హామీ ఉండదు.
MD,
            ]],

            ['payments', 'cancellation-and-refund-tiers', 'Cancellation and refund tiers', 'How much is refunded when you cancel, and what happens when a provider cancels.', <<<'MD'
The cancellation policy version you accepted with your offer applies to your booking. The current tiers are:

| When you cancel | Refund |
| --- | --- |
| 72 hours or more before the start | 100% |
| 24 to 72 hours before the start | 50% |
| Less than 24 hours before the start | No refund |

- **If the provider cancels or does not attend**, you choose an alternative you accept or a **full refund**.
- The cancellation screen in your booking shows an estimate before you confirm.
- Read the full [cancellation and refunds policy](/en/policies/cancellation-refunds).
MD, 'bookings', [
                'title' => 'రద్దు మరియు వాపసు స్థాయిలు',
                'summary' => 'మీరు రద్దు చేసినప్పుడు ఎంత వాపసు వస్తుంది, సేవాదాత రద్దు చేస్తే ఏమవుతుంది.',
                'body' => <<<'MD'
మీ ఆఫర్‌తో మీరు అంగీకరించిన రద్దు విధాన వెర్షనే మీ బుకింగ్‌కు వర్తిస్తుంది. ప్రస్తుత స్థాయిలు:

| మీరు ఎప్పుడు రద్దు చేస్తారు | వాపసు |
| --- | --- |
| ప్రారంభానికి 72 గంటలు లేదా అంతకంటే ముందు | 100% |
| ప్రారంభానికి 24 నుండి 72 గంటల ముందు | 50% |
| ప్రారంభానికి 24 గంటల కంటే తక్కువ సమయం ముందు | వాపసు లేదు |

- **సేవాదాత రద్దు చేస్తే లేదా హాజరు కాకపోతే**, మీరు అంగీకరించే ప్రత్యామ్నాయాన్ని లేదా **పూర్తి వాపసు** ఎంచుకుంటారు.
- మీరు నిర్ధారించే ముందు, మీ బుకింగ్‌లోని రద్దు స్క్రీన్ ఒక అంచనాను చూపిస్తుంది.
- పూర్తి [రద్దు మరియు వాపసు విధానం](/en/policies/cancellation-refunds) చదవండి.
MD,
            ]],

            ['payments', 'paid-needs-resolution', 'What “Paid – needs resolution” means', 'Money was taken but the booking could not be confirmed. Do not pay again — here is what happens next.', <<<'MD'
Occasionally a payment succeeds but the booking cannot be confirmed — for example if the offer expired while you were paying, or the slot was no longer available.

When this happens your booking shows **Paid – needs resolution**. It is not a confirmation.

- **Do not pay again.** Your payment is recorded against the booking.
- Our team will contact you to agree a new time you accept, or refund you in full.
- You can see the status and any messages on the booking page.
MD, 'support', [
                'title' => '“చెల్లించబడింది – పరిష్కారం అవసరం” అంటే ఏమిటి',
                'summary' => 'డబ్బు తీసుకోబడింది కానీ బుకింగ్ నిర్ధారించబడలేదు. మళ్లీ చెల్లించవద్దు — తర్వాత ఏమి జరుగుతుందో ఇక్కడ చూడండి.',
                'body' => <<<'MD'
అప్పుడప్పుడు చెల్లింపు విజయవంతమైనా బుకింగ్ నిర్ధారించబడదు — ఉదాహరణకు మీరు చెల్లిస్తున్న సమయంలో ఆఫర్ గడువు ముగిస్తే, లేదా ఆ సమయం ఇక అందుబాటులో లేకపోతే.

ఇలా జరిగినప్పుడు మీ బుకింగ్‌లో **చెల్లించబడింది – పరిష్కారం అవసరం** అని కనిపిస్తుంది. ఇది నిర్ధారణ కాదు.

- **మళ్లీ చెల్లించవద్దు.** మీ చెల్లింపు ఆ బుకింగ్‌కే నమోదై ఉంది.
- మీరు అంగీకరించే కొత్త సమయాన్ని నిర్ణయించడానికి, లేదా పూర్తి వాపసు ఇవ్వడానికి మా బృందం మిమ్మల్ని సంప్రదిస్తుంది.
- స్థితిని మరియు ఏవైనా సందేశాలను బుకింగ్ పేజీలో చూడవచ్చు.
MD,
            ]],

            ['payments', 'when-will-my-refund-arrive', 'When will my refund arrive?', 'Refund approval, processing and bank settlement times explained.', <<<'MD'
Refunds go through three stages, all visible on your booking:

1. **Requested** — the refund amount is calculated from your policy tier.
2. **Approved** — a finance approver (a different person from the one who requested it) approves it.
3. **Processing → Succeeded** — the refund is sent to your original payment method.

After it succeeds, your bank or card issuer usually settles it within a few working days. The refund reference on your booking helps your bank trace it.
MD, 'support', [
                'title' => 'నా వాపసు ఎప్పుడు వస్తుంది?',
                'summary' => 'వాపసు ఆమోదం, ప్రాసెసింగ్ మరియు బ్యాంక్ సెటిల్‌మెంట్ సమయాల వివరణ.',
                'body' => <<<'MD'
వాపసులు మూడు దశల గుండా వెళ్తాయి, అన్నీ మీ బుకింగ్‌లో కనిపిస్తాయి:

1. **అభ్యర్థించబడింది** — మీ విధాన స్థాయి ఆధారంగా వాపసు మొత్తం లెక్కించబడుతుంది.
2. **ఆమోదించబడింది** — ఆర్థిక ఆమోదకులు (అభ్యర్థించిన వ్యక్తి కాకుండా వేరే వ్యక్తి) దాన్ని ఆమోదిస్తారు.
3. **ప్రాసెస్ అవుతోంది → విజయవంతమైంది** — వాపసు మీ అసలు చెల్లింపు పద్ధతికి పంపబడుతుంది.

అది విజయవంతమైన తర్వాత, మీ బ్యాంక్ లేదా కార్డ్ జారీదారు సాధారణంగా కొన్ని పని దినాల్లో దాన్ని సెటిల్ చేస్తారు. మీ బుకింగ్‌లోని వాపసు రిఫరెన్స్ మీ బ్యాంక్ దాన్ని గుర్తించడంలో సహాయపడుతుంది.
MD,
            ]],

            ['account', 'signing-in-with-a-one-time-code', 'Signing in with a one-time code', 'No password to remember: how email codes work, and what to do if one does not arrive.', <<<'MD'
Temple Astro uses **one-time codes** sent to your email instead of passwords.

- Enter your email on the sign-in page and we send a 6-digit code.
- The code expires after **10 minutes** and can be tried **5 times**. After that, request a new one.
- Codes are never shown in the page address and our team will never ask you for one.
- If no code arrives, check your spam folder, wait a minute and request again.

Browsing the site never requires signing in — you only sign in to submit a request or see your bookings.
MD, null, [
                'title' => 'వన్-టైమ్ కోడ్‌తో సైన్ ఇన్',
                'summary' => 'గుర్తుంచుకోవాల్సిన పాస్‌వర్డ్ లేదు: ఇమెయిల్ కోడ్‌లు ఎలా పని చేస్తాయి, కోడ్ రాకపోతే ఏమి చేయాలి.',
                'body' => <<<'MD'
Temple Astro పాస్‌వర్డ్‌లకు బదులుగా మీ ఇమెయిల్‌కు పంపే **వన్-టైమ్ కోడ్‌లను** ఉపయోగిస్తుంది.

- సైన్ ఇన్ పేజీలో మీ ఇమెయిల్ నమోదు చేయండి, మేము 6 అంకెల కోడ్ పంపుతాము.
- కోడ్ **10 నిమిషాల** తర్వాత గడువు ముగుస్తుంది, దాన్ని **5 సార్లు** ప్రయత్నించవచ్చు. ఆ తర్వాత కొత్త కోడ్ అభ్యర్థించండి.
- కోడ్‌లు పేజీ చిరునామాలో ఎప్పుడూ కనిపించవు, మా బృందం మిమ్మల్ని ఎప్పుడూ కోడ్ అడగదు.
- కోడ్ రాకపోతే, మీ స్పామ్ ఫోల్డర్ చూడండి, ఒక నిమిషం ఆగి మళ్లీ అభ్యర్థించండి.

సైట్‌ను చూడటానికి ఎప్పుడూ సైన్ ఇన్ అవసరం లేదు — అభ్యర్థన సమర్పించడానికి లేదా మీ బుకింగ్‌లు చూడటానికి మాత్రమే సైన్ ఇన్ చేస్తారు.
MD,
            ]],

            ['account', 'export-or-delete-your-data', 'Exporting or deleting your data', 'Download a copy of your data or ask us to delete it from Account → Privacy.', <<<'MD'
From **Account → Privacy & data** you can:

- **Request an export** — we prepare a file of your profile, participants, bookings and support history. The download link is private and expires.
- **Request deletion** — we remove eligible data after checking your identity. Some records (such as payment and tax records) must be kept for a legal period; we tell you which categories are retained and why.

You can follow the status of each request on the same page.
MD, 'privacy', [
                'title' => 'మీ డేటాను ఎగుమతి చేయడం లేదా తొలగించడం',
                'summary' => 'ఖాతా → గోప్యత నుండి మీ డేటా కాపీని డౌన్‌లోడ్ చేసుకోండి లేదా దాన్ని తొలగించమని మమ్మల్ని అడగండి.',
                'body' => <<<'MD'
**ఖాతా → గోప్యత & డేటా** నుండి మీరు:

- **ఎగుమతిని అభ్యర్థించవచ్చు** — మీ ప్రొఫైల్, పాల్గొనేవారు, బుకింగ్‌లు మరియు సహాయ చరిత్రతో కూడిన ఫైల్‌ను మేము సిద్ధం చేస్తాము. డౌన్‌లోడ్ లింక్ ప్రైవేట్, దానికి గడువు ఉంటుంది.
- **తొలగింపును అభ్యర్థించవచ్చు** — మీ గుర్తింపును తనిఖీ చేసిన తర్వాత అర్హమైన డేటాను తొలగిస్తాము. కొన్ని రికార్డులు (చెల్లింపు మరియు పన్ను రికార్డులు వంటివి) చట్టం నిర్దేశించిన కాలం వరకు ఉంచాలి; ఏ వర్గాలు ఉంచబడతాయో, ఎందుకో మీకు తెలియజేస్తాము.

ప్రతి అభ్యర్థన స్థితిని అదే పేజీలో చూడవచ్చు.
MD,
            ]],

            ['account', 'saved-participants', 'Saved participants', 'Reuse family members’ details across bookings, and remove them whenever you like.', <<<'MD'
If you book for family members often, you can save their details under **Account → Saved participants**.

- Only collect what services need — for example a name and optional gotra for poojas, or birth details for astrology.
- Only add adults' details with their permission.
- Deleting a saved participant does not change bookings already made.
MD, null, [
                'title' => 'సేవ్ చేసిన పాల్గొనేవారు',
                'summary' => 'కుటుంబ సభ్యుల వివరాలను బుకింగ్‌లలో మళ్లీ ఉపయోగించండి, ఎప్పుడు కావాలంటే అప్పుడు తొలగించండి.',
                'body' => <<<'MD'
మీరు తరచుగా కుటుంబ సభ్యుల కోసం బుక్ చేస్తుంటే, వారి వివరాలను **ఖాతా → సేవ్ చేసిన పాల్గొనేవారు** విభాగంలో సేవ్ చేసుకోవచ్చు.

- సేవలకు అవసరమైనవి మాత్రమే సేకరించండి — ఉదాహరణకు పూజలకు పేరు మరియు ఐచ్ఛిక గోత్రం, లేదా జ్యోతిషానికి జనన వివరాలు.
- పెద్దల వివరాలను వారి అనుమతితో మాత్రమే జోడించండి.
- సేవ్ చేసిన పాల్గొనేవారిని తొలగించినా, ఇప్పటికే చేసిన బుకింగ్‌లు మారవు.
MD,
            ]],

            ['content', 'how-we-review-content', 'How we review temple, festival and Panchangam information', 'Sources, reviewers and last-checked dates — and why some data is marked as demo.', <<<'MD'
Every published temple listing, festival date, Panchangam day and library article shows its **source**, **reviewer** and **review or last-checked date**.

- Temple visit logistics are rechecked about every 90 days. Older listings show a notice asking you to confirm with the temple.
- Unknown information (for example accessibility or opening hours) is shown as **Unknown** rather than guessed.
- Festival occurrences are reviewed year by year. We do not copy last year's date forward.
- Panchangam pages in this pilot build use a **demo computed fixture**, clearly labelled, until a licensed and reviewed source is connected.
MD, null, [
                'title' => 'దేవాలయ, పండుగ మరియు పంచాంగ సమాచారాన్ని మేము ఎలా సమీక్షిస్తాము',
                'summary' => 'మూలాలు, సమీక్షకులు మరియు చివరిగా తనిఖీ చేసిన తేదీలు — కొంత డేటాను డెమోగా ఎందుకు గుర్తిస్తాము.',
                'body' => <<<'MD'
ప్రచురించిన ప్రతి దేవాలయ జాబితా, పండుగ తేదీ, పంచాంగ దినం మరియు గ్రంథాలయ వ్యాసం దాని **మూలం**, **సమీక్షకులు** మరియు **సమీక్ష లేదా చివరిగా తనిఖీ చేసిన తేదీ** చూపిస్తుంది.

- దేవాలయ సందర్శన వివరాలు సుమారు ప్రతి 90 రోజులకు మళ్లీ తనిఖీ చేయబడతాయి. పాత జాబితాలలో దేవాలయంతో నిర్ధారించుకోమని సూచన కనిపిస్తుంది.
- తెలియని సమాచారం (ఉదాహరణకు అందుబాటు సౌకర్యాలు లేదా తెరిచి ఉండే సమయాలు) ఊహించకుండా **తెలియదు** అని చూపబడుతుంది.
- పండుగ తేదీలు ప్రతి సంవత్సరం విడిగా సమీక్షించబడతాయి. గత సంవత్సరం తేదీని మేము ముందుకు కాపీ చేయము.
- లైసెన్స్ పొందిన, సమీక్షించిన మూలం అనుసంధానించబడే వరకు, ఈ పైలట్ బిల్డ్‌లోని పంచాంగ పేజీలు స్పష్టంగా గుర్తించిన **డెమో గణన డేటా**ను ఉపయోగిస్తాయి.
MD,
            ]],

            ['content', 'suggesting-a-correction', 'Suggesting a correction', 'Spotted something wrong? How to report it and what happens next.', <<<'MD'
- **Temples:** use **Suggest a correction** on the temple page. Choose the field, describe the change and add a source link if you have one.
- **Articles, festivals and other pages:** use the [contact form](/en/contact?topic=content_correction) with the topic *Content correction*.

Every submission gets a reference. Corrections never change the live page directly — an editor checks the source and a reviewer approves the change. If you give permission and an email, we tell you the outcome.
MD, 'contact', [
                'title' => 'సవరణను సూచించడం',
                'summary' => 'ఏదైనా తప్పు కనిపించిందా? ఎలా తెలియజేయాలి, తర్వాత ఏమి జరుగుతుంది.',
                'body' => <<<'MD'
- **దేవాలయాలు:** దేవాలయ పేజీలో **సవరణను సూచించండి** ఉపయోగించండి. ఫీల్డ్‌ను ఎంచుకుని, మార్పును వివరించి, మీ దగ్గర ఉంటే మూల లింక్‌ను జోడించండి.
- **వ్యాసాలు, పండుగలు మరియు ఇతర పేజీలు:** *విషయ సవరణ* అంశంతో [సంప్రదింపు ఫారమ్](/en/contact?topic=content_correction) ఉపయోగించండి.

ప్రతి సమర్పణకు ఒక రిఫరెన్స్ వస్తుంది. సవరణలు ప్రత్యక్ష పేజీని ఎప్పుడూ నేరుగా మార్చవు — సంపాదకులు మూలాన్ని తనిఖీ చేస్తారు, సమీక్షకులు మార్పును ఆమోదిస్తారు. మీరు అనుమతి మరియు ఇమెయిల్ ఇస్తే, ఫలితాన్ని మీకు తెలియజేస్తాము.
MD,
            ]],
        ];
    }
}
