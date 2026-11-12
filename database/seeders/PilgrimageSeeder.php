<?php

namespace Database\Seeders;

use App\Enums\ProviderType;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\PartnerSubmission;
use App\Models\PilgrimageDeparture;
use App\Models\PilgrimagePackage;
use App\Models\Provider;
use App\Models\Temple;
use App\Models\TourOperatorProfile;
use App\Models\User;
use App\Services\Partners\PartnerSubmissions;
use App\Services\Pilgrimage\PilgrimageCatalog;
use App\Services\Pilgrimage\PilgrimageDepartures;
use App\Services\Pilgrimage\PilgrimagePackages;
use App\Services\Pilgrimage\TripOffers;
use App\Services\Pilgrimage\TripRequestService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Pilgrimage & travel demo: a verified tour operator login (travel@templeastro.test, password
 * "password"), an operator still in verification, four packages with departures, one pending
 * package proposal and two trip requests from the demo devotee. Safe to re-run.
 */
class PilgrimageSeeder extends Seeder
{
    /** Telugu names for the seeded boarding points. */
    private const BOARDING_POINTS = [
        'Lakdikapul bus stand' => 'లక్డీకాపూల్ బస్ స్టాండ్',
        'Koyambedu, Chennai' => 'కోయంబేడు, చెన్నై',
        'Majestic, Bengaluru' => 'మెజెస్టిక్, బెంగళూరు',
        'Ameerpet metro station' => 'అమీర్‌పేట్ మెట్రో స్టేషన్',
        'Rajiv Gandhi International Airport' => 'రాజీవ్ గాంధీ అంతర్జాతీయ విమానాశ్రయం',
        'Kempegowda International Airport' => 'కెంపెగౌడ అంతర్జాతీయ విమానాశ్రయం',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@templeastro.test')->first() ?? User::query()->where('is_staff', true)->first();

        if ($admin === null) {
            return;
        }

        $cities = $this->cities();
        $temples = $this->temples($cities, $admin);
        $this->priestCoverage($cities);

        [$user, $operator] = $this->operator($cities['hyderabad'], $admin);
        $this->pendingOperator($cities['chennai']);

        $packages = $this->packages($operator, $cities, $temples, $admin);
        $this->pendingProposal($operator, $user, $cities, $temples);
        $this->demoTrips($packages, $operator);
    }

