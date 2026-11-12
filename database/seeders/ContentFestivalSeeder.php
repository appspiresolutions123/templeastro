<?php

namespace Database\Seeders;

use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Festival definitions and their 2026–2027 occurrences (REQ F01–F02). Each occurrence is a
 * separate reviewed record; there is no automatic annual rollover. Dates were cross-checked
 * against the demo almanac computation and must be verified against the approved Panchangam.
 */
class ContentFestivalSeeder extends Seeder
{
    private const SOURCE = 'Editorial seed — verify against approved Panchangam';

    /**
     * Seed festivals and occurrences.
     */
    public function run(): void
    {
        $reviewer = User::where('email', 'reviewer@templeastro.test')->first();

        foreach ($this->festivals() as $definition) {
            $festival = Festival::updateOrCreate(['slug' => $definition['slug']], [
                'name' => $definition['name'],
                'deity' => $definition['deity'],
                'summary' => $definition['summary'],
                'significance' => $definition['significance'],
                'observances' => $definition['observances'],
                'accent' => $definition['accent'],
                'status' => 'published',
                'translations' => ['te' => [...$definition['te'], 'approved' => true]],
            ]);

            foreach ($definition['occurrences'] as $occurrence) {
                [$region, $convention, $starts, $ends, $note, $noteTelugu, $isPrimary] = $occurrence + [6 => true];

                $existing = FestivalOccurrence::query()
                    ->where('festival_id', $festival->id)
                    ->where('region', $region)
                    ->where('year', (int) substr($starts, 0, 4))
                    ->first() ?? new FestivalOccurrence(['festival_id' => $festival->id, 'region' => $region, 'year' => (int) substr($starts, 0, 4)]);

                $existing->fill([
                    'convention' => $convention,
                    'starts_on' => $starts,
                    'ends_on' => $ends,
                    'timing_note' => $note,
                    'translations' => $note ? ['te' => ['timing_note' => $noteTelugu, 'approved' => true]] : null,
                    'sources' => [['label' => self::SOURCE, 'checked_at' => '2026-10-20']],
                    'is_primary' => $isPrimary,
                    'status' => 'published',
                    'reviewed_by' => $reviewer?->id,
                    'reviewed_at' => '2026-10-20 10:00:00',
                ])->save();
            }
        }
    }

