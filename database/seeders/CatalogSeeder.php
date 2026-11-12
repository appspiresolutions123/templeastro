<?php

namespace Database\Seeders;

use App\Enums\PricingType;
use App\Enums\ProviderType;
use App\Enums\ServiceDomain;
use App\Enums\SlotStatus;
use App\Enums\VerificationStatus;
use App\Models\AvailabilitySlot;
use App\Models\City;
use App\Models\PolicyVersion;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    /**
     * Curated demo catalog: categories, approved providers, offers and availability.
     * Provider names are fictional demo profiles.
     */
    public function run(): void
    {
        $city = City::query()->pluck('id', 'slug');
        $policy = PolicyVersion::current('cancellation-refunds');
        $verifier = User::where('email', 'admin@templeastro.test')->first();

        $categories = $this->categories();
        $providers = $this->providers($city->all(), $verifier?->id);
        $services = $this->services($categories, $city->all(), $policy?->id);

        $links = [
            'ganapathi-homam' => ['venkata-ramana-sarma', 'subrahmanya-avadhani', 'raghava-deekshitulu'],
            'satyanarayana-vratham' => ['venkata-ramana-sarma', 'subrahmanya-avadhani', 'raghava-deekshitulu', 'phanindra-sastry'],
            'gruhapravesam' => ['venkata-ramana-sarma', 'raghava-deekshitulu'],
            'rudrabhishekam' => ['subrahmanya-avadhani', 'phanindra-sastry'],
            'navagraha-shanti' => ['raghava-deekshitulu', 'subrahmanya-avadhani'],
            'lakshmi-kubera-puja-online' => ['phanindra-sastry', 'venkata-ramana-sarma'],
            'annaprasana' => ['venkata-ramana-sarma', 'phanindra-sastry'],
            'namakaranam' => ['phanindra-sastry', 'raghava-deekshitulu'],
            'vahana-puja' => ['phanindra-sastry'],
            'birth-chart-consultation' => ['sarada-devi-jyotishi', 'kiran-kumar-siddhanti', 'mythili-raghavan'],
            'career-and-education-guidance' => ['kiran-kumar-siddhanti', 'mythili-raghavan'],
            'marriage-compatibility-consultation' => ['sarada-devi-jyotishi', 'mythili-raghavan'],
            'muhurtham-consultation' => ['sarada-devi-jyotishi', 'kiran-kumar-siddhanti'],
            'residential-vastu-online-review' => ['anirudh-vastu', 'bhavani-shankar-vastu'],
            'residential-vastu-site-visit' => ['anirudh-vastu', 'bhavani-shankar-vastu'],
            'commercial-vastu-consultation' => ['bhavani-shankar-vastu'],
            'plot-selection-consultation' => ['anirudh-vastu', 'bhavani-shankar-vastu'],
        ];

        foreach ($links as $serviceSlug => $providerSlugs) {
            $services[$serviceSlug]->providers()->syncWithoutDetaching(
                collect($providerSlugs)->map(fn ($slug) => $providers[$slug]->id)->all()
            );
        }

        $this->slots($providers);
    }

    /**
     * @return array<string, ServiceCategory>
     */
    private function categories(): array
    {
        $rows = [
            [ServiceDomain::Pooja, 'Homams', 'homams', 'Fire rituals such as Ganapathi and Navagraha homams.', 'flame', 'హోమాలు', 'గణపతి హోమం, నవగ్రహ హోమం వంటి హోమ కార్యక్రమాలు.'],
            [ServiceDomain::Pooja, 'Vratams & family pujas', 'vratams', 'Household observances such as Satyanarayana Vratham.', 'sparkles', 'వ్రతాలు', 'సత్యనారాయణ వ్రతం వంటి గృహ ఆచారాలు.'],
            [ServiceDomain::Pooja, 'Life-cycle samskaras', 'samskaras', 'Naming, first-feeding and other milestone ceremonies.', 'baby', 'సంస్కారాలు', 'నామకరణం, అన్నప్రాశన మరియు ఇతర జీవిత ఘట్టాల వేడుకలు.'],
            [ServiceDomain::Pooja, 'Home & new beginnings', 'new-beginnings', 'Gruhapravesam, vehicle puja and new ventures.', 'house', 'గృహ ప్రవేశం', 'గృహప్రవేశం, వాహన పూజ మరియు కొత్త ప్రారంభాలు.'],
            [ServiceDomain::Pooja, 'Abhishekams', 'abhishekams', 'Abhishekam rituals for Shiva and other deities.', 'droplets', 'అభిషేకాలు', 'శివునికి మరియు ఇతర దేవతలకు అభిషేకాలు.'],
            [ServiceDomain::Astrology, 'Birth chart readings', 'birth-chart', 'Human-led readings of your birth chart.', 'orbit', 'జాతక విశ్లేషణ', 'జ్యోతిష్కులు స్వయంగా చేసే మీ జాతక చక్ర విశ్లేషణ.'],
            [ServiceDomain::Astrology, 'Life guidance', 'guidance', 'Career, education and family guidance sessions.', 'compass', 'మార్గదర్శనం', 'వృత్తి, విద్య మరియు కుటుంబ విషయాలపై మార్గదర్శన సెషన్లు.'],
            [ServiceDomain::Astrology, 'Muhurtham & marriage', 'muhurtham', 'Consultations about auspicious timing and compatibility.', 'calendar-heart', 'ముహూర్తం', 'శుభ ముహూర్తాలు మరియు వివాహ పొంతనపై సంప్రదింపులు.'],
            [ServiceDomain::Vastu, 'Residential', 'residential', 'Homes, apartments and villas.', 'home', 'గృహ వాస్తు', 'ఇళ్లు, అపార్ట్‌మెంట్లు మరియు విల్లాలు.'],
            [ServiceDomain::Vastu, 'Commercial', 'commercial', 'Shops, offices and small businesses.', 'building-2', 'వ్యాపార వాస్తు', 'దుకాణాలు, కార్యాలయాలు మరియు చిన్న వ్యాపారాలు.'],
            [ServiceDomain::Vastu, 'Plots & new construction', 'plots', 'Plot selection and plans before you build.', 'map', 'స్థల వాస్తు', 'నిర్మాణానికి ముందు స్థల ఎంపిక మరియు ప్లాన్‌లు.'],
        ];

        $out = [];

        foreach ($rows as $i => [$domain, $name, $slug, $description, $icon, $teName, $teDescription]) {
            $category = ServiceCategory::firstOrNew(['domain' => $domain, 'slug' => $slug]);
            $category->fill(['name' => $name, 'description' => $description, 'icon' => $icon, 'sort' => $i]);
            $category->translations = $this->withTelugu($category->translations, ['name' => $teName, 'description' => $teDescription]);
            $category->save();

            $out[$domain->value.'.'.$slug] = $category;
        }

        return $out;
    }

    /**
     * @param  array<string, int>  $city
     * @return array<string, Provider>
     */
    private function providers(array $city, ?int $verifierId): array
    {
        $rows = [
            ['venkata-ramana-sarma', ProviderType::Priest, 'Venkata Ramana Sarma', 'Smarta purohit for homams, vratams and gruhapravesam', 'hyderabad', ['hyderabad'], ['Telugu', 'Sanskrit', 'English'], ['Ganapathi Homam', 'Satyanarayana Vratham', 'Gruhapravesam'], ['Smarta'], 22, ['home', 'online'], '#2F6BFF',
                'Trained at a Veda patashala in Vijayawada and has performed household rituals across Hyderabad for over two decades. Explains each step in simple Telugu or English so families can follow along.'],
            ['subrahmanya-avadhani', ProviderType::Priest, 'Subrahmanya Avadhani', 'Krishna Yajurveda scholar — homams and abhishekams', 'hyderabad', ['hyderabad'], ['Telugu', 'Sanskrit'], ['Rudrabhishekam', 'Navagraha Shanti', 'Ganapathi Homam'], ['Smarta', 'Shaiva'], 28, ['home'], '#E5383B',
                'Completed Krishna Yajurveda adhyayanam and specialises in Rudram chanting and fire rituals. Prefers early-morning muhurthams and brings a trained assistant for larger homams.'],
            ['raghava-deekshitulu', ProviderType::Priest, 'Raghava Deekshitulu', 'Vaishnava agama rituals and Satyanarayana Vratham', 'vijayawada', ['vijayawada', 'hyderabad'], ['Telugu', 'Sanskrit', 'Tamil'], ['Satyanarayana Vratham', 'Navagraha Shanti'], ['Sri Vaishnava'], 18, ['home', 'online'], '#FFC83D',
                'From a family of temple archakas, he performs Vaishnava household rituals following Pancharatra practice and can conduct online sankalpam for families abroad.'],
            ['phanindra-sastry', ProviderType::Priest, 'Phanindra Sastry', 'Samskaras and online family pujas', 'visakhapatnam', ['visakhapatnam'], ['Telugu', 'English', 'Hindi'], ['Namakaranam', 'Annaprasana', 'Vahana Puja'], ['Smarta'], 11, ['home', 'online'], '#7C5CFF',
                'Known for patient, family-friendly samskara ceremonies. Shares a printable samagri list in advance and conducts online pujas with clear camera guidance.'],
            ['sarada-devi-jyotishi', ProviderType::Astrologer, 'Sarada Devi', 'Parashari jyotisha — birth charts and muhurtham', 'hyderabad', [], ['Telugu', 'English'], ['Birth chart', 'Muhurtham', 'Marriage compatibility'], ['Parashari'], 19, ['online', 'phone'], '#FFC83D',
                'Studied jyotisha under a traditional guru and holds a postgraduate diploma in astrology. Focuses on calm, practical guidance and never recommends paid remedies.'],
            ['kiran-kumar-siddhanti', ProviderType::Astrologer, 'Kiran Kumar Siddhanti', 'Career and education guidance with KP and Parashari methods', 'vijayawada', [], ['Telugu', 'Hindi', 'English'], ['Career', 'Education', 'Muhurtham'], ['KP', 'Parashari'], 14, ['online', 'phone'], '#2F6BFF',
                'An engineer turned astrologer who helps students and professionals think through choices. Sessions are structured around your questions with a written summary on request.'],
            ['mythili-raghavan', ProviderType::Astrologer, 'Mythili Raghavan', 'Family, relationships and life transitions', 'bengaluru', [], ['Tamil', 'English', 'Telugu'], ['Relationships', 'Birth chart', 'Life transitions'], ['Parashari', 'Nadi references'], 16, ['online'], '#E5383B',
                'Combines traditional chart reading with a counselling-informed listening style. She is clear about what astrology can and cannot tell you.'],
            ['anirudh-vastu', ProviderType::VastuExpert, 'Anirudh Vastu Consultancy', 'Residential Vastu reviews and plot selection', 'hyderabad', ['hyderabad'], ['Telugu', 'English', 'Hindi'], ['Apartments', 'Independent houses', 'Plot selection'], ['Vastu Shastra'], 12, ['online', 'on_site'], '#2F6BFF',
                'A civil engineer and Vastu consultant who reviews plans before construction and suggests practical, non-structural adjustments for existing homes.'],
            ['bhavani-shankar-vastu', ProviderType::VastuExpert, 'Bhavani Shankar', 'Commercial and residential Vastu with site visits', 'vijayawada', ['vijayawada', 'hyderabad'], ['Telugu', 'English'], ['Shops & offices', 'Villas', 'New construction'], ['Vastu Shastra'], 20, ['online', 'on_site'], '#FFC83D',
                'Has consulted on homes and small businesses across Andhra Pradesh and Telangana. Provides a written summary with a room-by-room observation table.'],
        ];

        $out = [];
        $telugu = $this->teluguProviders();

        foreach ($rows as [$slug, $type, $name, $headline, $home, $serviceCities, $languages, $specs, $traditions, $years, $modes, $accent, $bio]) {
            $out[$slug] = Provider::firstOrNew(['slug' => $slug]);
            $out[$slug]->fill([
                'type' => $type,
                'name' => $name,
                'headline' => $headline,
                'bio' => $bio,
                'languages' => $languages,
                'specializations' => $specs,
                'traditions' => $traditions,
                'credentials' => [
                    ['label' => 'Identity verified', 'detail' => 'Government ID checked in person'],
                    ['label' => 'Training reference', 'detail' => $type === ProviderType::Priest ? 'Patashala or guru reference confirmed by phone' : 'Course certificate and two client references reviewed'],
                ],
                'experience_years' => $years,
                'city_id' => $city[$home] ?? null,
                'service_city_ids' => collect($serviceCities)->map(fn ($c) => $city[$c] ?? null)->filter()->values()->all(),
                'delivery_modes' => $modes,
                'accent' => $accent,
                'verification_status' => VerificationStatus::Approved,
                'verification_scope' => 'Identity, training references and service areas verified. Spiritual outcomes are not verified or guaranteed.',
                'verification_method' => 'Document review, reference calls and a supervised trial booking',
                'verified_by' => $verifierId,
                'verified_at' => now()->subMonths(2),
                'verification_expires_at' => now()->addMonths(10),
                'consent_recorded_at' => now()->subMonths(2),
                'contact_email' => $slug.'@providers.templeastro.test',
                'contact_phone' => '+91 90000 '.str_pad((string) crc32($slug) % 100000, 5, '0', STR_PAD_LEFT),
                'is_published' => true,
            ]);
            $out[$slug]->translations = $this->withTelugu($out[$slug]->translations, [
                ...$telugu[$slug],
                'traditions' => $this->teluguTraditions($traditions),
                'credentials' => [
                    ['label' => 'గుర్తింపు ధృవీకరించబడింది', 'detail' => 'ప్రభుత్వ గుర్తింపు పత్రాన్ని నేరుగా పరిశీలించాం'],
                    ['label' => 'శిక్షణ వివరాల ధృవీకరణ', 'detail' => $type === ProviderType::Priest ? 'పాఠశాల లేదా గురువుల నుంచి ఫోన్ ద్వారా ధృవీకరణ పొందాం' : 'కోర్సు సర్టిఫికెట్ మరియు ఇద్దరు క్లయింట్ల సిఫార్సులను పరిశీలించాం'],
                ],
                'verification_scope' => 'గుర్తింపు, శిక్షణ వివరాలు మరియు సేవా ప్రాంతాలు ధృవీకరించబడ్డాయి. ఆధ్యాత్మిక ఫలితాలు ధృవీకరించబడవు, వాటికి హామీ ఇవ్వబడదు.',
                'verification_method' => 'పత్రాల పరిశీలన, సిఫార్సుదారులతో ఫోన్ సంభాషణలు మరియు పర్యవేక్షణలో ఒక ట్రయల్ బుకింగ్',
            ]);
            $out[$slug]->save();
        }

        $out['pending-priest'] = Provider::firstOrNew(['slug' => 'srinath-acharya']);
        $out['pending-priest']->fill([
            'type' => ProviderType::Priest,
            'name' => 'Srinath Acharya',
            'headline' => 'Madhva tradition purohit (onboarding)',
            'bio' => 'Onboarding in progress.',
            'languages' => ['Kannada', 'Telugu', 'Sanskrit'],
            'specializations' => ['Satyanarayana Vratham'],
            'traditions' => ['Madhva'],
            'experience_years' => 9,
            'city_id' => $city['hyderabad'] ?? null,
            'service_city_ids' => [$city['hyderabad'] ?? null],
            'delivery_modes' => ['home'],
            'verification_status' => VerificationStatus::InReview,
            'evidence_notes' => 'ID received. Awaiting patashala reference call.',
            'is_published' => false,
        ]);
        $out['pending-priest']->translations = $this->withTelugu($out['pending-priest']->translations, [
            ...$telugu['srinath-acharya'],
            'traditions' => $this->teluguTraditions(['Madhva']),
        ]);
        $out['pending-priest']->save();

        return $out;
    }

    /**
     * Approved Telugu profile copy for each demo provider; list fields keep the English order.
     *
     * @return array<string, array{name: string, headline: string, bio: string, specializations: list<string>}>
     */
    private function teluguProviders(): array
    {
        return [
            'venkata-ramana-sarma' => [
                'name' => 'వెంకట రమణ శర్మ',
                'headline' => 'హోమాలు, వ్రతాలు మరియు గృహప్రవేశాలకు స్మార్త పురోహితులు',
                'bio' => 'విజయవాడలోని వేద పాఠశాలలో శిక్షణ పొందారు. రెండు దశాబ్దాలకు పైగా హైదరాబాద్ అంతటా గృహ పూజా కార్యక్రమాలు నిర్వహిస్తున్నారు. కుటుంబ సభ్యులు అనుసరించగలిగేలా ప్రతి ఘట్టాన్ని సరళమైన తెలుగులో లేదా ఇంగ్లీషులో వివరిస్తారు.',
                'specializations' => ['గణపతి హోమం', 'సత్యనారాయణ వ్రతం', 'గృహప్రవేశం'],
            ],
            'subrahmanya-avadhani' => [
                'name' => 'సుబ్రహ్మణ్య అవధాని',
                'headline' => 'కృష్ణ యజుర్వేద పండితులు — హోమాలు మరియు అభిషేకాలు',
                'bio' => 'కృష్ణ యజుర్వేద అధ్యయనం పూర్తి చేశారు. రుద్ర పారాయణం మరియు హోమాలలో ప్రత్యేక నైపుణ్యం కలవారు. తెల్లవారుజాము ముహూర్తాలను ఇష్టపడతారు; పెద్ద హోమాలకు శిక్షణ పొందిన సహాయకుడిని వెంట తీసుకువస్తారు.',
                'specializations' => ['రుద్రాభిషేకం', 'నవగ్రహ శాంతి', 'గణపతి హోమం'],
            ],
            'raghava-deekshitulu' => [
                'name' => 'రాఘవ దీక్షితులు',
                'headline' => 'వైష్ణవ ఆగమ పూజలు మరియు సత్యనారాయణ వ్రతం',
                'bio' => 'ఆలయ అర్చకుల కుటుంబానికి చెందినవారు. పాంచరాత్ర పద్ధతిలో వైష్ణవ గృహ పూజలు నిర్వహిస్తారు; విదేశాల్లో ఉన్న కుటుంబాలకు ఆన్‌లైన్‌లో సంకల్పం చేయించగలరు.',
                'specializations' => ['సత్యనారాయణ వ్రతం', 'నవగ్రహ శాంతి'],
            ],
            'phanindra-sastry' => [
                'name' => 'ఫణీంద్ర శాస్త్రి',
                'headline' => 'సంస్కారాలు మరియు ఆన్‌లైన్ కుటుంబ పూజలు',
                'bio' => 'ఓపికగా, కుటుంబమంతా సౌకర్యంగా పాల్గొనేలా సంస్కార కార్యక్రమాలు నిర్వహిస్తారని పేరు. ముద్రించుకోగలిగే పూజా సామగ్రి జాబితాను ముందుగానే పంపుతారు; కెమెరా ఎలా అమర్చాలో స్పష్టంగా చెబుతూ ఆన్‌లైన్ పూజలు నిర్వహిస్తారు.',
                'specializations' => ['నామకరణం', 'అన్నప్రాశన', 'వాహన పూజ'],
            ],
            'sarada-devi-jyotishi' => [
                'name' => 'శారదా దేవి',
                'headline' => 'పారాశరి జ్యోతిషం — జాతక చక్రాలు మరియు ముహూర్తం',
                'bio' => 'సంప్రదాయ గురువు వద్ద జ్యోతిషం అభ్యసించారు; జ్యోతిషంలో పోస్ట్‌గ్రాడ్యుయేట్ డిప్లొమా కలిగి ఉన్నారు. ప్రశాంతమైన, ఆచరణాత్మక మార్గదర్శనంపై దృష్టి పెడతారు; డబ్బు చెల్లించి చేయించుకోవాల్సిన పరిహారాలను ఎప్పుడూ సూచించరు.',
                'specializations' => ['జాతక చక్రం', 'ముహూర్తం', 'వివాహ పొంతన'],
            ],
            'kiran-kumar-siddhanti' => [
                'name' => 'కిరణ్ కుమార్ సిద్ధాంతి',
                'headline' => 'కేపీ మరియు పారాశరి పద్ధతులతో వృత్తి, విద్యా మార్గదర్శనం',
                'bio' => 'ఇంజనీర్ నుంచి జ్యోతిష్కులుగా మారారు. విద్యార్థులు, ఉద్యోగులు తమ ఎంపికలను ఆలోచించి నిర్ణయించుకోవడంలో సహాయపడతారు. సెషన్లు మీ ప్రశ్నల చుట్టూ సాగుతాయి; కోరితే లిఖిత సారాంశం ఇస్తారు.',
                'specializations' => ['వృత్తి', 'విద్య', 'ముహూర్తం'],
            ],
            'mythili-raghavan' => [
                'name' => 'మైథిలి రాఘవన్',
                'headline' => 'కుటుంబం, సంబంధాలు మరియు జీవితంలో మార్పులు',
                'bio' => 'సంప్రదాయ జాతక పరిశీలనకు కౌన్సెలింగ్ తరహాలో శ్రద్ధగా వినే శైలిని జోడిస్తారు. జ్యోతిషం ఏమి చెప్పగలదో, ఏమి చెప్పలేదో స్పష్టంగా తెలియజేస్తారు.',
                'specializations' => ['సంబంధాలు', 'జాతక చక్రం', 'జీవితంలో మార్పులు'],
            ],
            'anirudh-vastu' => [
                'name' => 'అనిరుధ్ వాస్తు కన్సల్టెన్సీ',
                'headline' => 'గృహ వాస్తు పరిశీలన మరియు స్థల ఎంపిక',
                'bio' => 'సివిల్ ఇంజనీర్ మరియు వాస్తు సలహాదారు. నిర్మాణానికి ముందే ప్లాన్‌లను పరిశీలిస్తారు; ఇప్పటికే ఉన్న ఇళ్లకు నిర్మాణ మార్పులు అవసరం లేని ఆచరణాత్మక సర్దుబాట్లు సూచిస్తారు.',
                'specializations' => ['అపార్ట్‌మెంట్లు', 'ఇండిపెండెంట్ ఇళ్లు', 'స్థల ఎంపిక'],
            ],
            'bhavani-shankar-vastu' => [
                'name' => 'భవానీ శంకర్',
                'headline' => 'స్థల సందర్శనతో వ్యాపార మరియు గృహ వాస్తు',
                'bio' => 'ఆంధ్రప్రదేశ్ మరియు తెలంగాణ అంతటా ఇళ్లు, చిన్న వ్యాపారాలకు వాస్తు సలహాలు అందించారు. ప్రతి గదికి సంబంధించిన పరిశీలనల పట్టికతో లిఖిత సారాంశం ఇస్తారు.',
                'specializations' => ['దుకాణాలు & కార్యాలయాలు', 'విల్లాలు', 'కొత్త నిర్మాణాలు'],
            ],
            'srinath-acharya' => [
                'name' => 'శ్రీనాథ్ ఆచార్య',
                'headline' => 'మాధ్వ సంప్రదాయ పురోహితులు (నమోదు ప్రక్రియలో)',
                'bio' => 'నమోదు ప్రక్రియ కొనసాగుతోంది.',
                'specializations' => ['సత్యనారాయణ వ్రతం'],
            ],
        ];
    }

    /**
     * Telugu names for the tradition labels, in the same order as the English list.
     *
     * @param  list<string>  $traditions
     * @return list<string>
     */
    private function teluguTraditions(array $traditions): array
    {
        $names = [
            'Smarta' => 'స్మార్త',
            'Shaiva' => 'శైవ',
            'Sri Vaishnava' => 'శ్రీ వైష్ణవ',
            'Madhva' => 'మాధ్వ',
            'Parashari' => 'పారాశరి',
            'KP' => 'కేపీ (కృష్ణమూర్తి పద్ధతి)',
            'Nadi references' => 'నాడీ గ్రంథ ఆధారాలు',
            'Vastu Shastra' => 'వాస్తు శాస్త్రం',
        ];

        return array_map(fn (string $tradition) => $names[$tradition] ?? $tradition, $traditions);
    }

    /**
     * Merge approved Telugu fields into a record's translations, keeping any other stored keys.
     *
     * @param  array<string, mixed>|null  $translations
     * @param  array<string, mixed>  $telugu
     * @return array<string, mixed>
     */
    private function withTelugu(?array $translations, array $telugu): array
    {
        $translations ??= [];
        $translations['te'] = [...($translations['te'] ?? []), ...$telugu, 'approved' => true];

        return $translations;
    }

    /**
     * @param  array<string, ServiceCategory>  $categories
     * @param  array<string, int>  $city
     * @return array<string, Service>
     */
    private function services(array $categories, array $city, ?int $policyId): array
    {
        $andhraTelangana = collect(['hyderabad', 'vijayawada', 'visakhapatnam'])->map(fn ($c) => $city[$c] ?? null)->filter()->values()->all();

        $rows = [
            // Poojas
            ['pooja.homams', 'Ganapathi Homam', 'Begin new ventures by invoking Lord Ganesha, remover of obstacles, through a sacred fire ritual.', ['home'], 150, 510000, PricingType::Fixed, true, '#FFC83D',
                ['Sankalpam with family names and gotra', 'Ganapathi puja and kalasha sthapana', 'Homam with Ganapathi moola mantra and modaka ahutis', 'Purnahuti, aarti and prasada distribution'],
                ['Clean space of about 6×6 ft with ventilation', 'Fast until the ritual if your tradition requires it', 'Keep fresh flowers, fruits and a lamp ready'],
                ['Purohit dakshina', 'Homa kundam and samidhas', 'Full samagri kit (ghee, havan materials, kumkum, turmeric)'], ['Flowers and fruits', 'Travel outside the service zone']],
            ['pooja.vratams', 'Satyanarayana Vratham', 'A beloved household vratam of Lord Satyanarayana for gratitude, new beginnings and family harmony.', ['home', 'online'], 120, 350000, PricingType::Fixed, true, '#2F6BFF',
                ['Ganapathi puja and sankalpam', 'Kalasha and navagraha puja', 'Satyanarayana puja with the five katha chapters', 'Aarti and distribution of prasadam (sheera)'],
                ['Prepare the prasadam (rava kesari/sheera) or ask us to include it', 'Arrange a wooden plank or table for the mandapam', 'Family members may join online if attending remotely'],
                ['Purohit dakshina', 'Puja samagri kit', 'Katha book (Telugu or Sanskrit)'], ['Prasadam ingredients', 'Flowers and banana leaves']],
            ['pooja.new-beginnings', 'Gruhapravesam', 'House-warming ceremony with Vastu puja, Ganapathi homam and the first entry at the chosen muhurtham.', ['home'], 240, null, PricingType::Quote, false, '#E5383B',
                ['Muhurtham confirmation with the family', 'Ganapathi puja, punyahavachanam and Vastu puja', 'Gho puja and threshold rituals where possible', 'Homam, milk boiling and first meal'],
                ['Share the muhurtham chosen by your family astrologer, if any', 'Arrange access to the house the night before', 'Keep a cow-and-calf visit optional — tell us if you want help arranging one'],
                ['Two purohits for the full ceremony', 'Homam materials and Vastu puja kit'], ['Cow puja arrangements', 'Catering', 'Decoration']],
            ['pooja.abhishekams', 'Rudrabhishekam', 'Abhishekam of Lord Shiva with Sri Rudram chanting, ideal on Mondays, Pradosham and Maha Shivaratri.', ['home'], 120, 450000, PricingType::Fixed, false, '#7C5CFF',
                ['Sankalpam', 'Ganapathi puja', 'Abhishekam with milk, curd, honey, ghee and water while chanting Rudram–Chamakam', 'Bilva archana and aarti'],
                ['A Shiva lingam or we bring a portable one', 'Arrange a tray to collect abhishekam water'],
                ['Purohit dakshina', 'Abhishekam dravyas and bilva leaves'], ['Silver or brass vessels']],
            ['pooja.homams', 'Navagraha Shanti', 'Puja and homam to the nine grahas performed according to your family tradition.', ['home'], 180, 650000, PricingType::Fixed, false, '#2F6BFF',
                ['Sankalpam', 'Navagraha avahanam with specific grains and cloths', 'Homam for each graha', 'Purnahuti and dana'],
                ['Keep the nine grains ready or ask us to include them', 'A separate area for the homa kundam'],
                ['Purohit dakshina', 'Navagraha samagri and homam materials'], ['Dana items']],
            ['pooja.vratams', 'Lakshmi Kubera Puja (online)', 'Live online Lakshmi Kubera puja for your family with sankalpam in your names — ideal during Deepavali and Fridays.', ['online'], 75, 280000, PricingType::Fixed, true, '#FFC83D',
                ['Online sankalpam with family names', 'Lakshmi Ashtottaram and Kubera puja', 'Aarti — join on video from anywhere'],
                ['Test your video link 15 minutes early', 'Keep a lamp and flowers ready at home to follow along'],
                ['Purohit dakshina', 'Live online session (approved meeting tool)'], ['Physical prasadam delivery']],
            ['pooja.samskaras', 'Annaprasana', "Baby's first-rice ceremony with blessings for health and nourishment.", ['home'], 90, 250000, PricingType::Fixed, false, '#E5383B',
                ['Ganapathi puja', 'Annaprasana sankalpam', 'Feeding of first rice (payasam)', 'Blessings and aarti'],
                ['Prepare payasam and the items for the baby to choose', 'Plan the ceremony around the baby\'s nap time'],
                ['Purohit dakshina', 'Puja samagri'], ['Food preparation']],
            ['pooja.samskaras', 'Namakaranam', 'Naming ceremony for your baby with the name whispered first by the parents.', ['home', 'online'], 75, 210000, PricingType::Fixed, false, '#7C5CFF',
                ['Ganapathi puja and punyahavachanam', 'Writing the name on rice', 'Naming and blessings'],
                ['Decide the name (we can explain naming traditions, not choose for you)', 'Keep a plate of rice and a gold ring or turmeric root'],
                ['Purohit dakshina', 'Puja samagri'], ['Name selection consultation']],
            ['pooja.new-beginnings', 'Vahana Puja', 'Blessing ceremony for a new two-wheeler or car.', ['home'], 45, 110000, PricingType::Fixed, false, '#2F6BFF',
                ['Ganapathi puja', 'Vahana puja with kumkum, turmeric and flowers', 'Lemon and coconut rituals'],
                ['Park the vehicle in an open area', 'Keep lemons and a coconut ready'],
                ['Purohit dakshina'], ['Garlands']],

            // Astrology
            ['astrology.birth-chart', 'Birth Chart Consultation', 'A 45-minute human reading of your birth chart covering your questions about life areas you choose.', ['online', 'phone'], 45, 150000, PricingType::Fixed, true, '#FFC83D',
                ['Share your birth details and up to three questions', 'Astrologer reviews your chart before the call', '45-minute live session', 'Optional written summary within 3 days'],
                ['Keep your questions specific', 'Birth time from a certificate is best; approximate time is accepted with limitations'],
                ['45-minute live session', 'Written summary (if selected by the astrologer package)'], ['Remedies or gemstone sales', 'Recording of the session']],
            ['astrology.guidance', 'Career and Education Guidance', 'A focused 30-minute session for students and professionals weighing choices.', ['online', 'phone'], 30, 110000, PricingType::Fixed, false, '#2F6BFF',
                ['Share your situation and options', '30-minute session', 'Action-oriented discussion'],
                ['List the options you are considering'],
                ['30-minute live session'], ['Guaranteed outcomes', 'Admissions or job placement']],
            ['astrology.muhurtham', 'Marriage Compatibility Consultation', 'A 60-minute human consultation on compatibility for both families, explained with care — not an automated score.', ['online'], 60, 210000, PricingType::Fixed, false, '#E5383B',
                ['Share both birth details with permission', 'Astrologer prepares in advance', '60-minute session with the family'],
                ['Have permission from both people to share their details'],
                ['60-minute live session'], ['Automated matching scores']],
            ['astrology.muhurtham', 'Muhurtham Consultation', 'Talk through auspicious dates for a ceremony with an astrologer. Dates are suggested by a person, not computed by Temple Astro.', ['online', 'phone'], 30, 90000, PricingType::Fixed, false, '#7C5CFF',
                ['Share the event type and the window you are considering', '30-minute session', 'Written list of suggested dates'],
                ['Know the date range and any family constraints'],
                ['30-minute session', 'Written list of suggested dates'], ['Booking of the ceremony itself']],

            // Vastu
            ['vastu.residential', 'Residential Vastu — Online Review', 'An expert reviews your floor plan and discusses observations with you on a video call.', ['online'], 60, 350000, PricingType::Fixed, true, '#2F6BFF',
                ['Upload your floor plan (PDF/JPG/PNG)', 'Mark the north direction and main entrance', 'Expert review before the call', '60-minute video consultation', 'Written summary within 5 days'],
                ['Have a clear floor plan with dimensions', 'Know which side the main door faces'],
                ['Plan review', '60-minute video call', 'Written summary with room-by-room observations'], ['Structural engineering advice', 'Renovation or remedy products']],
            ['vastu.residential', 'Residential Vastu — Site Visit', 'An on-site walkthrough of your home with a written summary. Price depends on size and travel.', ['on_site'], 120, null, PricingType::Quote, false, '#FFC83D',
                ['Check postcode coverage', 'Operator confirms scope and travel fee', 'On-site walkthrough with compass reading', 'Written summary within 7 days'],
                ['Ensure access to all rooms', 'Keep any plans or drawings ready'],
                ['On-site visit', 'Written summary'], ['Structural certification', 'Remedy products']],
            ['vastu.commercial', 'Commercial Vastu Consultation', 'Vastu consultation for shops, offices and small businesses — online or on-site.', ['online', 'on_site'], 90, null, PricingType::Quote, false, '#E5383B',
                ['Share business type, size and plan', 'Operator confirms scope and fee', 'Consultation', 'Written summary'],
                ['Share layout and seating plan if available'],
                ['Consultation', 'Written summary'], ['Interior design services']],
            ['vastu.plots', 'Plot Selection Consultation', 'Compare up to three plots before you buy, using layout copies and directions.', ['online'], 45, 250000, PricingType::Fixed, false, '#7C5CFF',
                ['Upload layout copies for up to three plots', 'Mark road directions', '45-minute video consultation'],
                ['Have the layout copy and road facing for each plot'],
                ['45-minute consultation', 'Short written comparison'], ['Legal or title verification']],
        ];

        $out = [];
        $telugu = $this->teluguServices();

        foreach ($rows as [$categoryKey, $title, $summary, $modes, $minutes, $price, $pricing, $featured, $accent, $steps, $prep, $inclusions, $exclusions]) {
            $category = $categories[$categoryKey];
            $slug = Str::slug($title === 'Lakshmi Kubera Puja (online)' ? 'lakshmi-kubera-puja-online' : $title);
            $domain = $category->domain;
            $te = $telugu[$slug];

            $out[$slug] = Service::firstOrNew(['slug' => $slug]);
            $out[$slug]->fill([
                'domain' => $domain,
                'service_category_id' => $category->id,
                'title' => $title,
                'summary' => $summary,
                'description' => $summary.' '.match ($domain) {
                    ServiceDomain::Pooja => 'Our operations team confirms the purohit, exact time and every fee before you pay. Rituals follow the tradition you select; ask us if your family follows a specific practice.',
                    ServiceDomain::Astrology => 'Sessions are scheduled appointments with a verified astrologer, not instant chat. Spiritual guidance does not guarantee outcomes and does not replace medical, legal or financial advice.',
                    ServiceDomain::Vastu => 'Consultations are human assessments. They do not include structural engineering certification and do not guarantee property, health or financial results.',
                },
                'steps' => $steps,
                'preparation' => $prep,
                'inclusions' => $inclusions,
                'exclusions' => $exclusions,
                'materials' => $domain === ServiceDomain::Pooja ? $inclusions : null,
                'deliverables' => $domain === ServiceDomain::Pooja ? null : $inclusions,
                'limitations' => match ($domain) {
                    ServiceDomain::Pooja => 'Auspicious dates are not computed by Temple Astro. A requested date is confirmed only after a provider accepts.',
                    ServiceDomain::Astrology => 'No automated predictions, Kundali generation, per-minute billing or session recording.',
                    ServiceDomain::Vastu => 'No automated compass analysis, Vastu score or structural certification.',
                },
                'delivery_modes' => $modes,
                'languages' => $domain === ServiceDomain::Pooja ? ['Telugu', 'Sanskrit', 'English'] : ['Telugu', 'English', 'Hindi'],
                'tradition' => $domain === ServiceDomain::Pooja ? 'Smarta / Vaishnava (selectable)' : null,
                'duration_minutes' => $minutes,
                'capacity' => 1,
                'lead_time_hours' => $domain === ServiceDomain::Pooja ? 72 : 24,
                'pricing_type' => $pricing,
                'price_minor' => $price,
                'currency' => 'INR',
                'price_note' => $pricing === PricingType::Quote ? 'Quote after review' : null,
                'assignment_model' => 'assigned',
                'accepts_attachments' => $domain === ServiceDomain::Vastu,
                'requires_birth_details' => $domain === ServiceDomain::Astrology,
                'service_city_ids' => $andhraTelangana,
                'policy_version_id' => $policyId,
                'status' => 'published',
                'is_featured' => $featured,
                'accent' => $accent,
            ]);
            $out[$slug]->translations = $this->withTelugu($out[$slug]->translations, [
                'title' => $te['title'],
                'summary' => $te['summary'],
                'description' => $te['summary'].' '.match ($domain) {
                    ServiceDomain::Pooja => 'మీరు చెల్లించే ముందే మా ఆపరేషన్స్ బృందం పురోహితులు, ఖచ్చితమైన సమయం మరియు ప్రతి రుసుమును నిర్ధారిస్తుంది. మీరు ఎంచుకున్న సంప్రదాయం ప్రకారం పూజలు జరుగుతాయి; మీ కుటుంబం ఏదైనా ప్రత్యేక ఆచారాన్ని పాటిస్తే మమ్మల్ని అడగండి.',
                    ServiceDomain::Astrology => 'సెషన్లు ధృవీకరించబడిన జ్యోతిష్కులతో ముందుగా నిర్ణయించిన అపాయింట్‌మెంట్లు, తక్షణ చాట్ కాదు. ఆధ్యాత్మిక మార్గదర్శనం ఫలితాలకు హామీ ఇవ్వదు; వైద్య, న్యాయ లేదా ఆర్థిక సలహాలకు ప్రత్యామ్నాయం కాదు.',
                    ServiceDomain::Vastu => 'సంప్రదింపులు నిపుణులు స్వయంగా చేసే అంచనాలు. వీటిలో స్ట్రక్చరల్ ఇంజనీరింగ్ ధృవీకరణ ఉండదు; ఆస్తి, ఆరోగ్యం లేదా ఆర్థిక ఫలితాలకు హామీ ఉండదు.',
                },
                'steps' => $te['steps'],
                'preparation' => $te['preparation'],
                'inclusions' => $te['inclusions'],
                'exclusions' => $te['exclusions'],
                'materials' => $domain === ServiceDomain::Pooja ? $te['inclusions'] : null,
                'deliverables' => $domain === ServiceDomain::Pooja ? null : $te['inclusions'],
                'limitations' => match ($domain) {
                    ServiceDomain::Pooja => 'శుభ తేదీలను టెంపుల్ ఆస్ట్రో లెక్కించదు. మీరు కోరిన తేదీ పురోహితులు అంగీకరించిన తర్వాతే నిర్ధారణ అవుతుంది.',
                    ServiceDomain::Astrology => 'ఆటోమేటెడ్ జోస్యాలు, కుండలి తయారీ, నిమిషానికి చొప్పున బిల్లింగ్ లేదా సెషన్ రికార్డింగ్ ఉండవు.',
                    ServiceDomain::Vastu => 'ఆటోమేటెడ్ దిక్సూచి విశ్లేషణ, వాస్తు స్కోరు లేదా స్ట్రక్చరల్ ధృవీకరణ ఉండవు.',
                },
            ]);
            $out[$slug]->save();

            $out[$slug]->versions()->firstOrCreate(['version' => 1], ['snapshot' => $out[$slug]->snapshot()]);
        }

        return $out;
    }

    /**
     * Approved Telugu copy for each demo offer; list fields mirror the English lists item for item.
     *
     * @return array<string, array{title: string, summary: string, steps: list<string>, preparation: list<string>, inclusions: list<string>, exclusions: list<string>}>
     */
    private function teluguServices(): array
    {
        return [
            'ganapathi-homam' => [
                'title' => 'గణపతి హోమం',
                'summary' => 'విఘ్నాలను తొలగించే శ్రీ గణేశుని పవిత్ర హోమం ద్వారా ఆవాహన చేసి కొత్త పనులను ప్రారంభించండి.',
                'steps' => ['కుటుంబ సభ్యుల పేర్లు, గోత్రంతో సంకల్పం', 'గణపతి పూజ మరియు కలశ స్థాపన', 'గణపతి మూల మంత్రంతో, మోదకాల ఆహుతులతో హోమం', 'పూర్ణాహుతి, హారతి మరియు ప్రసాద వితరణ'],
                'preparation' => ['గాలి, వెలుతురు ఉండే సుమారు 6×6 అడుగుల శుభ్రమైన స్థలం', 'మీ సంప్రదాయం ప్రకారం అవసరమైతే పూజ పూర్తయ్యే వరకు ఉపవాసం ఉండండి', 'తాజా పువ్వులు, పండ్లు మరియు దీపం సిద్ధంగా ఉంచండి'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'హోమ కుండం మరియు సమిధలు', 'పూర్తి పూజా సామగ్రి కిట్ (నెయ్యి, హోమ ద్రవ్యాలు, కుంకుమ, పసుపు)'],
                'exclusions' => ['పువ్వులు మరియు పండ్లు', 'సేవా ప్రాంతం వెలుపల ప్రయాణం'],
            ],
            'satyanarayana-vratham' => [
                'title' => 'సత్యనారాయణ వ్రతం',
                'summary' => 'కృతజ్ఞత, శుభారంభాలు మరియు కుటుంబ సామరస్యం కోసం ఇంటింటా ఆచరించే ప్రియమైన శ్రీ సత్యనారాయణ స్వామి వ్రతం.',
                'steps' => ['గణపతి పూజ మరియు సంకల్పం', 'కలశ పూజ మరియు నవగ్రహ పూజ', 'ఐదు అధ్యాయాల వ్రత కథతో సత్యనారాయణ పూజ', 'హారతి మరియు ప్రసాదం (రవ్వ కేసరి) వితరణ'],
                'preparation' => ['ప్రసాదం (రవ్వ కేసరి) సిద్ధం చేయండి, లేదా దానిని కూడా చేర్చమని మమ్మల్ని అడగండి', 'మండపం కోసం చెక్క పీట లేదా బల్ల ఏర్పాటు చేయండి', 'దూరంగా ఉన్న కుటుంబ సభ్యులు ఆన్‌లైన్‌లో పాల్గొనవచ్చు'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'పూజా సామగ్రి కిట్', 'వ్రత కథ పుస్తకం (తెలుగు లేదా సంస్కృతం)'],
                'exclusions' => ['ప్రసాదానికి కావలసిన పదార్థాలు', 'పువ్వులు మరియు అరటి ఆకులు'],
            ],
            'gruhapravesam' => [
                'title' => 'గృహప్రవేశం',
                'summary' => 'వాస్తు పూజ, గణపతి హోమం మరియు ఎంచుకున్న ముహూర్తానికి తొలి ప్రవేశంతో గృహప్రవేశ కార్యక్రమం.',
                'steps' => ['కుటుంబంతో ముహూర్తం నిర్ధారణ', 'గణపతి పూజ, పుణ్యాహవాచనం మరియు వాస్తు పూజ', 'వీలైన చోట గోపూజ మరియు గడప పూజ', 'హోమం, పాలు పొంగించడం మరియు తొలి భోజనం'],
                'preparation' => ['మీ కుటుంబ జ్యోతిష్కులు ముహూర్తం నిర్ణయించి ఉంటే, దానిని మాకు తెలియజేయండి', 'ముందు రోజు రాత్రే ఇంట్లోకి వెళ్లే ఏర్పాటు చేయండి', 'ఆవు-దూడ రాక ఐచ్ఛికం — ఏర్పాటు చేయడంలో సహాయం కావాలంటే మాకు చెప్పండి'],
                'inclusions' => ['కార్యక్రమం మొత్తానికి ఇద్దరు పురోహితులు', 'హోమ సామగ్రి మరియు వాస్తు పూజా కిట్'],
                'exclusions' => ['గోపూజ ఏర్పాట్లు', 'భోజన ఏర్పాట్లు (కేటరింగ్)', 'అలంకరణ'],
            ],
            'rudrabhishekam' => [
                'title' => 'రుద్రాభిషేకం',
                'summary' => 'శ్రీ రుద్రం పారాయణంతో పరమశివునికి అభిషేకం — సోమవారాలు, ప్రదోషం మరియు మహాశివరాత్రి రోజులకు ఎంతో అనుకూలం.',
                'steps' => ['సంకల్పం', 'గణపతి పూజ', 'రుద్రం–చమకం పఠిస్తూ పాలు, పెరుగు, తేనె, నెయ్యి మరియు జలంతో అభిషేకం', 'బిల్వార్చన మరియు హారతి'],
                'preparation' => ['శివలింగం — మీ ఇంట్లో లేకపోతే మేమే ఒకటి తీసుకువస్తాం', 'అభిషేక జలం పట్టడానికి ఒక పళ్లెం ఏర్పాటు చేయండి'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'అభిషేక ద్రవ్యాలు మరియు బిల్వ పత్రాలు'],
                'exclusions' => ['వెండి లేదా ఇత్తడి పాత్రలు'],
            ],
            'navagraha-shanti' => [
                'title' => 'నవగ్రహ శాంతి',
                'summary' => 'మీ కుటుంబ సంప్రదాయం ప్రకారం నవగ్రహాలకు నిర్వహించే పూజ మరియు హోమం.',
                'steps' => ['సంకల్పం', 'ఆయా గ్రహాలకు నిర్దేశించిన ధాన్యాలు, వస్త్రాలతో నవగ్రహ ఆవాహనం', 'ప్రతి గ్రహానికి హోమం', 'పూర్ణాహుతి మరియు దానం'],
                'preparation' => ['నవధాన్యాలు సిద్ధంగా ఉంచండి, లేదా వాటిని చేర్చమని మమ్మల్ని అడగండి', 'హోమ కుండం కోసం ప్రత్యేక స్థలం'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'నవగ్రహ సామగ్రి మరియు హోమ ద్రవ్యాలు'],
                'exclusions' => ['దాన వస్తువులు'],
            ],
            'lakshmi-kubera-puja-online' => [
                'title' => 'లక్ష్మీ కుబేర పూజ (ఆన్‌లైన్)',
                'summary' => 'మీ కుటుంబ సభ్యుల పేర్లతో సంకల్పం చేసి నిర్వహించే ప్రత్యక్ష ఆన్‌లైన్ లక్ష్మీ కుబేర పూజ — దీపావళి సమయంలో మరియు శుక్రవారాలకు ఎంతో అనుకూలం.',
                'steps' => ['కుటుంబ సభ్యుల పేర్లతో ఆన్‌లైన్ సంకల్పం', 'లక్ష్మీ అష్టోత్తరం మరియు కుబేర పూజ', 'హారతి — ఎక్కడి నుంచైనా వీడియో ద్వారా పాల్గొనండి'],
                'preparation' => ['15 నిమిషాల ముందే మీ వీడియో లింక్‌ను పరీక్షించుకోండి', 'పూజను అనుసరించడానికి ఇంట్లో దీపం మరియు పువ్వులు సిద్ధంగా ఉంచండి'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'ప్రత్యక్ష ఆన్‌లైన్ సెషన్ (ఆమోదిత మీటింగ్ సాధనం ద్వారా)'],
                'exclusions' => ['ప్రసాదాన్ని ఇంటికి పంపడం'],
            ],
            'annaprasana' => [
                'title' => 'అన్నప్రాశన',
                'summary' => 'ఆరోగ్యం, పోషణ కోసం ఆశీర్వాదాలతో శిశువుకు తొలిసారి అన్నం తినిపించే వేడుక.',
                'steps' => ['గణపతి పూజ', 'అన్నప్రాశన సంకల్పం', 'తొలి అన్నం (పాయసం) తినిపించడం', 'ఆశీర్వచనం మరియు హారతి'],
                'preparation' => ['పాయసం మరియు శిశువు ఎంచుకోవడానికి వస్తువులు సిద్ధం చేయండి', 'శిశువు నిద్ర వేళలను దృష్టిలో ఉంచుకుని కార్యక్రమ సమయం నిర్ణయించండి'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'పూజా సామగ్రి'],
                'exclusions' => ['వంట ఏర్పాట్లు'],
            ],
            'namakaranam' => [
                'title' => 'నామకరణం',
                'summary' => 'తల్లిదండ్రులు ముందుగా శిశువు చెవిలో పేరు చెప్పే నామకరణ వేడుక.',
                'steps' => ['గణపతి పూజ మరియు పుణ్యాహవాచనం', 'బియ్యంపై పేరు రాయడం', 'నామకరణం మరియు ఆశీర్వచనం'],
                'preparation' => ['పేరును మీరే నిర్ణయించండి (నామకరణ సంప్రదాయాలను మేము వివరించగలం, కానీ పేరు ఎంచుకోము)', 'ఒక పళ్లెంలో బియ్యం మరియు బంగారు ఉంగరం లేదా పసుపు కొమ్ము సిద్ధంగా ఉంచండి'],
                'inclusions' => ['పురోహితుల దక్షిణ', 'పూజా సామగ్రి'],
                'exclusions' => ['పేరు ఎంపిక సలహా'],
            ],
            'vahana-puja' => [
                'title' => 'వాహన పూజ',
                'summary' => 'కొత్త ద్విచక్ర వాహనం లేదా కారు కోసం వాహన పూజ.',
                'steps' => ['గణపతి పూజ', 'కుంకుమ, పసుపు మరియు పువ్వులతో వాహన పూజ', 'నిమ్మకాయలు, కొబ్బరికాయతో చేసే ఆచారాలు'],
                'preparation' => ['వాహనాన్ని విశాలమైన ప్రదేశంలో నిలపండి', 'నిమ్మకాయలు మరియు ఒక కొబ్బరికాయ సిద్ధంగా ఉంచండి'],
                'inclusions' => ['పురోహితుల దక్షిణ'],
                'exclusions' => ['పూలమాలలు'],
            ],
            'birth-chart-consultation' => [
                'title' => 'జాతక చక్ర సంప్రదింపు',
                'summary' => 'మీరు ఎంచుకున్న జీవిత అంశాలపై మీ ప్రశ్నలకు సమాధానంగా, జ్యోతిష్కులు స్వయంగా మీ జాతక చక్రాన్ని 45 నిమిషాల పాటు విశ్లేషిస్తారు.',
                'steps' => ['మీ జనన వివరాలు మరియు గరిష్ఠంగా మూడు ప్రశ్నలు పంపండి', 'కాల్‌కు ముందే జ్యోతిష్కులు మీ జాతకాన్ని పరిశీలిస్తారు', '45 నిమిషాల ప్రత్యక్ష సెషన్', 'కావాలంటే 3 రోజుల్లో లిఖిత సారాంశం'],
                'preparation' => ['మీ ప్రశ్నలు స్పష్టంగా, నిర్దిష్టంగా ఉండేలా చూసుకోండి', 'జనన ధృవీకరణ పత్రంలోని సమయం ఉత్తమం; సుమారు సమయాన్ని కూడా స్వీకరిస్తాం, కానీ దానికి కొన్ని పరిమితులు ఉంటాయి'],
                'inclusions' => ['45 నిమిషాల ప్రత్యక్ష సెషన్', 'లిఖిత సారాంశం (జ్యోతిష్కుల ప్యాకేజీలో ఉంటే)'],
                'exclusions' => ['పరిహారాలు లేదా రత్నాల విక్రయం', 'సెషన్ రికార్డింగ్'],
            ],
            'career-and-education-guidance' => [
                'title' => 'వృత్తి మరియు విద్యా మార్గదర్శనం',
                'summary' => 'ఎంపికల గురించి ఆలోచిస్తున్న విద్యార్థులు, ఉద్యోగుల కోసం 30 నిమిషాల ప్రత్యేక సెషన్.',
                'steps' => ['మీ పరిస్థితి మరియు మీ ముందున్న ఎంపికలను తెలియజేయండి', '30 నిమిషాల సెషన్', 'ఆచరణకు ఉపయోగపడే చర్చ'],
                'preparation' => ['మీరు ఆలోచిస్తున్న ఎంపికల జాబితా సిద్ధం చేసుకోండి'],
                'inclusions' => ['30 నిమిషాల ప్రత్యక్ష సెషన్'],
                'exclusions' => ['ఫలితాలకు హామీ', 'అడ్మిషన్లు లేదా ఉద్యోగ నియామకం'],
            ],
            'marriage-compatibility-consultation' => [
                'title' => 'వివాహ పొంతన సంప్రదింపు',
                'summary' => 'ఇరు కుటుంబాల కోసం పొంతనపై జ్యోతిష్కులు స్వయంగా, శ్రద్ధగా వివరించే 60 నిమిషాల సంప్రదింపు — ఆటోమేటెడ్ స్కోరు కాదు.',
                'steps' => ['ఇద్దరి అనుమతితో ఇద్దరి జనన వివరాలు పంపండి', 'జ్యోతిష్కులు ముందుగానే సిద్ధమవుతారు', 'కుటుంబంతో 60 నిమిషాల సెషన్'],
                'preparation' => ['వివరాలు పంచుకోవడానికి ఇద్దరి అనుమతి తీసుకోండి'],
                'inclusions' => ['60 నిమిషాల ప్రత్యక్ష సెషన్'],
                'exclusions' => ['ఆటోమేటెడ్ పొంతన స్కోర్లు'],
            ],
            'muhurtham-consultation' => [
                'title' => 'ముహూర్త సంప్రదింపు',
                'summary' => 'మీ కార్యక్రమానికి శుభ తేదీల గురించి జ్యోతిష్కులతో మాట్లాడండి. తేదీలను ఒక వ్యక్తి సూచిస్తారు; టెంపుల్ ఆస్ట్రో వాటిని లెక్కించదు.',
                'steps' => ['కార్యక్రమం రకం మరియు మీరు అనుకుంటున్న కాలవ్యవధిని తెలియజేయండి', '30 నిమిషాల సెషన్', 'సూచించిన తేదీల లిఖిత జాబితా'],
                'preparation' => ['తేదీల పరిధి మరియు కుటుంబపరమైన పరిమితులను ముందుగానే తెలుసుకోండి'],
                'inclusions' => ['30 నిమిషాల సెషన్', 'సూచించిన తేదీల లిఖిత జాబితా'],
                'exclusions' => ['కార్యక్రమం బుకింగ్'],
            ],
            'residential-vastu-online-review' => [
                'title' => 'గృహ వాస్తు — ఆన్‌లైన్ పరిశీలన',
                'summary' => 'నిపుణులు మీ ఫ్లోర్ ప్లాన్‌ను పరిశీలించి, తమ పరిశీలనలను వీడియో కాల్‌లో మీతో చర్చిస్తారు.',
                'steps' => ['మీ ఫ్లోర్ ప్లాన్‌ను అప్‌లోడ్ చేయండి (PDF/JPG/PNG)', 'ఉత్తర దిక్కు మరియు ప్రధాన ద్వారాన్ని గుర్తించండి', 'కాల్‌కు ముందే నిపుణుల పరిశీలన', '60 నిమిషాల వీడియో సంప్రదింపు', '5 రోజుల్లో లిఖిత సారాంశం'],
                'preparation' => ['కొలతలతో కూడిన స్పష్టమైన ఫ్లోర్ ప్లాన్ సిద్ధంగా ఉంచండి', 'ప్రధాన ద్వారం ఏ దిక్కుకు ఉందో తెలుసుకోండి'],
                'inclusions' => ['ప్లాన్ పరిశీలన', '60 నిమిషాల వీడియో కాల్', 'ప్రతి గదికి సంబంధించిన పరిశీలనలతో లిఖిత సారాంశం'],
                'exclusions' => ['స్ట్రక్చరల్ ఇంజనీరింగ్ సలహా', 'పునర్నిర్మాణం లేదా పరిహార ఉత్పత్తులు'],
            ],
            'residential-vastu-site-visit' => [
                'title' => 'గృహ వాస్తు — స్థల సందర్శన',
                'summary' => 'నిపుణులు మీ ఇంటికి వచ్చి నేరుగా పరిశీలించి, లిఖిత సారాంశం ఇస్తారు. ధర ఇంటి విస్తీర్ణం మరియు ప్రయాణ దూరంపై ఆధారపడి ఉంటుంది.',
                'steps' => ['మీ పిన్‌కోడ్‌కు సేవ అందుబాటులో ఉందో చూసుకోండి', 'ఆపరేషన్స్ బృందం పరిధి మరియు ప్రయాణ రుసుమును నిర్ధారిస్తుంది', 'దిక్సూచి రీడింగ్‌తో స్థల పరిశీలన', '7 రోజుల్లో లిఖిత సారాంశం'],
                'preparation' => ['అన్ని గదుల్లోకి వెళ్లే వీలు కల్పించండి', 'మీ వద్ద ఉన్న ప్లాన్‌లు లేదా డ్రాయింగ్‌లు సిద్ధంగా ఉంచండి'],
                'inclusions' => ['స్థల సందర్శన', 'లిఖిత సారాంశం'],
                'exclusions' => ['స్ట్రక్చరల్ ధృవీకరణ పత్రం', 'పరిహార ఉత్పత్తులు'],
            ],
            'commercial-vastu-consultation' => [
                'title' => 'వ్యాపార వాస్తు సంప్రదింపు',
                'summary' => 'దుకాణాలు, కార్యాలయాలు మరియు చిన్న వ్యాపారాల కోసం వాస్తు సంప్రదింపు — ఆన్‌లైన్‌లో లేదా స్థల సందర్శనతో.',
                'steps' => ['వ్యాపార రకం, విస్తీర్ణం మరియు ప్లాన్ వివరాలు పంపండి', 'ఆపరేషన్స్ బృందం పరిధి మరియు రుసుమును నిర్ధారిస్తుంది', 'సంప్రదింపు', 'లిఖిత సారాంశం'],
                'preparation' => ['అందుబాటులో ఉంటే లేఅవుట్ మరియు సీటింగ్ ప్లాన్ పంపండి'],
                'inclusions' => ['సంప్రదింపు', 'లిఖిత సారాంశం'],
                'exclusions' => ['ఇంటీరియర్ డిజైన్ సేవలు'],
            ],
            'plot-selection-consultation' => [
                'title' => 'స్థల ఎంపిక సంప్రదింపు',
                'summary' => 'కొనుగోలు చేసే ముందు లేఅవుట్ కాపీలు, దిక్కుల ఆధారంగా గరిష్ఠంగా మూడు స్థలాలను పోల్చి చూడండి.',
                'steps' => ['గరిష్ఠంగా మూడు స్థలాల లేఅవుట్ కాపీలను అప్‌లోడ్ చేయండి', 'రోడ్డు దిక్కులను గుర్తించండి', '45 నిమిషాల వీడియో సంప్రదింపు'],
                'preparation' => ['ప్రతి స్థలానికి లేఅవుట్ కాపీ మరియు రోడ్డు ఏ దిక్కున ఉందో వివరాలు సిద్ధంగా ఉంచండి'],
                'inclusions' => ['45 నిమిషాల సంప్రదింపు', 'సంక్షిప్త లిఖిత పోలిక'],
                'exclusions' => ['చట్టపరమైన లేదా టైటిల్ ధృవీకరణ'],
            ],
        ];
    }

    /**
     * Availability for the next three weeks in each provider's timezone.
     *
     * @param  array<string, Provider>  $providers
     */
    private function slots(array $providers): void
    {
        foreach ($providers as $provider) {
            if (! $provider->is_published) {
                continue;
            }

            $times = match ($provider->type) {
                ProviderType::Priest => [[6, 0, 180], [10, 0, 180], [17, 0, 120]],
                ProviderType::Astrologer => [[10, 0, 60], [12, 0, 60], [16, 0, 60], [19, 0, 60]],
                ProviderType::VastuExpert => [[11, 0, 120], [15, 0, 120]],
            };

            for ($day = 2; $day <= 21; $day++) {
                $date = CarbonImmutable::now('Asia/Kolkata')->addDays($day)->startOfDay();

                if ($date->isTuesday() && $provider->type === ProviderType::VastuExpert) {
                    continue;
                }

                foreach ($times as $index => [$hour, $minute, $length]) {
                    if (($day + $index + $provider->id) % 5 === 0) {
                        continue;
                    }

                    $start = $date->setTime($hour, $minute)->utc();

                    AvailabilitySlot::firstOrCreate(
                        ['provider_id' => $provider->id, 'starts_at' => $start],
                        [
                            'ends_at' => $start->addMinutes($length),
                            'timezone' => 'Asia/Kolkata',
                            'capacity' => 1,
                            'buffer_minutes' => 30,
                            'mode' => null,
                            'status' => ($day === 9 && $index === 0) ? SlotStatus::Blocked : SlotStatus::Open,
                            'note' => ($day === 9 && $index === 0) ? 'Family function — unavailable' : null,
                        ],
                    );
                }
            }
        }
    }
}