    /**
     * Cities the packages leave from or visit.
     *
     * @return array<string, City>
     */
    private function cities(): array
    {
        $states = [
            'Telangana' => 'తెలంగాణ',
            'Karnataka' => 'కర్ణాటక',
            'Andhra Pradesh' => 'ఆంధ్రప్రదేశ్',
            'Tamil Nadu' => 'తమిళనాడు',
            'Uttar Pradesh' => 'ఉత్తరప్రదేశ్',
        ];

        $rows = [
            'hyderabad' => ['Hyderabad', 'Telangana', 'హైదరాబాద్'],
            'bengaluru' => ['Bengaluru', 'Karnataka', 'బెంగళూరు'],
            'tirupati' => ['Tirupati', 'Andhra Pradesh', 'తిరుపతి'],
            'srisailam' => ['Srisailam', 'Andhra Pradesh', 'శ్రీశైలం'],
            'bhadrachalam' => ['Bhadrachalam', 'Telangana', 'భద్రాచలం'],
            'chennai' => ['Chennai', 'Tamil Nadu', 'చెన్నై'],
            'tiruvannamalai' => ['Tiruvannamalai', 'Tamil Nadu', 'తిరువణ్ణామలై'],
            'nandyal' => ['Nandyal', 'Andhra Pradesh', 'నంద్యాల'],
            'varanasi' => ['Varanasi', 'Uttar Pradesh', 'వారణాసి'],
            'prayagraj' => ['Prayagraj', 'Uttar Pradesh', 'ప్రయాగ్‌రాజ్'],
        ];

        $out = [];

        foreach ($rows as $slug => [$name, $state, $te]) {
            $telugu = ['name' => $te, 'state' => $states[$state], 'approved' => true];
            $out[$slug] = City::query()->firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'state' => $state,
                'state_slug' => Str::slug($state),
                'country' => 'IN',
                'timezone' => 'Asia/Kolkata',
                'is_service_zone' => false,
                'is_panchangam_supported' => false,
                'supported_locales' => ['en', 'te'],
                'translations' => ['te' => $telugu],
                'sort' => 50,
            ]);
            $out[$slug]->forceFill(['translations' => $this->withTelugu($out[$slug]->translations, $telugu)])->save();
        }

        return $out;
    }

    /**
     * Destination temples (existing listings are reused; missing ones are added as reviewed
     * informational listings, like the content seeder).
     *
     * @param  array<string, City>  $cities
     * @return array<string, Temple>
     */
    private function temples(array $cities, User $admin): array
    {
        $existing = [
            'tirumala' => 'sri-venkateswara-swamy-temple-tirumala',
            'tiruchanur' => 'sri-padmavathi-ammavari-temple-tiruchanur',
            'govindaraja' => 'sri-govindaraja-swamy-temple',
            'kapileswara' => 'sri-kapileswara-swamy-temple',
            'srisailam' => 'sri-bhramaramba-mallikarjuna-swamy-temple',
            'bhadrachalam' => 'sri-sita-ramachandra-swamy-temple-bhadrachalam',
        ];

        $new = [
            'arunachaleswarar' => ['arunachaleswarar-temple-tiruvannamalai', 'Arunachaleswarar Temple, Tiruvannamalai', 'Shiva', 'Shaiva', 'tiruvannamalai', 'అరుణాచలేశ్వర ఆలయం, తిరువణ్ణామలై', ['Arunachalam', 'Annamalaiyar'], 'One of the Pancha Bhoota Sthalams, where Shiva is worshipped as the element of fire. Many devotees walk the 14 km Girivalam path around Arunachala hill, especially on full-moon nights.', 'https://annamalaiyar.hrce.tn.gov.in',
                'పంచభూత స్థలాలలో ఒకటి; ఇక్కడ శివుడు అగ్ని తత్వంగా పూజలందుకుంటాడు. ముఖ్యంగా పౌర్ణమి రాత్రుల్లో ఎంతో మంది భక్తులు అరుణాచల కొండ చుట్టూ 14 కి.మీ. గిరివలం మార్గంలో నడుస్తారు.'],
            'mahanandi' => ['mahanandiswara-swamy-temple-mahanandi', 'Sri Mahanandiswara Swamy Temple, Mahanandi', 'Shiva', 'Shaiva', 'nandyal', 'శ్రీ మహానందీశ్వర స్వామి ఆలయం, మహానంది', ['Mahanandi'], 'A Shiva temple in the Nallamala foothills known for its spring-fed pushkarinis that stay at a steady level all year. Often visited together with Srisailam.', null,
                'నల్లమల కొండల పాదాల వద్ద ఉన్న శివాలయం; ఏడాది పొడవునా ఒకే మట్టంలో ఉండే ఊట నీటి పుష్కరిణులకు ప్రసిద్ధి. చాలా మంది శ్రీశైలంతో కలిపి దర్శిస్తారు.'],
            'kashi' => ['kashi-vishwanath-temple-varanasi', 'Shri Kashi Vishwanath Temple, Varanasi', 'Shiva', 'Shaiva', 'varanasi', 'శ్రీ కాశీ విశ్వనాథ ఆలయం, వారణాసి', ['Kashi Vishwanath', 'Vishweshwara'], 'One of the twelve Jyotirlingas, on the western bank of the Ganga in Varanasi. Darshan, sevas and Sugam darshan are managed by the temple trust.', 'https://shrikashivishwanath.org',
                'వారణాసిలో గంగానది పడమటి ఒడ్డున ఉన్న ద్వాదశ జ్యోతిర్లింగాలలో ఒకటి. దర్శనం, సేవలు మరియు సుగమ దర్శనాన్ని ఆలయ ట్రస్ట్ నిర్వహిస్తుంది.'],
            'prayag' => ['bade-hanuman-temple-prayagraj', 'Bade Hanuman Temple, Prayagraj', 'Hanuman', 'Vaishnava', 'prayagraj', 'బడే హనుమాన్ ఆలయం, ప్రయాగ్‌రాజ్', ['Lete Hanuman', 'Sangam Hanuman'], 'A temple near the Triveni Sangam with a large reclining image of Hanuman. Pilgrims usually combine it with a holy dip at the Sangam.', null,
                'త్రివేణి సంగమం దగ్గర ఉన్న ఆలయం; ఇక్కడ ఆంజనేయ స్వామి పెద్ద శయన విగ్రహం ఉంటుంది. యాత్రికులు సాధారణంగా సంగమంలో పవిత్ర స్నానంతో కలిపి దర్శిస్తారు.'],
        ];

        $deities = ['Shiva' => 'శివుడు', 'Hanuman' => 'ఆంజనేయ స్వామి'];
        $traditions = ['Shaiva' => 'శైవ', 'Vaishnava' => 'వైష్ణవ'];
        $etiquette = 'Dress modestly in traditional attire, follow the temple administration’s queue and photography rules, and keep belongings minimal.';
        $etiquetteTe = 'సంప్రదాయ దుస్తులలో నిరాడంబరంగా రండి, ఆలయ యాజమాన్యం నిర్ణయించిన క్యూ మరియు ఫోటోగ్రఫీ నియమాలను పాటించండి, వెంట వీలైనంత తక్కువ వస్తువులు ఉంచుకోండి.';

        $out = [];

        foreach ($existing as $key => $slug) {
            $temple = Temple::query()->where('slug', $slug)->first();

            if ($temple) {
                $out[$key] = $temple;
            }
        }

        foreach ($new as $key => [$slug, $name, $deity, $tradition, $city, $te, $aliases, $intro, $url, $introTe]) {
            $telugu = [
                'name' => $te,
                'deity' => $deities[$deity],
                'tradition' => $traditions[$tradition],
                'category' => 'పుణ్యక్షేత్రం',
                'introduction' => $introTe.' టెంపుల్ ఆస్ట్రో దర్శన లేదా సేవా టికెట్లను బుక్ చేయదు, అమ్మదు.',
                'etiquette' => $etiquetteTe,
                'approved' => true,
            ];
            $out[$key] = Temple::query()->firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'local_name' => $te,
                'aliases' => $aliases,
                'deity' => $deity,
                'tradition' => $tradition,
                'category' => 'Pilgrimage centre',
                'city_id' => $cities[$city]->id,
                'introduction' => $intro.' Temple Astro does not book or sell darshan or seva tickets.',
                'etiquette' => $etiquette,
                'official_url' => $url,
                'official_url_verified' => false,
                'sources' => [['label' => 'Editorial seed — verify before launch', 'kind' => 'unverified', 'checked_at' => now()->toDateString()]],
                'relationship' => 'informational',
                'accent' => '#FFC83D',
                'status' => 'published',
                'reviewed_by' => $admin->id,
                'last_checked_at' => now(),
                'published_at' => now(),
                'translations' => ['te' => $telugu],
            ]);
            $out[$key]->forceFill(['translations' => $this->withTelugu($out[$key]->translations, $telugu)])->save();
        }

        return $out;
    }

    /**
     * Let demo priests serve the destination towns so a pooja can be added to a trip.
     *
     * @param  array<string, City>  $cities
     */
    private function priestCoverage(array $cities): void
    {
        $coverage = [
            'raghava-deekshitulu' => ['tirupati', 'srisailam', 'bhadrachalam'],
            'subrahmanya-avadhani' => ['tiruvannamalai', 'nandyal', 'varanasi'],
        ];

        foreach ($coverage as $slug => $towns) {
            $priest = Provider::query()->where('slug', $slug)->first();

            if ($priest === null) {
                continue;
            }

            $ids = array_values(array_unique([...array_map('intval', $priest->service_city_ids ?? []), ...array_map(fn (string $town) => $cities[$town]->id, $towns)]));
            $priest->forceFill(['service_city_ids' => $ids])->save();
        }
    }

    /**
     * Verified tour operator with a partner portal login.
     *
     * @return array{0: User, 1: Provider}
     */
    private function operator(City $city, User $admin): array
    {
        $user = User::updateOrCreate(['email' => 'travel@templeastro.test'], [
            'name' => 'Ravi Teja',
            'password' => Hash::make('password'),
            'preferred_locale' => 'en',
        ]);
        $user->forceFill(['is_staff' => false, 'status' => 'active', 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        $operator = Provider::query()->firstOrNew(['slug' => 'sri-sai-yatra-tours']);
        $operator->fill([
            'type' => ProviderType::TourOperator,
            'name' => 'Sri Sai Yatra Tours',
            'headline' => 'Temple tours from Hyderabad since 2009',
            'bio' => 'A family-run tour operator organising group pilgrimages to Tirumala, Srisailam, Arunachalam and Kashi. Coaches with experienced drivers, a tour manager on every departure and care for senior travellers.',
            'languages' => ['Telugu', 'English', 'Hindi', 'Tamil'],
            'specializations' => [],
            'traditions' => [],
            'credentials' => [],
            'experience_years' => 16,
            'city_id' => $city->id,
            'service_city_ids' => [],
            'delivery_modes' => [],
            'timezone' => 'Asia/Kolkata',
            'accent' => '#FFC83D',
            'contact_email' => 'bookings@srisaiyatra.example',
            'contact_phone' => '+91 90000 11122',
            'consent_recorded_at' => now()->subMonths(2),
            'verification_scope' => 'Travel operator registration, tax registration and group insurance checked against documents.',
            'verification_method' => 'Document review and office visit',
            'translations' => ['te' => [
                'name' => 'శ్రీ సాయి యాత్ర టూర్స్',
                'headline' => '2009 నుండి హైదరాబాద్ నుండి ఆలయ యాత్రలు',
                'bio' => 'తిరుమల, శ్రీశైలం, అరుణాచలం మరియు కాశీకి సామూహిక యాత్రలు నిర్వహించే కుటుంబ నిర్వహణలోని టూర్ ఆపరేటర్. అనుభవజ్ఞులైన డ్రైవర్లతో కోచ్‌లు, ప్రతి ప్రయాణానికి ఒక టూర్ మేనేజర్, వృద్ధ యాత్రికులపై ప్రత్యేక శ్రద్ధ.',
                'verification_scope' => 'ట్రావెల్ ఆపరేటర్ నమోదు, పన్ను నమోదు మరియు సామూహిక ప్రయాణ బీమాను పత్రాలతో సరిచూశాం.',
                'verification_method' => 'పత్రాల పరిశీలన మరియు కార్యాలయ సందర్శన',
                'approved' => true,
            ]],
        ]);
        $operator->verification_status = VerificationStatus::Approved;
        $operator->verified_by = $admin->id;
        $operator->verified_at = $operator->verified_at ?? now()->subMonth();
        $operator->verification_expires_at = now()->addYear();
        $operator->is_published = true;
        $operator->save();

        Provider::query()->where('user_id', $user->id)->whereKeyNot($operator->id)->update(['user_id' => null, 'portal_enabled' => false]);
        $operator->forceFill(['user_id' => $user->id, 'portal_enabled' => true])->save();

        TourOperatorProfile::query()->updateOrCreate(['provider_id' => $operator->id], [
            'licence_number' => 'TS-TOUR-2009-0418',
            'tax_registration' => '36AAKFS1234L1Z9',
            'insurance_note' => 'Group travel accident insurance with a national insurer, valid to March 2027; contract carriage permits for all coaches.',
            'verified_at' => now()->subWeeks(3),
            'verified_by' => $admin->id,
            'verification_note' => 'Documents checked at the Hyderabad office.',
        ]);

        return [$user, $operator];
    }

    /**
     * An operator still in verification (shows the admin verification flow).
     */
    private function pendingOperator(City $city): void
    {
        $operator = Provider::query()->firstOrNew(['slug' => 'arunachala-pilgrim-travels']);
        $operator->fill([
            'type' => ProviderType::TourOperator,
            'name' => 'Arunachala Pilgrim Travels',
            'headline' => 'Girivalam weekends from Chennai',
            'translations' => ['te' => ['name' => 'అరుణాచల పిల్‌గ్రిమ్ ట్రావెల్స్', 'headline' => 'చెన్నై నుండి గిరివలం వారాంతాలు', 'approved' => true]],
            'languages' => ['Tamil', 'English'],
            'city_id' => $city->id,
            'delivery_modes' => [],
            'timezone' => 'Asia/Kolkata',
        ]);
        $operator->verification_status = VerificationStatus::InReview;
        $operator->is_published = false;
        $operator->save();

        TourOperatorProfile::query()->firstOrCreate(['provider_id' => $operator->id], [
            'licence_number' => 'TN-TTDC-REG-2211',
            'tax_registration' => null,
            'insurance_note' => null,
        ]);
    }

    /**
     * Four live packages with departures.
     *
     * @param  array<string, City>  $cities
     * @param  array<string, Temple>  $temples
     * @return array<string, PilgrimagePackage>
     */
    private function packages(Provider $operator, array $cities, array $temples, User $admin): array
    {
        $service = app(PilgrimagePackages::class);
        $departures = app(PilgrimageDepartures::class);
        $ids = fn (array $keys) => array_values(array_filter(array_map(fn (string $key) => $temples[$key]->id ?? null, $keys)));

        $definitions = [
            'tirumala' => [
                'slug' => 'tirupati-tirumala-2n-3d-from-hyderabad',
                'data' => [
                    'title' => 'Tirupati Tirumala 2N/3D from Hyderabad',
                    'summary' => 'Overnight AC coach to Tirupati, a day on the Tirumala hills with darshan-queue assistance, and Sri Padmavathi Ammavari temple at Tiruchanur.',
                    'description' => "Leave Hyderabad on a Friday night and wake up in Tirupati. Our tour manager guides the group through the day: the ghat road to Tirumala, help with the darshan queue for the slot you booked on the temple's official portal, laddu prasadam counters, and the local temples of Tirupati on the way back.\n\nThe trip is paced for families and senior citizens, with rest breaks and a vegetarian breakfast and dinner each day.",
                    'temple_ids' => $ids(['tirumala', 'tiruchanur', 'govindaraja', 'kapileswara']),
                    'departure_city_ids' => [$cities['hyderabad']->id],
                    'duration_days' => 3,
                    'duration_nights' => 2,
                    'itinerary' => [
                        ['title' => 'Depart Hyderabad (night)', 'details' => 'Report at 8:30 pm at the boarding point. Overnight AC sleeper coach to Tirupati.', 'te_title' => 'హైదరాబాద్ నుండి ప్రయాణం (రాత్రి)', 'te_details' => 'రాత్రి 8:30కి బోర్డింగ్ పాయింట్ వద్ద హాజరు. తిరుపతికి ఏసీ స్లీపర్ బస్సు.'],
                        ['title' => 'Tirumala darshan day', 'details' => 'Freshen up at the hotel, ghat road to Tirumala, darshan-queue assistance for your booked slot, Akasa Ganga and Papavinasanam.', 'te_title' => 'తిరుమల దర్శనం', 'te_details' => 'హోటల్‌లో విశ్రాంతి, ఘాట్ రోడ్డు ద్వారా తిరుమల, మీరు బుక్ చేసిన దర్శన సమయానికి క్యూలో సహాయం, ఆకాశగంగ మరియు పాపవినాశనం.'],
                        ['title' => 'Tiruchanur and return', 'details' => 'Sri Padmavathi Ammavari temple, Govindaraja Swamy and Kapileswara temples, lunch and evening coach back to Hyderabad.', 'te_title' => 'తిరుచానూరు మరియు తిరుగు ప్రయాణం', 'te_details' => 'శ్రీ పద్మావతి అమ్మవారి ఆలయం, గోవిందరాజ స్వామి మరియు కపిలేశ్వర ఆలయాలు, సాయంత్రం హైదరాబాద్‌కు తిరుగు ప్రయాణం.'],
                    ],
                    'inclusions' => ['AC sleeper coach both ways', 'Two nights in a standard hotel (twin sharing)', 'Vegetarian breakfast and dinner', 'Tour manager and darshan-queue assistance', 'Local temple visits in Tirupati'],
                    'exclusions' => ['Darshan and seva tickets (book on the TTD portal)', 'Lunch and personal expenses', 'Laddu prasadam beyond the free allocation'],
                    'transport_mode' => 'bus',
                    'stay_category' => 'standard',
                    'group_size_min' => 15,
                    'group_size_max' => 40,
                    'elderly_friendly' => true,
                    'accessibility_notes' => 'Senior citizens get lower-berth seats and help at the queue complex. Wheelchairs are available at Tirumala on request.',
                    'cover_image_path' => 'images/stock/temple-towers.webp',
                    'price_adult_minor' => 649900,
                    'price_child_minor' => 449900,
                    'cancellation_terms' => 'Full refund up to 7 days before departure; 50% refund 3–7 days before; no refund within 72 hours. Darshan tickets follow the temple’s own rules.',
                    'translations' => ['te' => [
                        'title' => 'హైదరాబాద్ నుండి తిరుపతి తిరుమల 2 రాత్రులు / 3 రోజులు',
                        'summary' => 'తిరుపతికి రాత్రి ఏసీ బస్సు, దర్శన క్యూ సహాయంతో తిరుమలలో ఒక రోజు, తిరుచానూరు శ్రీ పద్మావతి అమ్మవారి దర్శనం.',
                        'description' => "శుక్రవారం రాత్రి హైదరాబాద్ నుండి బయలుదేరి ఉదయానికి తిరుపతి చేరుకుంటారు. రోజంతా మా టూర్ మేనేజర్ బృందానికి తోడుగా ఉంటారు: తిరుమలకు ఘాట్ రోడ్డు ప్రయాణం, ఆలయ అధికారిక పోర్టల్‌లో మీరు బుక్ చేసుకున్న దర్శన సమయానికి క్యూలో సహాయం, లడ్డు ప్రసాదం కౌంటర్లు, తిరుగు ప్రయాణంలో తిరుపతిలోని స్థానిక ఆలయాలు.\n\nకుటుంబాలు మరియు వృద్ధులకు అనువుగా, విశ్రాంతి విరామాలతో, ప్రతిరోజూ శాకాహార అల్పాహారం మరియు రాత్రి భోజనంతో ఈ యాత్ర సాగుతుంది.",
                        'inclusions' => ['రెండు వైపులా ఏసీ స్లీపర్ బస్సు', 'స్టాండర్డ్ హోటల్‌లో రెండు రాత్రులు (ఇద్దరికి ఒక గది)', 'శాకాహార అల్పాహారం మరియు రాత్రి భోజనం', 'టూర్ మేనేజర్ మరియు దర్శన క్యూ సహాయం', 'తిరుపతిలో స్థానిక ఆలయ సందర్శనలు'],
                        'exclusions' => ['దర్శనం మరియు సేవా టికెట్లు (టీటీడీ పోర్టల్‌లో బుక్ చేసుకోండి)', 'మధ్యాహ్న భోజనం మరియు వ్యక్తిగత ఖర్చులు', 'ఉచిత కేటాయింపుకు మించిన లడ్డు ప్రసాదం'],
                        'accessibility_notes' => 'వృద్ధులకు కింది బెర్త్ సీట్లు మరియు క్యూ కాంప్లెక్స్‌లో సహాయం. అభ్యర్థనపై తిరుమలలో వీల్‌చైర్లు అందుబాటులో ఉంటాయి.',
                        'cancellation_terms' => 'ప్రయాణానికి 7 రోజుల ముందు వరకు పూర్తి వాపసు; 3–7 రోజుల ముందు 50% వాపసు; 72 గంటలలోపు వాపసు లేదు. దర్శన టికెట్లకు ఆలయ నియమాలే వర్తిస్తాయి.',
                        'approved' => true,
                    ]],
                ],
                'departures' => [[10, 'hyderabad', 40, 'Lakdikapul bus stand', '20:30'], [17, 'hyderabad', 40, 'Lakdikapul bus stand', '20:30'], [31, 'hyderabad', 36, 'Lakdikapul bus stand', '20:30'], [45, 'hyderabad', 40, 'Lakdikapul bus stand', '20:30', 699900]],
            ],
            'arunachalam' => [
                'slug' => 'arunachalam-girivalam-weekend',
                'data' => [
                    'title' => 'Arunachalam Girivalam weekend from Chennai or Bengaluru',
                    'summary' => 'A full-moon weekend at Tiruvannamalai: darshan at Arunachaleswarar temple and the 14 km Girivalam walk around the holy hill with a guide.',
                    'description' => "Join from Chennai or Bengaluru. We reach Tiruvannamalai by afternoon, visit the Arunachaleswarar temple, and begin the Girivalam walk after the evening aarti with a guide, water and first-aid support. Vehicles follow the route for anyone who needs to rest.\n\nThe Girivalam path is long and walked barefoot by many; please consider your health before booking.",
                    'temple_ids' => $ids(['arunachaleswarar']),
                    'departure_city_ids' => [$cities['chennai']->id, $cities['bengaluru']->id],
                    'duration_days' => 2,
                    'duration_nights' => 1,
                    'itinerary' => [
                        ['title' => 'Travel and temple darshan', 'details' => 'Morning departure, check-in near the temple, darshan at Arunachaleswarar temple, Girivalam walk after the evening aarti.', 'te_title' => 'ప్రయాణం మరియు ఆలయ దర్శనం', 'te_details' => 'ఉదయం బయలుదేరి, ఆలయం దగ్గర బస, అరుణాచలేశ్వర దర్శనం, సాయంత్రం హారతి తర్వాత గిరివలం.'],
                        ['title' => 'Ramana Ashram and return', 'details' => 'Rest in the morning, optional visit to Sri Ramana Ashram, return after lunch.', 'te_title' => 'రమణాశ్రమం మరియు తిరుగు ప్రయాణం', 'te_details' => 'ఉదయం విశ్రాంతి, శ్రీ రమణాశ్రమ సందర్శన (ఐచ్ఛికం), భోజనం తర్వాత తిరుగు ప్రయాణం.'],
                    ],
                    'inclusions' => ['AC tempo traveller or coach', 'One night in a budget hotel', 'Breakfast', 'Girivalam guide with water and first aid'],
                    'exclusions' => ['Special darshan tickets', 'Lunch and dinner', 'Personal expenses'],
                    'transport_mode' => 'bus',
                    'stay_category' => 'budget',
                    'group_size_min' => 10,
                    'group_size_max' => 26,
                    'elderly_friendly' => false,
                    'accessibility_notes' => 'The 14 km Girivalam walk is demanding. A support vehicle follows the route, so seniors can join for part of the way.',
                    'cover_image_path' => 'images/stock/temple-gopuram.webp',
                    'price_adult_minor' => 399900,
                    'price_child_minor' => 249900,
                    'cancellation_terms' => 'Full refund up to 5 days before departure; 50% refund 2–5 days before; no refund within 48 hours.',
                    'translations' => ['te' => [
                        'title' => 'చెన్నై లేదా బెంగళూరు నుండి అరుణాచలం గిరివలం వారాంతం',
                        'summary' => 'తిరువణ్ణామలైలో పౌర్ణమి వారాంతం: అరుణాచలేశ్వర దర్శనం మరియు గైడ్‌తో 14 కి.మీ. గిరివలం.',
                        'description' => "చెన్నై లేదా బెంగళూరు నుండి చేరండి. మధ్యాహ్నానికి తిరువణ్ణామలై చేరుకుని అరుణాచలేశ్వర ఆలయాన్ని దర్శిస్తాం, సాయంత్రం హారతి తర్వాత గైడ్, తాగునీరు మరియు ప్రథమ చికిత్స సహాయంతో గిరివలం ప్రారంభిస్తాం. విశ్రాంతి అవసరమైన వారి కోసం వాహనాలు మార్గం వెంట వస్తాయి.\n\nగిరివలం మార్గం పొడవైనది, చాలా మంది చెప్పులు లేకుండా నడుస్తారు; బుక్ చేసే ముందు మీ ఆరోగ్యాన్ని పరిగణించండి.",
                        'inclusions' => ['ఏసీ టెంపో ట్రావెలర్ లేదా కోచ్', 'బడ్జెట్ హోటల్‌లో ఒక రాత్రి', 'అల్పాహారం', 'తాగునీరు మరియు ప్రథమ చికిత్సతో గిరివలం గైడ్'],
                        'exclusions' => ['ప్రత్యేక దర్శన టికెట్లు', 'మధ్యాహ్న మరియు రాత్రి భోజనం', 'వ్యక్తిగత ఖర్చులు'],
                        'accessibility_notes' => '14 కి.మీ. గిరివలం నడక శ్రమతో కూడినది. మార్గం వెంట సహాయ వాహనం వస్తుంది, కాబట్టి వృద్ధులు కొంత దూరం వరకు పాల్గొనవచ్చు.',
                        'cancellation_terms' => 'ప్రయాణానికి 5 రోజుల ముందు వరకు పూర్తి వాపసు; 2–5 రోజుల ముందు 50% వాపసు; 48 గంటలలోపు వాపసు లేదు.',
                        'approved' => true,
                    ]],
                ],
                'departures' => [[12, 'chennai', 26, 'Koyambedu, Chennai', '06:00'], [12, 'bengaluru', 26, 'Majestic, Bengaluru', '05:30'], [41, 'chennai', 26, 'Koyambedu, Chennai', '06:00']],
            ],
            'srisailam' => [
                'slug' => 'srisailam-mahanandi-2n-3d',
                'data' => [
                    'title' => 'Srisailam and Mahanandi 2N/3D',
                    'summary' => 'Mallikarjuna Jyotirlinga and Bhramaramba Shakti Peetha at Srisailam, the Nallamala forest drive and the spring-fed temple at Mahanandi.',
                    'description' => 'A relaxed road trip from Hyderabad through the Nallamala forest. Darshan at Sri Bhramaramba Mallikarjuna Swamy temple, the Paladhara Panchadhara falls and Sakshi Ganapathi, then on to Mahanandi and its pushkarinis before returning.',
                    'temple_ids' => $ids(['srisailam', 'mahanandi']),
                    'departure_city_ids' => [$cities['hyderabad']->id],
                    'duration_days' => 3,
                    'duration_nights' => 2,
                    'itinerary' => [
                        ['title' => 'Hyderabad to Srisailam', 'details' => 'Morning drive through the Nallamala forest, check-in, evening darshan.', 'te_title' => 'హైదరాబాద్ నుండి శ్రీశైలం', 'te_details' => 'నల్లమల అడవి గుండా ఉదయం ప్రయాణం, బస, సాయంత్రం దర్శనం.'],
                        ['title' => 'Srisailam temples', 'details' => 'Early darshan, Sakshi Ganapathi, Paladhara Panchadhara, Srisailam dam viewpoint.', 'te_title' => 'శ్రీశైల ఆలయాలు', 'te_details' => 'తెల్లవారుజామున దర్శనం, సాక్షి గణపతి, పాలధార పంచధార, శ్రీశైలం డ్యామ్.'],
                        ['title' => 'Mahanandi and return', 'details' => 'Drive to Mahanandi, darshan and pushkarini, return to Hyderabad by night.', 'te_title' => 'మహానంది మరియు తిరుగు ప్రయాణం', 'te_details' => 'మహానందికి ప్రయాణం, దర్శనం మరియు పుష్కరిణి, రాత్రికి హైదరాబాద్ చేరిక.'],
                    ],
                    'inclusions' => ['AC car or tempo traveller', 'Two nights in a standard hotel', 'Breakfast and dinner', 'Driver allowances and tolls'],
                    'exclusions' => ['Darshan and abhishekam tickets', 'Lunch', 'Forest entry fees where charged'],
                    'transport_mode' => 'car',
                    'stay_category' => 'standard',
                    'group_size_min' => 4,
                    'group_size_max' => 12,
                    'elderly_friendly' => true,
                    'accessibility_notes' => 'Small vehicles stop close to the temple entrances; the itinerary avoids long walks.',
                    'cover_image_path' => 'images/stock/temple-gopuram-2.webp',
                    'price_adult_minor' => 549900,
                    'price_child_minor' => 399900,
                    'cancellation_terms' => 'Full refund up to 7 days before departure; 50% refund 3–7 days before; no refund within 72 hours.',
                    'translations' => ['te' => [
                        'title' => 'శ్రీశైలం మరియు మహానంది 2 రాత్రులు / 3 రోజులు',
                        'summary' => 'శ్రీశైలంలో మల్లికార్జున జ్యోతిర్లింగం మరియు భ్రమరాంబ శక్తిపీఠం, నల్లమల ప్రయాణం, మహానంది ఆలయం.',
                        'description' => 'నల్లమల అడవి గుండా హైదరాబాద్ నుండి ప్రశాంతమైన రోడ్డు యాత్ర. శ్రీ భ్రమరాంబ మల్లికార్జున స్వామి ఆలయ దర్శనం, పాలధార పంచధార జలపాతాలు, సాక్షి గణపతి; ఆ తర్వాత మహానంది మరియు దాని పుష్కరిణుల దర్శనంతో తిరుగు ప్రయాణం.',
                        'inclusions' => ['ఏసీ కారు లేదా టెంపో ట్రావెలర్', 'స్టాండర్డ్ హోటల్‌లో రెండు రాత్రులు', 'అల్పాహారం మరియు రాత్రి భోజనం', 'డ్రైవర్ భత్యాలు మరియు టోల్ చార్జీలు'],
                        'exclusions' => ['దర్శనం మరియు అభిషేకం టికెట్లు', 'మధ్యాహ్న భోజనం', 'వసూలు చేసే చోట అటవీ ప్రవేశ రుసుములు'],
                        'accessibility_notes' => 'చిన్న వాహనాలు ఆలయ ప్రవేశ ద్వారాలకు దగ్గరగా ఆగుతాయి; ప్రయాణ ప్రణాళికలో ఎక్కువ నడక ఉండదు.',
                        'cancellation_terms' => 'ప్రయాణానికి 7 రోజుల ముందు వరకు పూర్తి వాపసు; 3–7 రోజుల ముందు 50% వాపసు; 72 గంటలలోపు వాపసు లేదు.',
                        'approved' => true,
                    ]],
                ],
                'departures' => [[14, 'hyderabad', 12, 'Ameerpet metro station', '06:00'], [28, 'hyderabad', 12, 'Ameerpet metro station', '06:00']],
            ],
            'kashi' => [
                'slug' => 'kashi-prayag-4n-5d',
                'data' => [
                    'title' => 'Kashi–Prayag 4N/5D',
                    'summary' => 'Kashi Vishwanath darshan, the Ganga aarti at Dashashwamedh ghat, a boat ride along the ghats and a holy dip at the Triveni Sangam in Prayagraj.',
                    'description' => "Fly from Hyderabad or Bengaluru to Varanasi. Two days in Kashi with temple visits and the evening Ganga aarti, a day trip to Prayagraj for the Sangam snan and Bade Hanuman temple, and time for Sarnath before flying home.\n\nPind daan and other rituals can be arranged with local purohits on request.",
                    'temple_ids' => $ids(['kashi', 'prayag']),
                    'departure_city_ids' => [$cities['hyderabad']->id, $cities['bengaluru']->id],
                    'duration_days' => 5,
                    'duration_nights' => 4,
                    'itinerary' => [
                        ['title' => 'Arrive in Varanasi', 'details' => 'Airport pick-up, check-in, evening Ganga aarti at Dashashwamedh ghat.', 'te_title' => 'వారణాసి చేరిక', 'te_details' => 'విమానాశ్రయం నుండి పికప్, బస, సాయంత్రం దశాశ్వమేధ ఘాట్‌లో గంగా హారతి.'],
                        ['title' => 'Kashi Vishwanath and the ghats', 'details' => 'Early-morning boat ride, darshan at Kashi Vishwanath and Annapurna, Kala Bhairav temple.', 'te_title' => 'కాశీ విశ్వనాథుడు మరియు ఘాట్లు', 'te_details' => 'తెల్లవారుజామున పడవ ప్రయాణం, కాశీ విశ్వనాథ మరియు అన్నపూర్ణ దర్శనం, కాలభైరవ ఆలయం.'],
                        ['title' => 'Prayagraj day trip', 'details' => 'Drive to Prayagraj, Triveni Sangam snan, Bade Hanuman temple, return to Varanasi.', 'te_title' => 'ప్రయాగ్‌రాజ్ యాత్ర', 'te_details' => 'ప్రయాగ్‌రాజ్‌కు ప్రయాణం, త్రివేణి సంగమ స్నానం, బడే హనుమాన్ ఆలయం, వారణాసికి తిరుగు.'],
                        ['title' => 'Sarnath and free time', 'details' => 'Sarnath in the morning, afternoon free for shopping or rituals.', 'te_title' => 'సారనాథ్ మరియు విరామం', 'te_details' => 'ఉదయం సారనాథ్, మధ్యాహ్నం షాపింగ్ లేదా పూజలకు సమయం.'],
                        ['title' => 'Fly home', 'details' => 'Breakfast and airport drop.', 'te_title' => 'తిరుగు ప్రయాణం', 'te_details' => 'అల్పాహారం తర్వాత విమానాశ్రయానికి.'],
                    ],
                    'inclusions' => ['Return economy flights', 'Four nights in a standard hotel near the ghats', 'Breakfast and dinner', 'All transfers and the Prayagraj day trip', 'Boat ride and tour manager'],
                    'exclusions' => ['Sugam darshan or special puja tickets', 'Purohit dakshina for rituals', 'Lunch and personal expenses'],
                    'transport_mode' => 'flight',
                    'stay_category' => 'standard',
                    'group_size_min' => 10,
                    'group_size_max' => 30,
                    'elderly_friendly' => true,
                    'accessibility_notes' => 'Battery cars and wheelchairs can be arranged near the Kashi Vishwanath corridor. The boat ride has assisted boarding.',
                    'cover_image_path' => 'images/stock/diyas-row.webp',
                    'price_adult_minor' => 2499900,
                    'price_child_minor' => 1899900,
                    'cancellation_terms' => 'Full refund up to 21 days before departure minus airline charges; 50% refund 7–21 days before; no refund within 7 days.',
                    'translations' => ['te' => [
                        'title' => 'కాశీ–ప్రయాగ 4 రాత్రులు / 5 రోజులు',
                        'summary' => 'కాశీ విశ్వనాథ దర్శనం, దశాశ్వమేధ ఘాట్‌లో గంగా హారతి, ఘాట్ల వెంట పడవ ప్రయాణం, ప్రయాగ్‌రాజ్ త్రివేణి సంగమ స్నానం.',
                        'description' => "హైదరాబాద్ లేదా బెంగళూరు నుండి వారణాసికి విమాన ప్రయాణం. కాశీలో రెండు రోజులు ఆలయ దర్శనాలు మరియు సాయంత్రం గంగా హారతి, సంగమ స్నానం మరియు బడే హనుమాన్ ఆలయం కోసం ప్రయాగ్‌రాజ్‌కు ఒక రోజు యాత్ర, తిరుగు ప్రయాణానికి ముందు సారనాథ్ సందర్శనకు సమయం.\n\nఅభ్యర్థనపై స్థానిక పురోహితులతో పిండ ప్రదానం మరియు ఇతర కర్మలు ఏర్పాటు చేయవచ్చు.",
                        'inclusions' => ['రాను పోను ఎకానమీ విమాన టికెట్లు', 'ఘాట్ల దగ్గర స్టాండర్డ్ హోటల్‌లో నాలుగు రాత్రులు', 'అల్పాహారం మరియు రాత్రి భోజనం', 'అన్ని రవాణా సౌకర్యాలు మరియు ప్రయాగ్‌రాజ్ యాత్ర', 'పడవ ప్రయాణం మరియు టూర్ మేనేజర్'],
                        'exclusions' => ['సుగమ దర్శనం లేదా ప్రత్యేక పూజ టికెట్లు', 'కర్మలకు పురోహితుల దక్షిణ', 'మధ్యాహ్న భోజనం మరియు వ్యక్తిగత ఖర్చులు'],
                        'accessibility_notes' => 'కాశీ విశ్వనాథ కారిడార్ దగ్గర బ్యాటరీ కార్లు మరియు వీల్‌చైర్లు ఏర్పాటు చేయవచ్చు. పడవ ఎక్కేటప్పుడు సహాయం ఉంటుంది.',
                        'cancellation_terms' => 'విమానయాన సంస్థ చార్జీలు మినహాయించి ప్రయాణానికి 21 రోజుల ముందు వరకు పూర్తి వాపసు; 7–21 రోజుల ముందు 50% వాపసు; 7 రోజులలోపు వాపసు లేదు.',
                        'approved' => true,
                    ]],
                ],
                'departures' => [[24, 'hyderabad', 30, 'Rajiv Gandhi International Airport', '05:00'], [24, 'bengaluru', 20, 'Kempegowda International Airport', '05:00'], [52, 'hyderabad', 30, 'Rajiv Gandhi International Airport', '05:00']],
            ],
        ];

        $out = [];

        foreach ($definitions as $key => $definition) {
            if ($definition['data']['temple_ids'] === []) {
                continue;
            }

            $package = PilgrimagePackage::query()->where('slug', $definition['slug'])->first();

            if ($package === null) {
                $package = $service->save(null, $operator, $definition['data'], $admin);
                $package->forceFill(['slug' => $definition['slug']])->save();
            } else {
                $package->forceFill([
                    'itinerary' => $definition['data']['itinerary'],
                    'translations' => $this->withTelugu($package->translations, $definition['data']['translations']['te']),
                ])->save();
            }

            $service->syncService($package->refresh());

            if ($package->status !== 'published') {
                $service->setStatus($package->refresh(), 'published', $admin);
            }

            if (! $package->departures()->where('starts_on', '>', now()->toDateString())->exists()) {
                foreach ($definition['departures'] as $row) {
                    [$days, $city, $seats, $point, $time] = $row;
                    $departures->create($package, $admin, [
                        'starts_on' => now('Asia/Kolkata')->addDays($days)->toDateString(),
                        'reporting_time' => $time,
                        'departure_city_id' => $cities[$city]->id,
                        'boarding_point' => $point,
                        'seats_total' => $seats,
                        'price_adult_minor' => $row[5] ?? null,
                    ]);
                }
            }

            foreach ($package->departures()->get() as $departure) {
                if (isset(self::BOARDING_POINTS[$departure->boarding_point])) {
                    $departure->forceFill(['translations' => $this->withTelugu($departure->translations, ['boarding_point' => self::BOARDING_POINTS[$departure->boarding_point], 'approved' => true])])->save();
                }
            }

            $out[$key] = $package->refresh();
        }

        return $out;
    }

    /**
     * Merge Telugu fields into a translations array, keeping other stored keys.
     *
     * @param  array<string, mixed>|null  $translations
     * @param  array<string, mixed>  $telugu
     * @return array<string, mixed>
     */
    private function withTelugu(?array $translations, array $telugu): array
    {
        $translations ??= [];
        $translations['te'] = [...($translations['te'] ?? []), ...$telugu];

        return $translations;
    }

    /**
     * One package proposal waiting in the partner-changes queue.
     *
     * @param  array<string, City>  $cities
     * @param  array<string, Temple>  $temples
     */
    private function pendingProposal(Provider $operator, User $user, array $cities, array $temples): void
    {
        if (! isset($temples['bhadrachalam'])) {
            return;
        }

        $telugu = [
            'title' => 'భద్రాచలం శ్రీరామ నవమి యాత్ర 1 రాత్రి / 2 రోజులు',
            'summary' => 'శ్రీరామ నవమికి భద్రాచలం శ్రీ సీతా రామచంద్ర స్వామి ఆలయ దర్శనం, పర్ణశాల సందర్శన మరియు గోదావరి పడవ ప్రయాణం.',
            'description' => 'హైదరాబాద్ నుండి బస్సు, భద్రాచలంలో దర్శనం, పర్ణశాల మరియు గోదావరి ఘాట్ సందర్శన, మరుసటి రోజు సాయంత్రం తిరుగు ప్రయాణం.',
            'inclusions' => ['ఏసీ బస్సు', 'ఒక రాత్రి బస', 'అల్పాహారం'],
            'exclusions' => ['కల్యాణం మరియు దర్శన టికెట్లు'],
            'accessibility_notes' => 'శ్రీరామ నవమి సమయంలో భారీ రద్దీ ఉంటుంది.',
            'cancellation_terms' => 'ప్రయాణానికి 5 రోజుల ముందు వరకు పూర్తి వాపసు.',
            'approved' => true,
        ];
        $itinerary = [
            ['title' => 'Hyderabad to Bhadrachalam', 'details' => 'Early start, darshan in the afternoon, Godavari ghat in the evening.', 'te_title' => 'హైదరాబాద్ నుండి భద్రాచలం', 'te_details' => 'తెల్లవారుజామున బయలుదేరి, మధ్యాహ్నం దర్శనం, సాయంత్రం గోదావరి ఘాట్.'],
            ['title' => 'Parnasala and return', 'details' => 'Parnasala visit and return to Hyderabad.', 'te_title' => 'పర్ణశాల మరియు తిరుగు ప్రయాణం', 'te_details' => 'పర్ణశాల సందర్శన తర్వాత హైదరాబాద్‌కు తిరుగు ప్రయాణం.'],
        ];

        $pending = PartnerSubmission::query()->pending()->where('provider_id', $operator->id)->where('subject_type', PartnerSubmission::SUBJECT_PACKAGE)->latest('id')->first();

        if ($pending !== null) {
            $data = $pending->data ?? [];
            $data['itinerary'] = $itinerary;
            $data['translations'] = $this->withTelugu($data['translations'] ?? null, $telugu);
            $pending->forceFill(['data' => $data])->save();

            return;
        }

        app(PartnerSubmissions::class)->submit($operator, $user, PartnerSubmission::SUBJECT_PACKAGE, null, 'create', [
            'title' => 'Bhadrachalam Sri Rama Navami yatra 1N/2D',
            'summary' => 'Sri Sita Ramachandra Swamy temple at Bhadrachalam for Sri Rama Navami, with Parnasala and a Godavari boat ride.',
            'description' => 'Coach from Hyderabad, darshan at Bhadrachalam, a visit to Parnasala and the Godavari ghat, and return the next evening.',
            'temple_ids' => [$temples['bhadrachalam']->id],
            'departure_city_ids' => [$cities['hyderabad']->id],
            'duration_days' => 2,
            'duration_nights' => 1,
            'itinerary' => $itinerary,
            'inclusions' => ['AC coach', 'One night stay', 'Breakfast'],
            'exclusions' => ['Kalyanam and darshan tickets'],
            'transport_mode' => 'bus',
            'stay_category' => 'budget',
            'group_size_min' => 15,
            'group_size_max' => 40,
            'elderly_friendly' => true,
            'accessibility_notes' => 'Expect heavy crowds during Sri Rama Navami.',
            'cover_image_path' => null,
            'price_adult_minor' => 349900,
            'price_child_minor' => 249900,
            'cancellation_terms' => 'Full refund up to 5 days before departure.',
            'translations' => ['te' => $telugu],
        ], 'New package: Bhadrachalam Sri Rama Navami yatra 1N/2D');
    }

    /**
     * Two trip requests from the demo devotee: one new (with a pooja at Tirumala) and one with
     * an offer waiting for payment.
     *
     * @param  array<string, PilgrimagePackage>  $packages
     */
    private function demoTrips(array $packages, Provider $operator): void
    {
        $devotee = User::query()->where('email', 'devotee@templeastro.test')->first();
        $operatorUser = $operator->user;

        if ($devotee === null || $operatorUser === null || ! isset($packages['tirumala'], $packages['srisailam'])) {
            return;
        }

        $trips = app(TripRequestService::class);
        $tirumala = PilgrimageDeparture::query()->where('pilgrimage_package_id', $packages['tirumala']->id)->open()->first();
        $srisailam = PilgrimageDeparture::query()->where('pilgrimage_package_id', $packages['srisailam']->id)->open()->first();

        if ($tirumala) {
            $options = collect(app(PilgrimageCatalog::class)->poojaOptions($packages['tirumala']))->first(fn (array $o) => $o['services'] !== []);

            $trips->submit($devotee, $tirumala, [
                'adults' => 3,
                'children' => 1,
                'seniors' => 2,
                'needs' => ['senior_care', 'satvik_food'],
                'travellers' => [['name' => 'Lakshmi Prasanna', 'age' => 38], ['name' => 'Suryanarayana Rao', 'age' => 67], ['name' => 'Kamala Devi', 'age' => 63], ['name' => 'Aditya', 'age' => 9]],
                'contact_name' => 'Lakshmi Prasanna',
                'contact_phone' => '+91 98480 12345',
                'notes' => 'Two senior citizens; please give lower berths.',
                'pooja' => $options ? ['temple_id' => $options['temple_id'], 'service_id' => $options['services'][0]['id'], 'day' => 2, 'gotra' => 'Bharadwaja'] : null,
            ], 'seed-trip-tirumala');
        }

        if ($srisailam) {
            $booking = $trips->submit($devotee, $srisailam, [
                'adults' => 2,
                'children' => 0,
                'needs' => [],
                'travellers' => [['name' => 'Lakshmi Prasanna', 'age' => 38], ['name' => 'Srinivas', 'age' => 41]],
                'contact_name' => 'Lakshmi Prasanna',
                'contact_phone' => '+91 98480 12345',
            ], 'seed-trip-srisailam');

            if ($booking->quotes()->doesntExist()) {
                $trip = $booking->trip()->with('departure.package')->first();
                $suggestion = app(TripOffers::class)->suggestion($trip);
                app(TripOffers::class)->issue($booking, [
                    'base_minor' => $suggestion['base_minor'],
                    'tax_minor' => $suggestion['tax_minor'],
                    'notes' => $suggestion['breakdown'].'. Twin-sharing room, AC car.',
                    'expires_in_hours' => 72,
                ], $operatorUser);
            }
        }
    }
}
