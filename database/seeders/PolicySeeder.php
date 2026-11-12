<?php

namespace Database\Seeders;

use App\Models\PolicyVersion;
use App\Models\User;
use Illuminate\Database\Seeder;

class PolicySeeder extends Seeder
{
    /**
     * Versioned policies. Text is a working draft pending qualified legal review (PRD section 25).
     */
    public function run(): void
    {
        $approver = User::where('email', 'admin@templeastro.test')->first();

        $policies = [
            [
                'type' => 'terms', 'slug' => 'terms', 'title' => 'Terms of service',
                'summary' => 'How Temple Astro works, what we promise and what we do not.',
                'body' => <<<'MD'
## 1. Who we are
Temple Astro is an online service that helps you discover and book poojas, astrology appointments and Vastu consultations with independently verified providers, and read reviewed information about temples, observances and Dharma.

## 2. How bookings work
1. You send a request with the details the service needs.
2. Our operations team reviews it, confirms a suitable provider and time, and sends you an **exact offer** with the total price and the cancellation policy that applies.
3. You pay only after you accept that offer. Your booking is confirmed only after our server verifies the payment with the payment gateway.

A request is not a booking, and a festival date shown on our site does not reserve priest capacity.

## 3. Providers
Priests, astrologers and Vastu experts are independent providers. We show what we verified and when. We do not employ providers to guarantee any spiritual, health, relationship, legal or financial outcome, and nothing on Temple Astro replaces professional medical, legal or financial advice.

## 4. Temple information
Temple listings are informational. A listing, external link or official website does not mean Temple Astro has a relationship with, or is endorsed by, that temple. We do not sell darshan, seva or donations.

## 5. Your responsibilities
Give accurate information, have permission to share details about other adults you book for, and treat providers respectfully. Bookings are made by adults; we do not offer children's accounts.

## 6. Changes and cancellation
Cancellation and refund rules are in the Cancellation and refunds policy. The version you accepted with your offer is stored with your booking and is not changed by later edits.

## 7. Contact
Write to us through the Contact page or your account's support section. We publish our support hours on the Help page.
MD,
                'translations' => ['te' => [
                    'title' => 'సేవా నిబంధనలు',
                    'summary' => 'Temple Astro ఎలా పని చేస్తుంది, మేము ఏమి హామీ ఇస్తాము మరియు ఏమి హామీ ఇవ్వము.',
                    'body' => <<<'MD'
## 1. మేము ఎవరు
Temple Astro ఒక ఆన్‌లైన్ సేవ. స్వతంత్రంగా ధృవీకరించబడిన సేవాదాతలతో పూజలు, జ్యోతిష అపాయింట్‌మెంట్‌లు మరియు వాస్తు సంప్రదింపులను కనుగొని బుక్ చేసుకోవడానికి, అలాగే దేవాలయాలు, ఆచారాలు మరియు ధర్మం గురించి సమీక్షించిన సమాచారాన్ని చదవడానికి ఇది మీకు సహాయపడుతుంది.

## 2. బుకింగ్‌లు ఎలా పని చేస్తాయి
1. సేవకు అవసరమైన వివరాలతో మీరు ఒక అభ్యర్థన పంపుతారు.
2. మా ఆపరేషన్స్ బృందం దాన్ని సమీక్షించి, తగిన సేవాదాతను మరియు సమయాన్ని నిర్ధారించి, మొత్తం ధర మరియు వర్తించే రద్దు విధానంతో కూడిన ఒక **ఖచ్చితమైన ఆఫర్** మీకు పంపుతుంది.
3. ఆ ఆఫర్‌ను మీరు అంగీకరించిన తర్వాత మాత్రమే చెల్లిస్తారు. మా సర్వర్ చెల్లింపు గేట్‌వేతో చెల్లింపును ధృవీకరించిన తర్వాత మాత్రమే మీ బుకింగ్ నిర్ధారించబడుతుంది.

అభ్యర్థన అంటే బుకింగ్ కాదు; మా సైట్‌లో చూపిన పండుగ తేదీ పురోహితుల లభ్యతను రిజర్వ్ చేయదు.

## 3. సేవాదాతలు
పురోహితులు, జ్యోతిష్కులు మరియు వాస్తు నిపుణులు స్వతంత్ర సేవాదాతలు. మేము ఏమి ధృవీకరించామో, ఎప్పుడు ధృవీకరించామో చూపిస్తాము. ఏ ఆధ్యాత్మిక, ఆరోగ్య, సంబంధ, న్యాయ లేదా ఆర్థిక ఫలితానికీ హామీ ఇవ్వడానికి మేము సేవాదాతలను నియమించము; Temple Astroలోని ఏదీ వృత్తిపరమైన వైద్య, న్యాయ లేదా ఆర్థిక సలహాకు ప్రత్యామ్నాయం కాదు.

## 4. దేవాలయ సమాచారం
దేవాలయ జాబితాలు సమాచారం కోసం మాత్రమే. ఒక జాబితా, బాహ్య లింక్ లేదా అధికారిక వెబ్‌సైట్ ఉన్నంత మాత్రాన Temple Astroకు ఆ దేవాలయంతో సంబంధం ఉందని గానీ, ఆ దేవాలయం దాన్ని ఆమోదించిందని గానీ అర్థం కాదు. మేము దర్శనం, సేవ లేదా విరాళాలను విక్రయించము.

## 5. మీ బాధ్యతలు
ఖచ్చితమైన సమాచారం ఇవ్వండి, మీరు బుక్ చేసే ఇతర పెద్దల వివరాలు పంచుకోవడానికి వారి అనుమతి కలిగి ఉండండి, సేవాదాతలతో గౌరవంగా వ్యవహరించండి. బుకింగ్‌లు పెద్దలు మాత్రమే చేస్తారు; పిల్లల ఖాతాలను మేము అందించము.

## 6. మార్పులు మరియు రద్దు
రద్దు మరియు వాపసు నియమాలు రద్దు మరియు వాపసు విధానంలో ఉన్నాయి. మీ ఆఫర్‌తో పాటు మీరు అంగీకరించిన వెర్షన్ మీ బుకింగ్‌తో నిల్వ చేయబడుతుంది; తర్వాత చేసే సవరణల వల్ల అది మారదు.

## 7. సంప్రదించండి
సంప్రదింపు పేజీ ద్వారా లేదా మీ ఖాతాలోని సహాయ విభాగం ద్వారా మాకు రాయండి. మా సహాయ సమయాలను సహాయ పేజీలో ప్రచురిస్తాము.
MD,
                    'approved' => true,
                ]],
            ],
            [
                'type' => 'privacy', 'slug' => 'privacy', 'title' => 'Privacy notice',
                'summary' => 'What we collect, why, who sees it and how long we keep it.',
                'body' => <<<'MD'
## What we collect
- **Account:** your verified email, name, optional phone number, language and city preferences.
- **Service intake:** only what a service needs — for example participant names and optional gotra for a pooja, birth details for an astrology consultation, or property information and optional floor plans for Vastu.
- **Payments:** amounts, status and gateway references. We never see or store card numbers, CVV or UPI PINs.

## Why we use it
To review your request, assign a provider, deliver the service, process payments and refunds, answer support cases and meet legal obligations. Marketing messages are separate and optional.

## Who can see it
Only staff who need it for your booking, and only the provider assigned to it, see your intake. Floor plans and reports are shared through private links that expire. Staff access to sensitive data is logged.

## How long we keep it
- Unsubmitted drafts: expire after 24 hours of inactivity.
- Service intake and attachments: reviewed for deletion 90 days after completion unless a dispute is open.
- Saved participant profiles: kept while you choose to keep them.
- Finance and audit records: kept for the period required by applicable law.

## Your choices
You can download your data, ask us to delete it, withdraw consent for optional profiles and change notification preferences from **Account → Privacy**.

## Analytics
We do not send names, birth details, gotra, addresses, questions or files to analytics tools.
MD,
                'translations' => ['te' => [
                    'title' => 'గోప్యతా ప్రకటన',
                    'summary' => 'మేము ఏమి సేకరిస్తాము, ఎందుకు, ఎవరు చూస్తారు మరియు ఎంత కాలం ఉంచుతాము.',
                    'body' => <<<'MD'
## మేము ఏమి సేకరిస్తాము
- **ఖాతా:** మీ ధృవీకరించిన ఇమెయిల్, పేరు, ఐచ్ఛిక ఫోన్ నంబర్, భాష మరియు నగర ప్రాధాన్యతలు.
- **సేవా వివరాలు:** సేవకు అవసరమైనవి మాత్రమే — ఉదాహరణకు పూజకు పాల్గొనేవారి పేర్లు మరియు ఐచ్ఛిక గోత్రం, జ్యోతిష సంప్రదింపుకు జనన వివరాలు, లేదా వాస్తుకు ఆస్తి సమాచారం మరియు ఐచ్ఛిక ఫ్లోర్ ప్లాన్‌లు.
- **చెల్లింపులు:** మొత్తాలు, స్థితి మరియు గేట్‌వే రిఫరెన్స్‌లు. కార్డ్ నంబర్లు, CVV లేదా UPI PINలను మేము ఎప్పుడూ చూడము లేదా నిల్వ చేయము.

## ఎందుకు ఉపయోగిస్తాము
మీ అభ్యర్థనను సమీక్షించడానికి, సేవాదాతను కేటాయించడానికి, సేవను అందించడానికి, చెల్లింపులు మరియు వాపసులను ప్రాసెస్ చేయడానికి, సహాయ కేసులకు సమాధానం ఇవ్వడానికి మరియు చట్టపరమైన బాధ్యతలను నెరవేర్చడానికి. మార్కెటింగ్ సందేశాలు వేరు, అవి ఐచ్ఛికం.

## ఎవరు చూడగలరు
మీ బుకింగ్ కోసం అవసరమైన సిబ్బంది మరియు ఆ బుకింగ్‌కు కేటాయించిన సేవాదాత మాత్రమే మీ సేవా వివరాలను చూస్తారు. ఫ్లోర్ ప్లాన్‌లు మరియు నివేదికలు గడువు ముగిసే ప్రైవేట్ లింక్‌ల ద్వారా పంచుకోబడతాయి. సున్నితమైన డేటాకు సిబ్బంది యాక్సెస్ నమోదు చేయబడుతుంది.

## ఎంత కాలం ఉంచుతాము
- సమర్పించని డ్రాఫ్ట్‌లు: 24 గంటలు ఎటువంటి కార్యకలాపం లేకపోతే గడువు ముగుస్తుంది.
- సేవా వివరాలు మరియు జతపరిచిన ఫైళ్లు: వివాదం ఏదీ తెరిచి లేకపోతే, సేవ పూర్తయిన 90 రోజుల తర్వాత తొలగింపు కోసం సమీక్షించబడతాయి.
- సేవ్ చేసిన పాల్గొనేవారి ప్రొఫైల్‌లు: మీరు ఉంచాలనుకున్నంత కాలం ఉంచబడతాయి.
- ఆర్థిక మరియు ఆడిట్ రికార్డులు: వర్తించే చట్టం కోరే కాలం వరకు ఉంచబడతాయి.

## మీ ఎంపికలు
**ఖాతా → గోప్యత** నుండి మీరు మీ డేటాను డౌన్‌లోడ్ చేసుకోవచ్చు, దాన్ని తొలగించమని అడగవచ్చు, ఐచ్ఛిక ప్రొఫైల్‌లకు ఇచ్చిన సమ్మతిని ఉపసంహరించుకోవచ్చు మరియు నోటిఫికేషన్ ప్రాధాన్యతలను మార్చుకోవచ్చు.

## అనలిటిక్స్
పేర్లు, జనన వివరాలు, గోత్రం, చిరునామాలు, ప్రశ్నలు లేదా ఫైళ్లను మేము అనలిటిక్స్ సాధనాలకు పంపము.
MD,
                    'approved' => true,
                ]],
            ],
            [
                'type' => 'cancellation_refunds', 'slug' => 'cancellation-refunds', 'title' => 'Cancellation and refunds',
                'summary' => 'Full refund up to 72 hours before, 50% up to 24 hours before. Provider cancellations are always refunded in full.',
                'rules' => ['tiers' => [
                    ['hours_before' => 72, 'refund_percent' => 100, 'label' => 'Full refund when cancelled at least 72 hours before the start.'],
                    ['hours_before' => 24, 'refund_percent' => 50, 'label' => '50% refund when cancelled between 24 and 72 hours before the start.'],
                    ['hours_before' => 0, 'refund_percent' => 0, 'label' => 'No refund inside 24 hours of the start, except where the provider cancels or does not attend.'],
                ]],
                'body' => <<<'MD'
## Before you pay
You can withdraw a request or let an offer expire at any time. Nothing is charged until you accept an exact offer and the payment is verified.

## If you cancel a confirmed booking
| When you cancel | Refund |
| --- | --- |
| 72 hours or more before the start | 100% |
| 24–72 hours before the start | 50% |
| Less than 24 hours before the start | Not refundable |

The estimate on the cancellation screen uses the policy version you accepted with your offer.

## If the provider cancels or does not attend
You choose either an alternative time or provider that you accept, or a **full refund**. We never substitute a provider without your consent.

## Rescheduling
You can ask to reschedule up to 24 hours before the start. Your original time stays reserved until a new time is confirmed.

## How refunds are paid
Refunds return to the original payment method after a finance approval. Your account shows the amount, reference and status. Bank settlement times depend on your bank and the payment gateway.

## Payment problems
If money was taken but your booking did not confirm, do not pay again — the booking shows **Paid – needs resolution** and our team will rebook or refund you.
MD,
                'translations' => ['te' => [
                    'title' => 'రద్దు మరియు వాపసు',
                    'summary' => 'ప్రారంభానికి 72 గంటల ముందు వరకు పూర్తి వాపసు, 24 గంటల ముందు వరకు 50%. సేవాదాత రద్దు చేస్తే ఎల్లప్పుడూ పూర్తి వాపసు.',
                    'body' => <<<'MD'
## మీరు చెల్లించే ముందు
మీరు ఎప్పుడైనా అభ్యర్థనను ఉపసంహరించుకోవచ్చు లేదా ఆఫర్ గడువు ముగిసేలా వదిలేయవచ్చు. మీరు ఖచ్చితమైన ఆఫర్‌ను అంగీకరించి, చెల్లింపు ధృవీకరించబడే వరకు ఏదీ వసూలు చేయబడదు.

## నిర్ధారించిన బుకింగ్‌ను మీరు రద్దు చేస్తే
| మీరు ఎప్పుడు రద్దు చేస్తారు | వాపసు |
| --- | --- |
| ప్రారంభానికి 72 గంటలు లేదా అంతకంటే ముందు | 100% |
| ప్రారంభానికి 24–72 గంటల ముందు | 50% |
| ప్రారంభానికి 24 గంటల కంటే తక్కువ సమయం ముందు | వాపసు ఉండదు |

రద్దు స్క్రీన్‌లో చూపే అంచనా, మీ ఆఫర్‌తో మీరు అంగీకరించిన విధాన వెర్షన్‌ను ఉపయోగిస్తుంది.

## సేవాదాత రద్దు చేస్తే లేదా హాజరు కాకపోతే
మీరు అంగీకరించే మరో సమయం లేదా సేవాదాత, లేదా **పూర్తి వాపసు** — వీటిలో ఒకదాన్ని మీరే ఎంచుకుంటారు. మీ సమ్మతి లేకుండా మేము ఎప్పుడూ సేవాదాతను మార్చము.

## సమయం మార్పు (రీషెడ్యూల్)
ప్రారంభానికి 24 గంటల ముందు వరకు సమయం మార్చమని మీరు అడగవచ్చు. కొత్త సమయం నిర్ధారించబడే వరకు మీ అసలు సమయం రిజర్వ్‌లోనే ఉంటుంది.

## వాపసులు ఎలా చెల్లించబడతాయి
ఆర్థిక ఆమోదం తర్వాత వాపసులు అసలు చెల్లింపు పద్ధతికే తిరిగి వెళ్తాయి. మీ ఖాతాలో మొత్తం, రిఫరెన్స్ మరియు స్థితి కనిపిస్తాయి. బ్యాంక్ సెటిల్‌మెంట్ సమయం మీ బ్యాంక్ మరియు చెల్లింపు గేట్‌వేపై ఆధారపడి ఉంటుంది.

## చెల్లింపు సమస్యలు
డబ్బు కట్ అయినా మీ బుకింగ్ నిర్ధారణ కాకపోతే, మళ్లీ చెల్లించవద్దు — బుకింగ్‌లో **చెల్లించబడింది – పరిష్కారం అవసరం** అని కనిపిస్తుంది, మా బృందం మీకు మళ్లీ బుక్ చేస్తుంది లేదా వాపసు ఇస్తుంది.
MD,
                    'approved' => true,
                ]],
            ],
            [
                'type' => 'cookies', 'slug' => 'cookies', 'title' => 'Cookies',
                'summary' => 'We use essential cookies only, plus remembered language, city and theme choices.',
                'body' => <<<'MD'
## Essential cookies
- **Session and security:** keep you signed in and protect forms (session, XSRF-TOKEN).

## Preference cookies
- **locale** — the language you chose.
- **city** — the city you chose for availability and Panchangam.
- **appearance** — dark or light theme.

## Analytics
Optional analytics are off unless you allow them. We never send sensitive booking details to analytics.
MD,
                'translations' => ['te' => [
                    'title' => 'కుకీలు',
                    'summary' => 'మేము అవసరమైన కుకీలను మాత్రమే, అలాగే మీరు ఎంచుకున్న భాష, నగరం మరియు థీమ్‌ను గుర్తుంచుకునే కుకీలను ఉపయోగిస్తాము.',
                    'body' => <<<'MD'
## అవసరమైన కుకీలు
- **సెషన్ మరియు భద్రత:** మిమ్మల్ని సైన్ ఇన్‌లో ఉంచుతాయి మరియు ఫారమ్‌లను రక్షిస్తాయి (session, XSRF-TOKEN).

## ప్రాధాన్యత కుకీలు
- **locale** — మీరు ఎంచుకున్న భాష.
- **city** — లభ్యత మరియు పంచాంగం కోసం మీరు ఎంచుకున్న నగరం.
- **appearance** — డార్క్ లేదా లైట్ థీమ్.

## అనలిటిక్స్
మీరు అనుమతిస్తే తప్ప ఐచ్ఛిక అనలిటిక్స్ ఆఫ్‌లోనే ఉంటాయి. సున్నితమైన బుకింగ్ వివరాలను మేము ఎప్పుడూ అనలిటిక్స్‌కు పంపము.
MD,
                    'approved' => true,
                ]],
            ],
        ];

        foreach ($policies as $policy) {
            PolicyVersion::updateOrCreate(['slug' => $policy['slug'], 'version' => 1], array_merge($policy, [
                'status' => 'published',
                'effective_at' => now()->subMonth(),
                'approved_by' => $approver?->id,
                'approved_at' => now()->subMonth(),
                'created_by' => $approver?->id,
            ]));
        }
    }
}