    /**
     * @return list<array{slug: string, name: string, deity: string, accent: string, summary: string, significance: string, observances: list<string>, te: array{name: string, deity: string, summary: string, significance: string, observances: list<string>}, occurrences: list<array{0: string, 1: string, 2: string, 3: ?string, 4: string, 5: string, 6?: bool}>}>
     */
    private function festivals(): array
    {
        $amanta = 'Amanta (lunar)';
        $purnimanta = 'Purnimanta (lunar)';
        $solar = 'Solar (sidereal)';
        $weekly = 'Weekday observance';

        return [
            [
                'slug' => 'makara-sankranti', 'name' => 'Makara Sankranti', 'deity' => 'Surya', 'accent' => '#FFC83D',
                'summary' => 'The harvest festival marking the Sun’s entry into Makara (Capricorn), celebrated over three days in the Telugu states.',
                'significance' => 'Sankranti marks the Sun’s movement into the sign of Makara and the start of Uttarayana, the Sun’s northward course. In the Telugu states it is the year’s great harvest festival: homes are cleaned for Bhogi, rangoli (muggulu) decorate courtyards, and families gather to thank the Sun, the land, cattle and ancestors.',
                'observances' => ['Bhogi bonfire on the first morning', 'Muggulu (rangoli) and haridasu songs', 'Pongali cooked with the new harvest', 'Kanuma: honouring cattle', 'Remembering ancestors with offerings'],
                'te' => [
                    'name' => 'మకర సంక్రాంతి',
                    'deity' => 'సూర్య భగవానుడు',
                    'summary' => 'మకర రాశిలోకి సూర్యుడు ప్రవేశించే సందర్భాన్ని సూచించే పంటల పండుగ; తెలుగు రాష్ట్రాల్లో మూడు రోజుల పాటు జరుపుకుంటారు.',
                    'significance' => 'సూర్యుడు మకర రాశిలోకి ప్రవేశించడాన్ని, సూర్యుని ఉత్తర దిశ పయనమైన ఉత్తరాయణం ప్రారంభాన్ని సంక్రాంతి సూచిస్తుంది. తెలుగు రాష్ట్రాల్లో ఇది ఏడాదిలోని అతిపెద్ద పంటల పండుగ: భోగి కోసం ఇళ్లను శుభ్రం చేస్తారు, ముంగిళ్లను ముగ్గులతో అలంకరిస్తారు, కుటుంబాలన్నీ ఒక్కచోట చేరి సూర్యునికి, భూమికి, పశువులకు, పూర్వీకులకు కృతజ్ఞతలు తెలుపుకుంటాయి.',
                    'observances' => ['మొదటి రోజు ఉదయం భోగి మంటలు', 'ముగ్గులు, హరిదాసుల పాటలు', 'కొత్త పంటతో పొంగలి వండటం', 'కనుమ: పశువులను పూజించడం', 'నైవేద్యాలతో పూర్వీకులను స్మరించుకోవడం'],
                ],
                'occurrences' => [
                    ['Telugu states', $solar, '2026-01-13', '2026-01-15', 'Bhogi 13 Jan, Sankranti 14 Jan, Kanuma 15 Jan.', 'భోగి జనవరి 13, సంక్రాంతి జనవరి 14, కనుమ జనవరి 15.'],
                    ['Telugu states', $solar, '2027-01-14', '2027-01-16', 'The Sun enters Makara on the night of 14 Jan, so most calendars observe Sankranti on 15 Jan (Bhogi 14 Jan, Kanuma 16 Jan). Confirm with your local almanac.', 'జనవరి 14 రాత్రి సూర్యుడు మకర రాశిలోకి ప్రవేశిస్తాడు, అందువల్ల చాలా పంచాంగాలు సంక్రాంతిని జనవరి 15న పాటిస్తాయి (భోగి జనవరి 14, కనుమ జనవరి 16). మీ స్థానిక పంచాంగంతో నిర్ధారించుకోండి.'],
                ],
            ],
            [
                'slug' => 'ratha-saptami', 'name' => 'Ratha Saptami', 'deity' => 'Surya', 'accent' => '#FF9F43',
                'summary' => 'A day of worship of Surya on the seventh lunar day of the bright half of Magha.',
                'significance' => 'Ratha Saptami honours Surya, pictured riding a chariot drawn by seven horses. Many temples take the deity out on a sequence of vahanams through the day, and households greet the morning sun with an early bath and offerings.',
                'observances' => ['Early bath, traditionally with arka (jilledu) leaves', 'Arghya (water offering) to the rising sun', 'Rangoli of a chariot at the doorstep', 'Temple vahana sevas'],
                'te' => [
                    'name' => 'రథ సప్తమి',
                    'deity' => 'సూర్య భగవానుడు',
                    'summary' => 'మాఘ శుద్ధ సప్తమి నాడు సూర్య భగవానుని ఆరాధించే రోజు.',
                    'significance' => 'ఏడు గుర్రాలు లాగే రథంపై పయనించే సూర్య భగవానుని రథ సప్తమి నాడు పూజిస్తారు. చాలా ఆలయాల్లో ఆ రోజంతా వరుసగా వివిధ వాహనాలపై స్వామిని ఊరేగిస్తారు; ఇళ్లలో తెల్లవారుజామునే స్నానం చేసి, నైవేద్యాలతో ఉదయిస్తున్న సూర్యునికి స్వాగతం పలుకుతారు.',
                    'observances' => ['సంప్రదాయంగా జిల్లేడు (అర్క) ఆకులతో తెల్లవారుజామున స్నానం', 'ఉదయిస్తున్న సూర్యునికి అర్ఘ్యం (జల సమర్పణ)', 'గుమ్మం ముందు రథం ముగ్గు', 'ఆలయాల్లో వాహన సేవలు'],
                ],
                'occurrences' => [
                    ['Telugu states', $amanta, '2026-01-25', null, 'Magha Shukla Saptami.', 'మాఘ శుద్ధ సప్తమి.'],
                    ['Telugu states', $amanta, '2027-02-13', null, 'Magha Shukla Saptami.', 'మాఘ శుద్ధ సప్తమి.'],
                ],
            ],
            [
                'slug' => 'maha-shivaratri', 'name' => 'Maha Shivaratri', 'deity' => 'Shiva', 'accent' => '#3D6DFF',
                'summary' => 'The great night of Lord Shiva, observed with fasting, abhishekam and night-long vigil.',
                'significance' => 'Maha Shivaratri falls on the fourteenth lunar day of the dark half before the new moon of Phalguna (Magha in the amanta reckoning). Devotees fast, offer abhishekam and bilva leaves to the Shiva linga through the four watches of the night, and keep vigil (jagarana) with chanting and stories.',
                'observances' => ['Fasting through the day', 'Abhishekam with water, milk and bilva leaves', 'Chanting Om Namah Shivaya and the Rudram', 'Night vigil across four yamas'],
                'te' => [
                    'name' => 'మహా శివరాత్రి',
                    'deity' => 'శివుడు',
                    'summary' => 'ఉపవాసం, అభిషేకం, రాత్రంతా జాగరణతో జరుపుకునే శివుని మహా రాత్రి.',
                    'significance' => 'ఫాల్గుణ మాస (అమాంత పద్ధతిలో మాఘ మాస) అమావాస్యకు ముందు వచ్చే కృష్ణ పక్ష చతుర్దశి నాడు మహా శివరాత్రి వస్తుంది. భక్తులు ఉపవాసం ఉండి, రాత్రి నాలుగు జాములలోనూ శివలింగానికి అభిషేకం చేసి బిల్వ పత్రాలు సమర్పిస్తారు; మంత్ర జపం, కథా శ్రవణంతో జాగరణ చేస్తారు.',
                    'observances' => ['పగలంతా ఉపవాసం', 'నీరు, పాలు, బిల్వ పత్రాలతో అభిషేకం', 'ఓం నమః శివాయ, రుద్రం పఠనం', 'నాలుగు జాముల రాత్రి జాగరణ'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-02-15', null, 'Chaturdashi prevails through the night of 15 Feb.', 'ఫిబ్రవరి 15 రాత్రంతా చతుర్దశి ఉంటుంది.'],
                    ['Pan-India', $amanta, '2027-03-06', null, 'Chaturdashi prevails through the night of 6 Mar.', 'మార్చి 6 రాత్రంతా చతుర్దశి ఉంటుంది.'],
                ],
            ],
            [
                'slug' => 'ugadi', 'name' => 'Ugadi', 'deity' => 'Brahma', 'accent' => '#22C55E',
                'summary' => 'The Telugu and Kannada new year, on the first day of the bright half of Chaitra.',
                'significance' => 'Ugadi begins the lunar new year (a new samvatsara in the sixty-year cycle). Families prepare Ugadi pachadi, a chutney of six tastes that stands for the mix of experiences the year may bring, and listen to the Panchanga Sravanam — a public reading of the year’s almanac.',
                'observances' => ['Oil bath and new clothes', 'Mango-leaf torans at the doorway', 'Ugadi pachadi with six tastes', 'Panchanga Sravanam'],
                'te' => [
                    'name' => 'ఉగాది',
                    'deity' => 'బ్రహ్మ',
                    'summary' => 'చైత్ర శుద్ధ పాడ్యమి నాడు వచ్చే తెలుగు, కన్నడ నూతన సంవత్సరం.',
                    'significance' => 'ఉగాదితో చాంద్రమాన నూతన సంవత్సరం (అరవై సంవత్సరాల చక్రంలో ఒక కొత్త సంవత్సరం) ప్రారంభమవుతుంది. ఏడాదిలో ఎదురయ్యే అనుభవాల మేళవింపుకు ప్రతీకగా కుటుంబాలు షడ్రుచుల ఉగాది పచ్చడిని తయారు చేస్తాయి; ఆ సంవత్సర పంచాంగాన్ని బహిరంగంగా చదివి వినిపించే పంచాంగ శ్రవణాన్ని వింటాయి.',
                    'observances' => ['తలంటు స్నానం, కొత్త బట్టలు', 'గుమ్మానికి మామిడి తోరణాలు', 'షడ్రుచుల ఉగాది పచ్చడి', 'పంచాంగ శ్రవణం'],
                ],
                'occurrences' => [
                    ['Telugu states and Karnataka', $amanta, '2026-03-19', null, 'Beginning of Parabhava samvatsara.', 'పరాభవ నామ సంవత్సర ప్రారంభం.'],
                    ['Telugu states and Karnataka', $amanta, '2027-04-07', null, 'Beginning of Plavanga samvatsara.', 'ప్లవంగ నామ సంవత్సర ప్రారంభం.'],
                ],
            ],
            [
                'slug' => 'sri-rama-navami', 'name' => 'Sri Rama Navami', 'deity' => 'Rama', 'accent' => '#F2414D',
                'summary' => 'The birth of Lord Rama, celebrated on Chaitra Shukla Navami with the Sita Rama Kalyanam.',
                'significance' => 'Sri Rama Navami celebrates the birth of Lord Rama at midday on the ninth lunar day of Chaitra. In the Telugu states the festival is marked by the Sita Rama Kalyanam — the celestial wedding — performed with great ceremony at Bhadrachalam and in neighbourhood pandals.',
                'observances' => ['Reading or listening to the Ramayana', 'Sita Rama Kalyanam', 'Panakam and vadapappu as prasadam', 'Bhajans in community pandals'],
                'te' => [
                    'name' => 'శ్రీ రామ నవమి',
                    'deity' => 'శ్రీ రాముడు',
                    'summary' => 'చైత్ర శుద్ధ నవమి నాడు సీతారామ కళ్యాణంతో జరుపుకునే శ్రీ రాముని జన్మదినం.',
                    'significance' => 'చైత్ర మాసంలో నవమి తిథి నాడు మధ్యాహ్నం శ్రీ రాముడు జన్మించిన సందర్భాన్ని శ్రీ రామ నవమిగా జరుపుకుంటారు. తెలుగు రాష్ట్రాల్లో ఈ పండుగ సందర్భంగా భద్రాచలంలోను, స్థానిక పందిళ్లలోను సీతారామ కళ్యాణాన్ని — దివ్య వివాహాన్ని — వైభవంగా నిర్వహిస్తారు.',
                    'observances' => ['రామాయణ పఠనం లేదా శ్రవణం', 'సీతారామ కళ్యాణం', 'ప్రసాదంగా పానకం, వడపప్పు', 'సామూహిక పందిళ్లలో భజనలు'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-03-26', null, 'Navami tithi at midday on 26 Mar.', 'మార్చి 26 మధ్యాహ్నం నవమి తిథి.'],
                    ['Pan-India', $amanta, '2027-04-15', null, 'Navami tithi at midday on 15 Apr.', 'ఏప్రిల్ 15 మధ్యాహ్నం నవమి తిథి.'],
                ],
            ],
            [
                'slug' => 'hanuman-jayanti', 'name' => 'Hanuman Jayanti', 'deity' => 'Hanuman', 'accent' => '#FF7A45',
                'summary' => 'The appearance day of Lord Hanuman — observed on different dates in different regional traditions.',
                'significance' => 'Traditions differ on when Hanuman Jayanti is observed. Much of North India observes it on Chaitra Purnima. In the Telugu states it is commonly observed on Vaishakha Bahula Dashami, at the close of a forty-day Hanuman deeksha that begins on Chaitra Purnima. Both observances are legitimate; follow your family or temple tradition.',
                'observances' => ['Hanuman Chalisa and Sundarakanda parayanam', 'Offering sindoor and tamalapaku (betel leaf) garlands', 'Completion of Hanuman deeksha (Telugu states)', 'Temple processions'],
                'te' => [
                    'name' => 'హనుమాన్ జయంతి',
                    'deity' => 'ఆంజనేయ స్వామి',
                    'summary' => 'ఆంజనేయ స్వామి జయంతి — వివిధ ప్రాంతీయ సంప్రదాయాల్లో వేర్వేరు తేదీల్లో జరుపుకుంటారు.',
                    'significance' => 'హనుమాన్ జయంతిని ఎప్పుడు జరుపుకోవాలనే విషయంలో సంప్రదాయాలు వేర్వేరుగా ఉన్నాయి. ఉత్తర భారతదేశంలో చాలా ప్రాంతాల్లో చైత్ర పూర్ణిమ నాడు జరుపుకుంటారు. తెలుగు రాష్ట్రాల్లో సాధారణంగా చైత్ర పూర్ణిమ నాడు ప్రారంభమయ్యే నలభై రోజుల హనుమాన్ దీక్ష ముగింపుగా వైశాఖ బహుళ దశమి నాడు జరుపుకుంటారు. రెండు ఆచారాలూ సముచితమైనవే; మీ కుటుంబ లేదా ఆలయ సంప్రదాయాన్ని అనుసరించండి.',
                    'observances' => ['హనుమాన్ చాలీసా, సుందరకాండ పారాయణం', 'సిందూరం, తమలపాకుల మాలల సమర్పణ', 'హనుమాన్ దీక్ష విరమణ (తెలుగు రాష్ట్రాలు)', 'ఆలయ ఊరేగింపులు'],
                ],
                'occurrences' => [
                    ['Telugu states', $amanta, '2026-05-12', null, 'Vaishakha Bahula Dashami.', 'వైశాఖ బహుళ దశమి.', true],
                    ['North India', $purnimanta, '2026-04-02', null, 'Chaitra Purnima.', 'చైత్ర పూర్ణిమ.', false],
                    ['Telugu states', $amanta, '2027-05-31', null, 'Vaishakha Bahula Dashami.', 'వైశాఖ బహుళ దశమి.', true],
                    ['North India', $purnimanta, '2027-04-20', null, 'Chaitra Purnima.', 'చైత్ర పూర్ణిమ.', false],
                ],
            ],
            [
                'slug' => 'bonalu', 'name' => 'Bonalu', 'deity' => 'Mahakali', 'accent' => '#F2414D',
                'summary' => 'Telangana’s festival of the Goddess, celebrated on the Sundays of the Ashada month.',
                'significance' => 'Bonalu honours the village mother goddesses — Mahakali, Yellamma, Pochamma, Peddamma and others. Women carry bonam, a decorated pot of cooked rice with milk and jaggery, to the temple as an offering of thanks. The celebrations move across the twin cities through the month, from Golconda to Secunderabad (Lashkar) and the Old City.',
                'observances' => ['Carrying the decorated bonam pot', 'Potharaju dances and processions', 'Rangam — the oracle on the day after', 'Ghatam procession'],
                'te' => [
                    'name' => 'బోనాలు',
                    'deity' => 'మహంకాళి అమ్మవారు',
                    'summary' => 'ఆషాఢ మాస ఆదివారాల్లో జరుపుకునే తెలంగాణ అమ్మవారి పండుగ.',
                    'significance' => 'బోనాల పండుగలో గ్రామదేవతలైన మహంకాళి, ఎల్లమ్మ, పోచమ్మ, పెద్దమ్మ తదితర అమ్మవార్లను పూజిస్తారు. మహిళలు పాలు, బెల్లంతో వండిన అన్నాన్ని అలంకరించిన కుండలో బోనంగా పెట్టి, కృతజ్ఞతా నైవేద్యంగా ఆలయానికి తీసుకువెళతారు. నెల పొడవునా గోల్కొండ నుండి సికింద్రాబాద్ (లష్కర్), పాతబస్తీ వరకు జంట నగరాల్లో ఉత్సవాలు సాగుతాయి.',
                    'observances' => ['అలంకరించిన బోనం కుండను మోసుకెళ్లడం', 'పోతరాజుల నృత్యాలు, ఊరేగింపులు', 'మరుసటి రోజు రంగం — భవిష్యవాణి', 'ఘటం ఊరేగింపు'],
                ],
                'occurrences' => [
                    ['Telangana', $weekly, '2026-07-19', '2026-08-09', 'Sundays of Ashada: 19 Jul, 26 Jul, 2 Aug and 9 Aug. Each temple announces its own day.', 'ఆషాఢ ఆదివారాలు: జూలై 19, జూలై 26, ఆగస్టు 2, ఆగస్టు 9. ప్రతి ఆలయం తన రోజును విడిగా ప్రకటిస్తుంది.'],
                    ['Telangana', $weekly, '2027-07-11', '2027-08-01', 'Sundays of Ashada: 11 Jul, 18 Jul, 25 Jul and 1 Aug. Each temple announces its own day.', 'ఆషాఢ ఆదివారాలు: జూలై 11, జూలై 18, జూలై 25, ఆగస్టు 1. ప్రతి ఆలయం తన రోజును విడిగా ప్రకటిస్తుంది.'],
                ],
            ],
            [
                'slug' => 'guru-purnima', 'name' => 'Guru Purnima', 'deity' => 'Vyasa', 'accent' => '#A855F7',
                'summary' => 'The full moon of Ashadha, dedicated to teachers and to Sage Veda Vyasa.',
                'significance' => 'Guru Purnima, also called Vyasa Purnima, honours Sage Veda Vyasa and every teacher who passes on knowledge. Students and disciples offer respect to their gurus, and many begin the four-month Chaturmasya observance around this time.',
                'observances' => ['Vyasa puja', 'Offering respects to one’s teachers', 'Study and recitation of scripture'],
                'te' => [
                    'name' => 'గురు పూర్ణిమ',
                    'deity' => 'వేద వ్యాసుడు',
                    'summary' => 'గురువులకు, వేద వ్యాస మహర్షికి అంకితమైన ఆషాఢ పూర్ణిమ.',
                    'significance' => 'వ్యాస పూర్ణిమ అని కూడా పిలిచే గురు పూర్ణిమ నాడు వేద వ్యాస మహర్షిని, జ్ఞానాన్ని అందించే ప్రతి గురువును గౌరవిస్తారు. విద్యార్థులు, శిష్యులు తమ గురువులకు నమస్కరిస్తారు; చాలా మంది ఈ సమయంలోనే నాలుగు నెలల చాతుర్మాస్య వ్రతాన్ని ప్రారంభిస్తారు.',
                    'observances' => ['వ్యాస పూజ', 'గురువులకు నమస్కారం', 'శాస్త్ర అధ్యయనం, పారాయణం'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-07-29', null, 'Ashadha Purnima.', 'ఆషాఢ పూర్ణిమ.'],
                    ['Pan-India', $amanta, '2027-07-18', null, 'Ashadha Purnima.', 'ఆషాఢ పూర్ణిమ.'],
                ],
            ],
            [
                'slug' => 'varalakshmi-vratam', 'name' => 'Varalakshmi Vratam', 'deity' => 'Lakshmi', 'accent' => '#FFC83D',
                'summary' => 'A household vratam to Goddess Lakshmi on the Friday before the Shravana full moon.',
                'significance' => 'Varalakshmi Vratam is performed by women in many Telugu, Kannada and Tamil households to invoke Goddess Lakshmi, the bestower of boons, for the well-being of the family. A kalasham decorated as the Goddess is worshipped, the vratam story is read, and a sacred thread (toram) is tied on the wrist.',
                'observances' => ['Kalasha sthapana decorated as the Goddess', 'Reading the vratam katha', 'Tying the nine-knotted toram', 'Inviting neighbours for tambulam'],
                'te' => [
                    'name' => 'వరలక్ష్మీ వ్రతం',
                    'deity' => 'లక్ష్మీ దేవి',
                    'summary' => 'శ్రావణ పూర్ణిమకు ముందు వచ్చే శుక్రవారం లక్ష్మీ దేవికి చేసే గృహ వ్రతం.',
                    'significance' => 'కుటుంబ క్షేమం కోసం వరాలిచ్చే లక్ష్మీ దేవిని ఆవాహన చేస్తూ అనేక తెలుగు, కన్నడ, తమిళ కుటుంబాల్లో మహిళలు వరలక్ష్మీ వ్రతం చేస్తారు. అమ్మవారిగా అలంకరించిన కలశాన్ని పూజించి, వ్రత కథ చదివి, చేతికి పవిత్రమైన తోరం కట్టుకుంటారు.',
                    'observances' => ['అమ్మవారిగా అలంకరించిన కలశ స్థాపన', 'వ్రత కథ పఠనం', 'తొమ్మిది ముడుల తోరం కట్టుకోవడం', 'తాంబూలం కోసం ఇరుగుపొరుగును ఆహ్వానించడం'],
                ],
                'occurrences' => [
                    ['Telugu states', $amanta, '2026-08-21', null, 'Friday before Shravana Purnima (28 Aug falls on a Friday; most households observe the preceding Friday — confirm your family custom).', 'శ్రావణ పూర్ణిమకు ముందు వచ్చే శుక్రవారం (ఆగస్టు 28 శుక్రవారం అవుతుంది; చాలా కుటుంబాలు దానికి ముందు శుక్రవారం పాటిస్తాయి — మీ కుటుంబ ఆచారాన్ని నిర్ధారించుకోండి).'],
                    ['Telugu states', $amanta, '2027-08-13', null, 'Friday before Shravana Purnima.', 'శ్రావణ పూర్ణిమకు ముందు వచ్చే శుక్రవారం.'],
                ],
            ],
            [
                'slug' => 'krishna-janmashtami', 'name' => 'Sri Krishna Janmashtami', 'deity' => 'Krishna', 'accent' => '#3D6DFF',
                'summary' => 'The birth of Lord Krishna at midnight on the eighth day of the waning moon.',
                'significance' => 'Janmashtami (Gokulashtami) celebrates the midnight birth of Lord Krishna. Devotees fast until midnight, decorate homes with small footprints leading in from the doorway, and prepare offerings of butter, milk sweets and fruits. Some Vaishnava communities fix the date by the Rohini nakshatra and may observe a day later.',
                'observances' => ['Fasting until midnight', 'Krishna’s footprints drawn at the doorway', 'Uttiyadi / dahi handi', 'Bhagavata readings and bhajans'],
                'te' => [
                    'name' => 'శ్రీ కృష్ణ జన్మాష్టమి',
                    'deity' => 'శ్రీ కృష్ణుడు',
                    'summary' => 'కృష్ణ పక్ష అష్టమి నాడు అర్ధరాత్రి శ్రీ కృష్ణుడు జన్మించిన పర్వదినం.',
                    'significance' => 'జన్మాష్టమి (గోకులాష్టమి) నాడు అర్ధరాత్రి శ్రీ కృష్ణుడు జన్మించిన సందర్భాన్ని జరుపుకుంటారు. భక్తులు అర్ధరాత్రి వరకు ఉపవాసం ఉంటారు, గుమ్మం నుండి ఇంట్లోకి చిన్ని పాదముద్రలు వేసి అలంకరిస్తారు, వెన్న, పాల మిఠాయిలు, పండ్లతో నైవేద్యాలు సిద్ధం చేస్తారు. కొన్ని వైష్ణవ సంప్రదాయాలు రోహిణి నక్షత్రం ఆధారంగా తేదీని నిర్ణయించి ఒక రోజు తర్వాత పాటించవచ్చు.',
                    'observances' => ['అర్ధరాత్రి వరకు ఉపవాసం', 'గుమ్మం వద్ద కృష్ణుని పాదముద్రలు', 'ఉట్టి కొట్టడం / దహీ హండీ', 'భాగవత పఠనం, భజనలు'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-09-04', null, 'Ashtami at midnight (Smarta reckoning).', 'అర్ధరాత్రి అష్టమి (స్మార్త పద్ధతి).'],
                    ['Pan-India', $amanta, '2027-08-24', null, 'Ashtami at midnight (Smarta reckoning).', 'అర్ధరాత్రి అష్టమి (స్మార్త పద్ధతి).'],
                ],
            ],
            [
                'slug' => 'vinayaka-chavithi', 'name' => 'Vinayaka Chavithi', 'deity' => 'Ganesha', 'accent' => '#FFC83D',
                'summary' => 'The birth festival of Lord Ganesha on Bhadrapada Shukla Chaturthi.',
                'significance' => 'Vinayaka Chavithi welcomes Lord Ganesha into homes and community pandals. Families worship a clay image with twenty-one kinds of leaves (patri), read the Vinayaka vratha katha and offer undrallu and kudumulu. Many communities now prefer natural clay images and home immersion to protect lakes.',
                'observances' => ['Clay Ganesha and patri puja', 'Vinayaka vratha katha', 'Undrallu and kudumulu as naivedyam', 'Immersion (nimajjanam) after 1–11 days'],
                'te' => [
                    'name' => 'వినాయక చవితి',
                    'deity' => 'వినాయకుడు',
                    'summary' => 'భాద్రపద శుద్ధ చతుర్థి నాడు వినాయకుని జన్మోత్సవం.',
                    'significance' => 'వినాయక చవితి నాడు ఇళ్లలోకి, సామూహిక పందిళ్లలోకి వినాయకుని ఆహ్వానిస్తారు. కుటుంబాలు మట్టి విగ్రహాన్ని ఇరవై ఒక్క రకాల పత్రితో పూజించి, వినాయక వ్రత కథ చదివి, ఉండ్రాళ్లు, కుడుములు నైవేద్యంగా సమర్పిస్తాయి. చెరువులను కాపాడేందుకు ఇప్పుడు చాలా సమూహాలు సహజ మట్టి విగ్రహాలను, ఇంట్లోనే నిమజ్జనాన్ని ఎంచుకుంటున్నాయి.',
                    'observances' => ['మట్టి వినాయకుడు, పత్రి పూజ', 'వినాయక వ్రత కథ', 'నైవేద్యంగా ఉండ్రాళ్లు, కుడుములు', '1–11 రోజుల తర్వాత నిమజ్జనం'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-09-14', null, 'Chaturthi at midday on 14 Sep.', 'సెప్టెంబర్ 14 మధ్యాహ్నం చతుర్థి.'],
                    ['Pan-India', $amanta, '2027-09-04', null, 'Chaturthi at midday on 4 Sep.', 'సెప్టెంబర్ 4 మధ్యాహ్నం చతుర్థి.'],
                ],
            ],
            [
                'slug' => 'bathukamma', 'name' => 'Bathukamma', 'deity' => 'Gauri', 'accent' => '#EC4899',
                'summary' => 'Telangana’s nine-day flower festival celebrating Goddess Gauri as Bathukamma.',
                'significance' => 'Bathukamma, “Mother, come alive”, is a festival of life and flowers. Women arrange seasonal flowers such as tangedu and gunugu into tall conical stacks, gather in a circle to sing and clap around them each evening, and finally float them in a lake or tank. It begins on Mahalaya Amavasya and ends with Saddula Bathukamma on Durgashtami.',
                'observances' => ['Arranging flowers in tiered stacks', 'Circle songs and clapping each evening', 'Nine named days from Engili Pula to Saddula Bathukamma', 'Immersion in a lake'],
                'te' => [
                    'name' => 'బతుకమ్మ',
                    'deity' => 'గౌరీ దేవి',
                    'summary' => 'గౌరీ దేవిని బతుకమ్మగా కొలిచే తెలంగాణ తొమ్మిది రోజుల పూల పండుగ.',
                    'significance' => '“బతుకమ్మ” అంటే “బతికి రావమ్మా” — ఇది జీవానికి, పూలకు సంబంధించిన పండుగ. మహిళలు తంగేడు, గునుగు వంటి కాలానుగుణ పూలను ఎత్తైన శంఖాకార దొంతరలుగా పేర్చి, ప్రతి సాయంత్రం వాటి చుట్టూ వలయంగా చేరి పాటలు పాడుతూ చప్పట్లు కొడతారు; చివరగా వాటిని చెరువులో లేదా కుంటలో నిమజ్జనం చేస్తారు. మహాలయ అమావాస్య నాడు ప్రారంభమై దుర్గాష్టమి నాడు సద్దుల బతుకమ్మతో ముగుస్తుంది.',
                    'observances' => ['పూలను అంచెలంచెలుగా పేర్చడం', 'ప్రతి సాయంత్రం వలయంగా పాటలు, చప్పట్లు', 'ఎంగిలి పూల నుండి సద్దుల బతుకమ్మ వరకు ఒక్కో పేరుతో తొమ్మిది రోజులు', 'చెరువులో నిమజ్జనం'],
                ],
                'occurrences' => [
                    ['Telangana', $amanta, '2026-10-10', '2026-10-18', 'Engili Pula Bathukamma on Mahalaya Amavasya; Saddula Bathukamma on Durgashtami.', 'మహాలయ అమావాస్య నాడు ఎంగిలి పూల బతుకమ్మ; దుర్గాష్టమి నాడు సద్దుల బతుకమ్మ.'],
                    ['Telangana', $amanta, '2027-09-29', '2027-10-07', 'Engili Pula Bathukamma on Mahalaya Amavasya; Saddula Bathukamma on Durgashtami.', 'మహాలయ అమావాస్య నాడు ఎంగిలి పూల బతుకమ్మ; దుర్గాష్టమి నాడు సద్దుల బతుకమ్మ.'],
                ],
            ],
            [
                'slug' => 'vijayadashami', 'name' => 'Vijayadashami (Dasara)', 'deity' => 'Durga', 'accent' => '#F2414D',
                'summary' => 'The tenth day after Navaratri, celebrating the victory of good over evil.',
                'significance' => 'Vijayadashami concludes Devi Navaratri and celebrates the Goddess’s victory over Mahishasura and Lord Rama’s victory over Ravana. It is considered an auspicious day to begin learning; in Telangana people exchange jammi (shami) leaves as a token of goodwill and visit the Palapitta bird for good fortune.',
                'observances' => ['Ayudha puja on the previous day', 'Shami puja and exchanging jammi leaves', 'Aksharabhyasam — beginning a child’s learning', 'Visiting temples of the Goddess'],
                'te' => [
                    'name' => 'విజయదశమి (దసరా)',
                    'deity' => 'దుర్గా దేవి',
                    'summary' => 'నవరాత్రుల తర్వాత వచ్చే పదవ రోజు — చెడుపై మంచి సాధించిన విజయానికి ప్రతీక.',
                    'significance' => 'విజయదశమితో దేవీ నవరాత్రులు ముగుస్తాయి; మహిషాసురునిపై అమ్మవారి విజయాన్ని, రావణునిపై శ్రీ రాముని విజయాన్ని ఈ రోజు జరుపుకుంటారు. విద్యారంభానికి ఇది శుభదినంగా భావిస్తారు; తెలంగాణలో సద్భావనకు గుర్తుగా జమ్మి (శమీ) ఆకులను ఇచ్చిపుచ్చుకుంటారు, శుభం కోసం పాలపిట్టను దర్శిస్తారు.',
                    'observances' => ['ముందు రోజు ఆయుధ పూజ', 'శమీ పూజ, జమ్మి ఆకుల మార్పిడి', 'అక్షరాభ్యాసం — పిల్లల విద్యారంభం', 'అమ్మవారి ఆలయాల దర్శనం'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-10-20', null, 'Dashami in the afternoon (aparahna) of 20 Oct.', 'అక్టోబర్ 20 మధ్యాహ్నం (అపరాహ్ణం) దశమి.'],
                    ['Pan-India', $amanta, '2027-10-09', null, 'Dashami in the afternoon (aparahna) of 9 Oct.', 'అక్టోబర్ 9 మధ్యాహ్నం (అపరాహ్ణం) దశమి.'],
                ],
            ],
            [
                'slug' => 'deepavali', 'name' => 'Deepavali', 'deity' => 'Lakshmi', 'accent' => '#FFC83D',
                'summary' => 'The festival of lamps — with Naraka Chaturdashi in the morning in the South and Lakshmi Puja on the new-moon evening.',
                'significance' => 'Deepavali celebrates light over darkness. In the Telugu states and much of South India the main observance is Naraka Chaturdashi, recalling Lord Krishna and Satyabhama’s victory over Narakasura, with an early oil bath; lamps are lit on the new-moon evening. In North India the focus is Lakshmi Puja on the Amavasya evening. Because the two observances follow different tithis, their dates can differ by a day.',
                'observances' => ['Early oil bath on Naraka Chaturdashi', 'Rows of lamps at dusk', 'Lakshmi puja in the evening', 'Sharing sweets with neighbours'],
                'te' => [
                    'name' => 'దీపావళి',
                    'deity' => 'లక్ష్మీ దేవి',
                    'summary' => 'దీపాల పండుగ — దక్షిణాదిలో ఉదయం నరక చతుర్దశి, అమావాస్య సాయంత్రం లక్ష్మీ పూజ.',
                    'significance' => 'చీకటిపై వెలుగు సాధించిన విజయాన్ని దీపావళి సూచిస్తుంది. తెలుగు రాష్ట్రాల్లో, దక్షిణ భారతదేశంలో చాలా ప్రాంతాల్లో ప్రధాన ఆచారం నరక చతుర్దశి — నరకాసురునిపై శ్రీ కృష్ణుడు, సత్యభామల విజయాన్ని స్మరించుకుంటూ తెల్లవారుజామునే తలంటు స్నానం చేస్తారు; అమావాస్య సాయంత్రం దీపాలు వెలిగిస్తారు. ఉత్తర భారతదేశంలో అమావాస్య సాయంత్రం జరిగే లక్ష్మీ పూజ ప్రధానం. ఈ రెండు ఆచారాలు వేర్వేరు తిథులను అనుసరిస్తాయి కాబట్టి వాటి తేదీలు ఒక రోజు తేడాగా ఉండవచ్చు.',
                    'observances' => ['నరక చతుర్దశి నాడు తెల్లవారుజామున తలంటు స్నానం', 'సంధ్యా సమయంలో దీపాల వరుసలు', 'సాయంత్రం లక్ష్మీ పూజ', 'ఇరుగుపొరుగుతో మిఠాయిలు పంచుకోవడం'],
                ],
                'occurrences' => [
                    ['Telugu states', $amanta, '2026-11-08', null, 'Naraka Chaturdashi at sunrise; Amavasya from late morning — lamps that evening.', 'సూర్యోదయ సమయంలో నరక చతుర్దశి; మధ్యాహ్నానికి ముందు నుండి అమావాస్య — ఆ సాయంత్రం దీపాలు.', true],
                    ['North India', $purnimanta, '2026-11-08', null, 'Lakshmi Puja on the Amavasya evening (pradosha).', 'అమావాస్య సాయంత్రం (ప్రదోష కాలంలో) లక్ష్మీ పూజ.', false],
                    ['Telugu states', $amanta, '2027-10-28', '2027-10-29', 'Naraka Chaturdashi on 28 Oct; Deepavali lamps on the Amavasya evening of 29 Oct.', 'అక్టోబర్ 28న నరక చతుర్దశి; అక్టోబర్ 29 అమావాస్య సాయంత్రం దీపావళి దీపాలు.', true],
                    ['North India', $purnimanta, '2027-10-29', null, 'Lakshmi Puja on the Amavasya evening (pradosha).', 'అమావాస్య సాయంత్రం (ప్రదోష కాలంలో) లక్ష్మీ పూజ.', false],
                ],
            ],
            [
                'slug' => 'karthika-purnima', 'name' => 'Karthika Purnima', 'deity' => 'Shiva', 'accent' => '#FF9F43',
                'summary' => 'The full moon of Kartika, when lamps are lit at temples, rivers and homes.',
                'significance' => 'The full moon of the Kartika month is one of the most sacred days of the year for both Shaiva and Vaishnava devotees. Lamps (deepams) are lit in great numbers, many people bathe in rivers at dawn, and the Satyanarayana vratam is commonly performed.',
                'observances' => ['Lighting 365 wicks (jyothi) at temples', 'River bath at dawn', 'Satyanarayana vratam', 'Floating lamps on water'],
                'te' => [
                    'name' => 'కార్తీక పౌర్ణమి',
                    'deity' => 'శివుడు',
                    'summary' => 'ఆలయాల్లో, నదీ తీరాల్లో, ఇళ్లలో దీపాలు వెలిగించే కార్తీక మాస పౌర్ణమి.',
                    'significance' => 'కార్తీక మాస పౌర్ణమి శైవ, వైష్ణవ భక్తులిద్దరికీ ఏడాదిలో అత్యంత పవిత్రమైన రోజుల్లో ఒకటి. పెద్ద సంఖ్యలో దీపాలు వెలిగిస్తారు, చాలా మంది తెల్లవారుజామునే నదీ స్నానం చేస్తారు, సత్యనారాయణ వ్రతం కూడా సాధారణంగా చేసుకుంటారు.',
                    'observances' => ['ఆలయాల్లో 365 వత్తుల జ్యోతి వెలిగించడం', 'తెల్లవారుజామున నదీ స్నానం', 'సత్యనారాయణ వ్రతం', 'నీటిలో దీపాలు వదలడం'],
                ],
                'occurrences' => [
                    ['Telugu states', $amanta, '2026-11-24', null, 'Purnima from sunrise to evening on 24 Nov.', 'నవంబర్ 24 సూర్యోదయం నుండి సాయంత్రం వరకు పూర్ణిమ.'],
                    ['Telugu states', $amanta, '2027-11-13', null, 'Purnima begins on the afternoon of 13 Nov and ends on the morning of 14 Nov; calendars differ on the observance day — confirm locally.', 'నవంబర్ 13 మధ్యాహ్నం పూర్ణిమ ప్రారంభమై నవంబర్ 14 ఉదయం ముగుస్తుంది; పాటించే రోజు విషయంలో పంచాంగాలు భిన్నంగా ఉన్నాయి — స్థానికంగా నిర్ధారించుకోండి.'],
                ],
            ],
            [
                'slug' => 'karthika-somavaram', 'name' => 'Karthika Somavaram', 'deity' => 'Shiva', 'accent' => '#3D6DFF',
                'summary' => 'The Mondays of the Kartika month, observed with fasting and worship of Lord Shiva.',
                'significance' => 'Every Monday in the Kartika month is considered especially sacred to Lord Shiva. Devotees fast until evening, visit Shiva temples, perform abhishekam and light lamps after sunset.',
                'observances' => ['Fasting until evening', 'Abhishekam at a Shiva temple', 'Lighting lamps after sunset', 'Reading the Kartika Purana'],
                'te' => [
                    'name' => 'కార్తీక సోమవారం',
                    'deity' => 'శివుడు',
                    'summary' => 'ఉపవాసం, శివారాధనతో పాటించే కార్తీక మాస సోమవారాలు.',
                    'significance' => 'కార్తీక మాసంలోని ప్రతి సోమవారం శివునికి అత్యంత ప్రీతికరమైనదిగా భావిస్తారు. భక్తులు సాయంత్రం వరకు ఉపవాసం ఉండి, శివాలయాలను దర్శించి, అభిషేకం చేసి, సూర్యాస్తమయం తర్వాత దీపాలు వెలిగిస్తారు.',
                    'observances' => ['సాయంత్రం వరకు ఉపవాసం', 'శివాలయంలో అభిషేకం', 'సూర్యాస్తమయం తర్వాత దీపారాధన', 'కార్తీక పురాణ పఠనం'],
                ],
                'occurrences' => [
                    ['Telugu states', $weekly, '2026-11-16', '2026-12-07', 'Mondays of Kartika: 16 Nov, 23 Nov, 30 Nov and 7 Dec.', 'కార్తీక సోమవారాలు: నవంబర్ 16, నవంబర్ 23, నవంబర్ 30, డిసెంబర్ 7.'],
                    ['Telugu states', $weekly, '2027-11-01', '2027-11-22', 'Mondays of Kartika: 1 Nov, 8 Nov, 15 Nov and 22 Nov.', 'కార్తీక సోమవారాలు: నవంబర్ 1, నవంబర్ 8, నవంబర్ 15, నవంబర్ 22.'],
                ],
            ],
            [
                'slug' => 'vaikuntha-ekadashi', 'name' => 'Vaikuntha Ekadashi', 'deity' => 'Vishnu', 'accent' => '#22C55E',
                'summary' => 'The Ekadashi of the bright half during Dhanurmasa, when the northern gate (Uttara Dwaram) of Vishnu temples opens.',
                'significance' => 'Vaikuntha (Mukkoti) Ekadashi falls on the Shukla Ekadashi while the Sun is in Dhanus. Vishnu temples open the Uttara Dwaram — the northern gateway — for darshan, and devotees fast and keep vigil. In some years, including 2027, no such Ekadashi falls within the calendar year because the observance moves into early January of the next year.',
                'observances' => ['Darshan through the Uttara Dwaram', 'Fasting on Ekadashi and breaking it on Dwadashi', 'Vishnu Sahasranama parayanam', 'Night vigil'],
                'te' => [
                    'name' => 'వైకుంఠ ఏకాదశి',
                    'deity' => 'శ్రీ మహావిష్ణువు',
                    'summary' => 'ధనుర్మాసంలో వచ్చే శుద్ధ ఏకాదశి — విష్ణు ఆలయాల్లో ఉత్తర ద్వారం తెరుచుకునే రోజు.',
                    'significance' => 'సూర్యుడు ధనూ రాశిలో ఉన్నప్పుడు వచ్చే శుద్ధ ఏకాదశి వైకుంఠ (ముక్కోటి) ఏకాదశి. విష్ణు ఆలయాలు దర్శనం కోసం ఉత్తర ద్వారాన్ని తెరుస్తాయి; భక్తులు ఉపవాసం ఉండి జాగరణ చేస్తారు. 2027 సహా కొన్ని సంవత్సరాల్లో ఈ ఏకాదశి ఆ క్యాలెండర్ సంవత్సరంలో రాదు, ఎందుకంటే అది తరువాతి సంవత్సరం జనవరి మొదట్లోకి జరుగుతుంది.',
                    'observances' => ['ఉత్తర ద్వార దర్శనం', 'ఏకాదశి ఉపవాసం, ద్వాదశి నాడు పారణ', 'విష్ణు సహస్రనామ పారాయణం', 'రాత్రి జాగరణ'],
                ],
                'occurrences' => [
                    ['Pan-India', $amanta, '2026-12-20', null, 'No Vaikuntha Ekadashi falls in calendar year 2027; the next is expected in early January 2028 (to be reviewed).', '2027 క్యాలెండర్ సంవత్సరంలో వైకుంఠ ఏకాదశి రాదు; తదుపరిది 2028 జనవరి మొదట్లో రావచ్చని అంచనా (సమీక్షించాల్సి ఉంది).'],
                ],
            ],
        ];
    }
}
