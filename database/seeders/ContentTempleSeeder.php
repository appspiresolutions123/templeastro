<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Temple directory seed (PRD section 22). Original editorial introductions written for this
 * project from widely known public facts. Visit logistics (hours, fees, accessibility) are left
 * Unknown unless certain, and every record is flagged for source verification before launch.
 */
class ContentTempleSeeder extends Seeder
{
    /**
     * Seed temple listings.
     */
    public function run(): void
    {
        $reviewer = User::where('email', 'reviewer@templeastro.test')->first();
        $cities = City::query()->get()->keyBy('slug');

        $etiquette = [
            'general' => 'Dress modestly, covering shoulders and knees. Remove footwear at the designated counter before entering. Follow queue instructions from temple staff and check locally before photographing inside the shrine.',
            'hill' => 'Dress modestly and remove footwear before the shrine. The approach involves steps or a hill road — carry water, start early in summer, and follow the queue system set by the temple administration.',
            'heritage' => 'This is also a protected heritage site. Do not touch or climb on carvings, follow the site authority’s rules on photography, and keep footwear outside the sanctum area.',
            'pilgrimage' => 'Expect large crowds on festival days and weekends. Dress modestly in traditional attire where requested, keep belongings minimal (mobile phones and cameras may be restricted), and follow the temple administration’s darshan and queue rules.',
        ];

        /** Approved Telugu for each shared etiquette preset, keyed like $etiquette. */
        $etiquetteTelugu = [
            'general' => 'భుజాలు, మోకాళ్లు కప్పే విధంగా సంప్రదాయబద్ధమైన దుస్తులు ధరించండి. లోపలికి వెళ్లే ముందు నిర్దేశించిన కౌంటర్ వద్ద పాదరక్షలు విడిచిపెట్టండి. ఆలయ సిబ్బంది ఇచ్చే క్యూ సూచనలను పాటించండి; ఆలయం లోపల ఫోటోలు తీయవచ్చో లేదో ముందుగా స్థానికంగా తెలుసుకోండి.',
            'hill' => 'సంప్రదాయబద్ధమైన దుస్తులు ధరించి, సన్నిధికి ముందే పాదరక్షలు విడిచిపెట్టండి. ఆలయానికి మెట్ల దారి లేదా ఘాట్ రోడ్డు మీదుగా వెళ్లాలి — నీళ్లు వెంట తీసుకెళ్లండి, వేసవిలో ఉదయాన్నే బయలుదేరండి, ఆలయ యాజమాన్యం నిర్ణయించిన క్యూ విధానాన్ని పాటించండి.',
            'heritage' => 'ఇది సంరక్షిత వారసత్వ ప్రదేశం కూడా. శిల్పాలను తాకవద్దు, వాటిపై ఎక్కవద్దు; ఫోటోలు తీయడంపై ఆ ప్రదేశ అధికారుల నియమాలను పాటించండి; పాదరక్షలను గర్భగుడి ప్రాంతం బయటే ఉంచండి.',
            'pilgrimage' => 'పండుగ రోజుల్లో, వారాంతాల్లో భక్తుల రద్దీ ఎక్కువగా ఉంటుంది. కోరిన చోట్ల సంప్రదాయ దుస్తులు ధరించండి, వెంట వీలైనంత తక్కువ వస్తువులు ఉంచుకోండి (మొబైల్ ఫోన్లు, కెమెరాలపై ఆంక్షలు ఉండవచ్చు), ఆలయ యాజమాన్యం నిర్ణయించిన దర్శన, క్యూ నియమాలను పాటించండి.',
        ];

        /** Approved Telugu for the English deity, tradition and category values used below. */
        $deityTelugu = [
            'Venkateswara' => 'శ్రీ వేంకటేశ్వర స్వామి',
            'Mahakali' => 'మహంకాళి అమ్మవారు',
            'Hanuman' => 'ఆంజనేయ స్వామి',
            'Peddamma' => 'పెద్దమ్మ తల్లి',
            'Jagannath' => 'జగన్నాథ స్వామి',
            'Kanaka Durga' => 'కనకదుర్గ అమ్మవారు',
            'Narasimha' => 'నరసింహ స్వామి',
            'Anantha Padmanabha' => 'అనంత పద్మనాభ స్వామి',
            'Varaha Lakshmi Narasimha' => 'వరాహ లక్ష్మీ నరసింహ స్వామి',
            'Kanaka Mahalakshmi' => 'కనక మహాలక్ష్మి అమ్మవారు',
            'Ganesha' => 'వినాయకుడు',
            'Padmavathi' => 'పద్మావతి అమ్మవారు',
            'Govindaraja' => 'గోవిందరాజ స్వామి',
            'Shiva' => 'శివుడు',
            'Rudreshwara (Shiva)' => 'రుద్రేశ్వర స్వామి (శివుడు)',
            'Bhadrakali' => 'భద్రకాళి అమ్మవారు',
            'Rudreswara (Shiva)' => 'రుద్రేశ్వర స్వామి (శివుడు)',
            'Nandi' => 'నంది',
            'Mallikarjuna (Shiva) and Bhramaramba' => 'మల్లికార్జున స్వామి (శివుడు) మరియు భ్రమరాంబ అమ్మవారు',
            'Rama' => 'శ్రీ రాముడు',
        ];

        $traditionTelugu = [
            'Vaishnava' => 'వైష్ణవ',
            'Shaiva' => 'శైవ',
            'Shakta' => 'శాక్తేయ',
            'Smarta' => 'స్మార్త',
        ];

        $categoryTelugu = [
            'Hilltop temple' => 'కొండపై ఆలయం',
            'Village temple' => 'గ్రామ ఆలయం',
            'City temple' => 'నగర ఆలయం',
            'Hill temple' => 'కొండ ఆలయం',
            'Rock-cut cave temple' => 'రాతిలో తొలిచిన గుహాలయం',
            'Pilgrimage centre' => 'పుణ్యక్షేత్రం',
            'Hill-foot temple' => 'కొండ పాదాల వద్ద ఆలయం',
            'Heritage temple' => 'వారసత్వ ఆలయం',
            'Lakeside temple' => 'చెరువు ఒడ్డున ఆలయం',
            'Heritage temple (UNESCO World Heritage)' => 'వారసత్వ ఆలయం (యునెస్కో ప్రపంచ వారసత్వ ప్రదేశం)',
            'Cave temple' => 'గుహాలయం',
        ];

        /**
         * Approved Telugu address and introduction per listing, keyed by English name.
         *
         * @var array<string, array{address: string, introduction: string}> $listingTelugu
         */
        $listingTelugu = [
            'Birla Mandir' => [
                'address' => 'నౌబత్ పహాడ్, హైదరాబాద్',
                'introduction' => 'హుస్సేన్ సాగర్‌కు ఎదురుగా నౌబత్ పహాడ్ కొండపై ఉన్న తెల్లని పాలరాతి ఆలయం ఇది. శ్రీ వేంకటేశ్వర స్వామికి అంకితమైన ఈ ఆలయాన్ని బిర్లా ఫౌండేషన్ 1976లో పూర్తి చేసింది. చెక్కిన పాలరాతి మండపాలు, ప్రశాంతమైన కొండ వాతావరణం వల్ల ఇది నగరంలోని ప్రసిద్ధ పూజా స్థలాలలో ఒకటిగా నిలిచింది.',
            ],
            'Chilkur Balaji Temple' => [
                'address' => 'చిలుకూరు గ్రామం, ఉస్మాన్ సాగర్ సమీపం, రంగారెడ్డి జిల్లా',
                'introduction' => 'హైదరాబాద్ పశ్చిమ శివారులో ఉస్మాన్ సాగర్ సరస్సు సమీపంలో ఉన్న శ్రీ వేంకటేశ్వర స్వామి (బాలాజీ) పురాతన ఆలయం. భక్తులు ప్రార్థిస్తూ సన్నిధి చుట్టూ ప్రదక్షిణలు చేయడం ఇక్కడి సంప్రదాయం. పూజా విధానాన్ని సరళంగా, అందరికీ అందుబాటులో ఉంచడంలో ఈ ఆలయం విస్తృతంగా పేరు పొందింది.',
            ],
            'Sri Ujjaini Mahakali Temple' => [
                'address' => 'జనరల్ బజార్, సికింద్రాబాద్',
                'introduction' => 'సికింద్రాబాద్‌లోని మహంకాళి అమ్మవారి ఆలయం. ఆషాఢ మాసంలో జరిగే లష్కర్ బోనాల ఉత్సవానికి ఇది కేంద్ర స్థానం; ఆ సమయంలో కుటుంబాలు అలంకరించిన బోనం కుండలతో నైవేద్యాన్ని అమ్మవారికి తీసుకువస్తాయి.',
            ],
            'Karmanghat Hanuman Temple' => [
                'address' => 'కర్మన్‌ఘాట్, హైదరాబాద్',
                'introduction' => 'హైదరాబాద్ ఆగ్నేయ ప్రాంతంలో ఉన్న ఈ పురాతన ఆలయంలో ఆంజనేయ స్వామి ధ్యాన రూపంలో కొలువై ఉన్నారు. ఆలయ చరిత్ర గురించి స్థానిక సంప్రదాయంలో అనేక కథలు ప్రచారంలో ఉన్నాయి. మంగళవారాలు, శనివారాల్లో భక్తులు అత్యధికంగా వస్తారు.',
            ],
            'Peddamma Thalli Temple' => [
                'address' => 'జూబ్లీ హిల్స్, హైదరాబాద్',
                'introduction' => 'తెలంగాణలో మాతృదేవతగా, రక్షక దేవతగా పూజలందుకునే పెద్దమ్మ తల్లి ఆలయం. బోనాలు, నవరాత్రుల సమయంలో ఇక్కడ ప్రత్యేకంగా రద్దీ ఉంటుంది.',
            ],
            'Sri Jagannath Temple, Hyderabad' => [
                'address' => 'రోడ్ నం. 12, బంజారా హిల్స్, హైదరాబాద్',
                'introduction' => 'బంజారా హిల్స్‌లో ఒడిశా జగన్నాథ సంప్రదాయానికి చెందిన కళింగ శైలిలో నిర్మించిన ఆధునిక ఆలయం. ఇక్కడ బలభద్రుడు, సుభద్రలతో కలిసి జగన్నాథ స్వామి కొలువై ఉన్నారు. వార్షిక రథయాత్ర ఇక్కడి ప్రధాన ఉత్సవం.',
            ],
            'Sri Kanaka Durga Temple' => [
                'address' => 'ఇంద్రకీలాద్రి, విజయవాడ',
                'introduction' => 'కృష్ణా నది తీరాన ఉన్న ఇంద్రకీలాద్రి కొండపై, మల్లేశ్వర స్వామి సన్నిధితో పాటు కనకదుర్గ అమ్మవారి ఆలయం కొలువై ఉంది. దసరా (నవరాత్రులు) ఇక్కడి అత్యంత ముఖ్యమైన ఉత్సవం; ఆ రోజుల్లో అమ్మవారు రోజుకొక అలంకారంలో దర్శనమిస్తారు.',
            ],
            'Sri Panakala Lakshmi Narasimha Swamy Temple' => [
                'address' => 'మంగళగిరి, విజయవాడ నుండి సుమారు 12 కి.మీ.',
                'introduction' => 'విజయవాడ సమీపంలోని మంగళగిరి కొండపై ఉన్న సన్నిధి. ఇక్కడ నరసింహ స్వామికి పానకం — బెల్లంతో చేసిన పానీయం — నైవేద్యంగా సమర్పిస్తారు; దానిని స్వామి తెరిచిన నోటిలో పోస్తారు. కొండ దిగువన శ్రీ లక్ష్మీ నరసింహ స్వామి పెద్ద ఆలయం ఉంది.',
            ],
            'Undavalli Caves' => [
                'address' => 'ఉండవల్లి, కృష్ణా నది దక్షిణ తీరం, విజయవాడ సమీపం',
                'introduction' => 'కృష్ణా నది దక్షిణ తీరాన రాతిలో తొలిచిన అనేక అంతస్తుల గుహాలయ సముదాయం. అనంత పద్మనాభ స్వామిగా శయనించిన శ్రీ మహావిష్ణువు భారీ విగ్రహానికి ఇది ప్రసిద్ధి. ఇది సంరక్షిత కట్టడం; సందర్శన నియమాలను అక్కడి అధికారుల వద్ద తెలుసుకోండి.',
            ],
            'Sri Varaha Lakshmi Narasimha Swamy Temple, Simhachalam' => [
                'address' => 'సింహాచలం కొండ, విశాఖపట్నం',
                'introduction' => 'విశాఖపట్నానికి ఉత్తరాన కొండపై ఉన్న శ్రీ వరాహ లక్ష్మీ నరసింహ స్వామి ఆలయం; భక్తులు స్వామిని ఆప్యాయంగా సింహాద్రి అప్పన్న అని పిలుస్తారు. ఏడాది పొడవునా స్వామి చందనపు పూతతో కప్పబడి ఉంటారు; అక్షయ తృతీయ నాడు జరిగే చందనోత్సవంలో ఆ పూతను తొలగించి నిజరూప దర్శనం కల్పిస్తారు.',
            ],
            'Sri Kanaka Mahalakshmi Temple' => [
                'address' => 'బురుజుపేట, విశాఖపట్నం',
                'introduction' => 'విశాఖపట్నం రక్షక దేవతగా భావించే కనక మహాలక్ష్మి అమ్మవారి ఆలయం భక్తులకు ఎంతో ప్రీతిపాత్రమైనది. తెరిచి ఉన్న సన్నిధిలో భక్తులు తరచూ నేరుగా పూజలు చేస్తారు. మార్గశిర మాసంలో ఇక్కడ అత్యధిక రద్దీ ఉంటుంది.',
            ],
            'Sri Sampath Vinayagar Temple' => [
                'address' => 'ఆశీల్‌మెట్ట, విశాఖపట్నం',
                'introduction' => 'విశాఖపట్నం నగర నడిబొడ్డున ఉన్న ప్రసిద్ధ వినాయక ఆలయం. చాలా కుటుంబాలు కొత్త పనులను, వాహన పూజలను ఇక్కడే ప్రారంభిస్తాయి. వినాయక చవితి ఇక్కడి ప్రధాన ఉత్సవం.',
            ],
            'Sri Venkateswara Swamy Temple, Tirumala' => [
                'address' => 'తిరుమల కొండలు, తిరుపతి జిల్లా',
                'introduction' => 'ప్రపంచంలో అత్యధికంగా భక్తులు సందర్శించే పుణ్యక్షేత్రాలలో ఒకటైన శ్రీ వేంకటేశ్వర స్వామి ఆలయం తిరుపతికి ఎగువన తిరుమల కొండలపై కొలువై ఉంది. దర్శనం, సేవలు, వసతిని ఆలయ యాజమాన్యమే నిర్వహిస్తుంది; టెంపుల్ ఆస్ట్రో వీటిలో దేనినీ బుక్ చేయదు, విక్రయించదు.',
            ],
            'Sri Padmavathi Ammavari Temple, Tiruchanur' => [
                'address' => 'తిరుచానూరు, తిరుపతి',
                'introduction' => 'శ్రీ వేంకటేశ్వర స్వామి దేవేరి అయిన పద్మావతి అమ్మవారి ఆలయం తిరుపతి సమీపంలోని తిరుచానూరులో ఉంది. తిరుమల యాత్రలో భాగంగా భక్తులు ఈ ఆలయాన్ని దర్శించుకోవడం సంప్రదాయం.',
            ],
            'Sri Govindaraja Swamy Temple' => [
                'address' => 'తిరుపతి పట్టణ కేంద్రం',
                'introduction' => 'తిరుపతి పట్టణ నడిబొడ్డున ఎత్తైన గోపురంతో ఉన్న విశాలమైన ఆలయం. ఇక్కడ గోవిందరాజ స్వామి శయన భంగిమలో కొలువై ఉన్నారు. ఈ ఆలయం చుట్టూనే తిరుపతి పట్టణం అభివృద్ధి చెందింది.',
            ],
            'Sri Kapileswara Swamy Temple' => [
                'address' => 'కపిల తీర్థం, తిరుమల కొండల పాదాల వద్ద',
                'introduction' => 'తిరుమల కొండల పాదాల వద్ద కపిల తీర్థం జలపాతం, పుష్కరిణి పక్కన ఉన్న శివాలయం. కార్తీక మాసం, మహా శివరాత్రి సందర్భంగా ఇక్కడ ప్రత్యేక పూజలు జరుగుతాయి.',
            ],
            'Thousand Pillar Temple' => [
                'address' => 'హనుమకొండ, వరంగల్',
                'introduction' => 'పన్నెండవ శతాబ్దంలో కాకతీయుల కాలంలో హనుమకొండలో నిర్మించిన ఆలయం. మూడు గర్భాలయాలు (త్రికూటాలయం), ప్రసిద్ధ స్తంభాల మండపం దీని ప్రత్యేకతలు. ఇది నేటికీ పూజలు జరిగే ఆలయంగాను, సంరక్షిత కట్టడంగాను కొనసాగుతోంది.',
            ],
            'Sri Bhadrakali Temple' => [
                'address' => 'హనుమకొండ, వరంగల్ మధ్య, భద్రకాళి చెరువు పక్కన',
                'introduction' => 'హనుమకొండ, వరంగల్ మధ్య ఒక చెరువు పక్కన రాతి కొండపై ఉన్న భద్రకాళి అమ్మవారి ఆలయం. ఇక్కడ అమ్మవారు ఎనిమిది చేతులతో కూర్చున్న రూపంలో దర్శనమిస్తారు. నవరాత్రులు ఇక్కడి ప్రధాన ఉత్సవం.',
            ],
            'Ramappa Temple' => [
                'address' => 'పాలంపేట, ములుగు జిల్లా — వరంగల్ నుండి సుమారు 65 కి.మీ.',
                'introduction' => 'పాలంపేటలో పదమూడవ శతాబ్దంలో కాకతీయులు నిర్మించిన శివాలయం. 2021లో దీనిని యునెస్కో ప్రపంచ వారసత్వ ప్రదేశంగా గుర్తించారు. చెక్కిన బ్రాకెట్ శిల్పాలకు ఇది ప్రసిద్ధి; దీని శిల్పి రామప్ప పేరుతోనే ఈ ఆలయం ప్రజాదరణ పొందింది.',
            ],
            'Dodda Ganapathi Temple' => [
                'address' => 'బుల్ టెంపుల్ రోడ్, బసవనగుడి, బెంగళూరు',
                'introduction' => 'బసవనగుడిలో ఏకశిలతో చెక్కిన భారీ వినాయక విగ్రహం ఉన్న ఆలయం. సమీపంలోని బసవన్న గుడి (బుల్ టెంపుల్)తో కలిపి భక్తులు తరచూ దీనిని దర్శిస్తారు.',
            ],
            'Dodda Basavana Gudi (Bull Temple)' => [
                'address' => 'బుల్ టెంపుల్ రోడ్, బసవనగుడి, బెంగళూరు',
                'introduction' => 'శివుని పవిత్ర వృషభమైన నంది భారీ ఏకశిలా విగ్రహం ఉన్న పదహారవ శతాబ్దపు ఆలయం. బసవనగుడి ప్రాంతానికి ఆ పేరు ఈ ఆలయం వల్లనే వచ్చింది. ఏటా జరిగే వేరుశెనగ జాతర (కడలెకాయి పరిషె) సమీపంలోనే జరుగుతుంది.',
            ],
            'Gavi Gangadhareshwara Temple' => [
                'address' => 'గవిపురం, బెంగళూరు',
                'introduction' => 'గవిపురంలో సహజసిద్ధమైన గుహలో వెలసిన శివాలయం. మకర సంక్రాంతి సాయంత్రం సూర్యకిరణాలు రాతి చట్రాల మధ్య నుండి ప్రసరించి శివలింగంపై పడటానికి ఇది ప్రసిద్ధి.',
            ],
            'Sri Bhramaramba Mallikarjuna Swamy Temple' => [
                'address' => 'శ్రీశైలం, నల్లమల కొండలు, నంద్యాల జిల్లా',
                'introduction' => 'కృష్ణా నదికి ఎగువన నల్లమల కొండల్లో ఉన్న ప్రాచీన ఆలయం. శివుని పన్నెండు జ్యోతిర్లింగాలలో ఒకటిగా (మల్లికార్జున స్వామి), భ్రమరాంబ అమ్మవారి శక్తిపీఠంగా ఇది పూజలందుకుంటోంది. మహా శివరాత్రి ఇక్కడ జరిగే అతిపెద్ద ఉత్సవం.',
            ],
            'Sri Sita Ramachandra Swamy Temple, Bhadrachalam' => [
                'address' => 'భద్రాచలం, గోదావరి నది తీరం',
                'introduction' => 'గోదావరి నది ఒడ్డున సీతా లక్ష్మణ సమేతంగా శ్రీ రాముడు కొలువైన ఆలయం. పదిహేడవ శతాబ్దపు భక్త కవి భక్త రామదాసు (కంచర్ల గోపన్న)తో ఈ ఆలయానికి సన్నిహిత అనుబంధం ఉంది. శ్రీ రామ నవమి నాడు జరిగే సీతారామ కళ్యాణానికి తెలుగు రాష్ట్రాల నలుమూలల నుండి భక్తులు తరలివస్తారు.',
            ],
        ];

        $temples = [
            // Hyderabad
            ['Birla Mandir', 'hyderabad', 'బిర్లా మందిర్', 'బిర్లా మందిర్', ['Birla Temple Hyderabad'], 'Venkateswara', 'Vaishnava', 'Hilltop temple', 'Naubat Pahad, Hyderabad', 17.406200, 78.469100,
                'A white-marble temple on Naubat Pahad overlooking Hussain Sagar, dedicated to Lord Venkateswara and completed in 1976 by the Birla Foundation. Its carved marble halls and quiet hilltop setting make it one of the city’s best-known places of worship.', 'hill', 20],
            ['Chilkur Balaji Temple', 'hyderabad', 'చిలుకూరు బాలాజీ దేవాలయం', 'చిలుకూరు బాలాజీ', ['Visa Balaji', 'Chilukuru Balaji'], 'Venkateswara', 'Vaishnava', 'Village temple', 'Chilkur village, near Osman Sagar, Rangareddy district', 17.352000, 78.299600,
                'An old temple to Lord Venkateswara (Balaji) near the Osman Sagar lake on the western edge of Hyderabad. Devotees traditionally make pradakshinas (circumambulations) around the shrine while praying, and the temple is widely known for keeping worship simple and open to all.', 'general', 45],
            ['Sri Ujjaini Mahakali Temple', 'hyderabad', 'శ్రీ ఉజ్జయిని మహంకాళి దేవాలయం', 'ఉజ్జయిని మహంకాళి', ['Secunderabad Mahakali', 'Lashkar Bonalu temple'], 'Mahakali', 'Shakta', 'City temple', 'General Bazaar, Secunderabad', 17.439900, 78.498300,
                'A temple to Goddess Mahakali in Secunderabad and a focal point of the Lashkar Bonalu festival during the Ashada month, when families bring decorated pots of offerings to the Goddess.', 'general', 130],
            ['Karmanghat Hanuman Temple', 'hyderabad', 'కర్మన్‌ఘాట్ హనుమాన్ దేవాలయం', 'కర్మన్‌ఘాట్ ఆంజనేయ స్వామి', ['Dhyananjaneya Swamy temple', 'Karmanghat Anjaneya'], 'Hanuman', 'Vaishnava', 'City temple', 'Karmanghat, Hyderabad', 17.338400, 78.532900,
                'A long-established shrine to Lord Hanuman in a meditative (dhyana) form, in the south-eastern part of Hyderabad. Local tradition preserves several stories about the temple’s history, and Tuesdays and Saturdays draw the largest number of devotees.', 'general', 60],
            ['Peddamma Thalli Temple', 'hyderabad', 'పెద్దమ్మ తల్లి దేవాలయం', 'పెద్దమ్మ గుడి', ['Peddamma Gudi', 'Jubilee Hills Peddamma'], 'Peddamma', 'Shakta', 'City temple', 'Jubilee Hills, Hyderabad', 17.431000, 78.406500,
                'A temple to Goddess Peddamma, revered as a mother goddess and guardian deity in Telangana. It is especially busy during Bonalu and Navaratri.', 'general', 15],
            ['Sri Jagannath Temple, Hyderabad', 'hyderabad', 'శ్రీ జగన్నాథ దేవాలయం', 'జగన్నాథ దేవాలయం', ['Jagannath Mandir Banjara Hills'], 'Jagannath', 'Vaishnava', 'City temple', 'Road No. 12, Banjara Hills, Hyderabad', 17.418000, 78.428000,
                'A modern temple in Banjara Hills built in the Kalinga style associated with the Jagannath tradition of Odisha, enshrining Lord Jagannath with Balabhadra and Subhadra. The annual Ratha Yatra is its main celebration.', 'general', 200],

            // Vijayawada
            ['Sri Kanaka Durga Temple', 'vijayawada', 'శ్రీ కనకదుర్గ అమ్మవారి దేవాలయం', 'కనకదుర్గ అమ్మవారి గుడి', ['Indrakeeladri', 'Durga Malleswara Swamy Varla Devasthanam', 'Bezawada Durga'], 'Kanaka Durga', 'Shakta', 'Hill temple', 'Indrakeeladri hill, Vijayawada', 16.517500, 80.606000,
                'The temple of Goddess Kanaka Durga stands on Indrakeeladri hill above the Krishna river, alongside the shrine of Lord Malleswara. Dasara (Navaratri) is its most important festival, when the Goddess is adorned in a different form on each day.', 'hill', 35],
            ['Sri Panakala Lakshmi Narasimha Swamy Temple', 'vijayawada', 'శ్రీ పానకాల లక్ష్మీ నరసింహ స్వామి దేవాలయం', 'మంగళగిరి పానకాల స్వామి', ['Mangalagiri Narasimha', 'Panakala Swamy'], 'Narasimha', 'Vaishnava', 'Hill temple', 'Mangalagiri, about 12 km from Vijayawada', 16.432000, 80.568000,
                'A hill shrine at Mangalagiri, near Vijayawada, where Lord Narasimha is worshipped with offerings of panakam — a jaggery drink poured into the deity’s open mouth. A larger temple to Lord Lakshmi Narasimha stands at the foot of the hill.', 'hill', 100],
            ['Undavalli Caves', 'vijayawada', 'ఉండవల్లి గుహలు', 'ఉండవల్లి గుహాలయాలు', ['Undavalli cave temple', 'Anantha Padmanabha cave'], 'Anantha Padmanabha', 'Vaishnava', 'Rock-cut cave temple', 'Undavalli, south bank of the Krishna river, near Vijayawada', 16.496500, 80.580500,
                'A multi-storey rock-cut cave complex on the south bank of the Krishna, best known for a large reclining image of Lord Vishnu as Anantha Padmanabha. It is a protected monument; check the site authority’s visiting rules.', 'heritage', 70],

            // Visakhapatnam
            ['Sri Varaha Lakshmi Narasimha Swamy Temple, Simhachalam', 'visakhapatnam', 'శ్రీ వరాహ లక్ష్మీ నరసింహ స్వామి దేవాలయం, సింహాచలం', 'సింహాచలం దేవస్థానం', ['Simhachalam', 'Simhadri Appanna'], 'Varaha Lakshmi Narasimha', 'Vaishnava', 'Hill temple', 'Simhachalam hill, Visakhapatnam', 17.766500, 83.250600,
                'A hill temple north of Visakhapatnam dedicated to Lord Varaha Lakshmi Narasimha, affectionately called Simhadri Appanna. The deity remains covered in sandalwood paste through the year; the paste is removed for the nija rupa darshan during Chandanotsavam on Akshaya Tritiya.', 'hill', 10],
            ['Sri Kanaka Mahalakshmi Temple', 'visakhapatnam', 'శ్రీ కనక మహాలక్ష్మి అమ్మవారి దేవాలయం', 'కనక మహాలక్ష్మి అమ్మవారు', ['Burujupeta Ammavaru'], 'Kanaka Mahalakshmi', 'Shakta', 'City temple', 'Burujupeta, Visakhapatnam', 17.711400, 83.301000,
                'A much-loved temple of Goddess Kanaka Mahalakshmi, regarded as a guardian deity of Visakhapatnam. Devotees often offer worship directly at the open shrine, and the Margasira month is its busiest season.', 'general', 150],
            ['Sri Sampath Vinayagar Temple', 'visakhapatnam', 'శ్రీ సంపత్ వినాయక దేవాలయం', 'సంపత్ వినాయకుడు', ['Sampath Vinayaka', 'Asilmetta Ganesh'], 'Ganesha', 'Smarta', 'City temple', 'Asilmetta, Visakhapatnam', 17.721300, 83.312100,
                'A popular Ganesha temple in the heart of Visakhapatnam where many families begin new ventures and vehicle pujas. Vinayaka Chavithi is its main festival.', 'general', 25],

            // Tirupati
            ['Sri Venkateswara Swamy Temple, Tirumala', 'tirupati', 'శ్రీ వేంకటేశ్వర స్వామి దేవాలయం, తిరుమల', 'తిరుమల శ్రీవారి ఆలయం', ['Tirumala', 'Tirupati Balaji', 'Srivari Temple'], 'Venkateswara', 'Vaishnava', 'Pilgrimage centre', 'Tirumala hills, Tirupati district', 13.683300, 79.347400,
                'One of the most visited pilgrimage centres in the world, the temple of Lord Venkateswara stands on the Tirumala hills above Tirupati. Darshan, sevas and accommodation are managed by the temple administration; Temple Astro does not book or sell any of them.', 'pilgrimage', 5, 'https://www.tirumala.org'],
            ['Sri Padmavathi Ammavari Temple, Tiruchanur', 'tirupati', 'శ్రీ పద్మావతి అమ్మవారి దేవాలయం, తిరుచానూరు', 'తిరుచానూరు అమ్మవారు', ['Tiruchanur', 'Alamelu Mangapuram'], 'Padmavathi', 'Vaishnava', 'Pilgrimage centre', 'Tiruchanur, Tirupati', 13.605500, 79.447200,
                'The temple of Goddess Padmavathi, consort of Lord Venkateswara, at Tiruchanur near Tirupati. Pilgrims traditionally visit it as part of their Tirumala pilgrimage.', 'pilgrimage', 40],
            ['Sri Govindaraja Swamy Temple', 'tirupati', 'శ్రీ గోవిందరాజ స్వామి దేవాలయం', 'గోవిందరాజ స్వామి గుడి', ['Govindarajaswamy temple'], 'Govindaraja', 'Vaishnava', 'City temple', 'Tirupati town centre', 13.629700, 79.419200,
                'A large temple in the centre of Tirupati town with a tall gopuram, enshrining Lord Govindaraja in a reclining posture. The town grew around this temple.', 'general', 95],
            ['Sri Kapileswara Swamy Temple', 'tirupati', 'శ్రీ కపిలేశ్వర స్వామి దేవాలయం', 'కపిల తీర్థం', ['Kapila Theertham', 'Kapilatheertham'], 'Shiva', 'Shaiva', 'Hill-foot temple', 'Kapila Theertham, at the foot of the Tirumala hills', 13.651000, 79.417800,
                'A Shiva temple at the foot of the Tirumala hills beside the Kapila Theertham waterfall and pond. Karthika month and Maha Shivaratri are celebrated here with special worship.', 'general', 55],

            // Warangal
            ['Thousand Pillar Temple', 'warangal', 'వేయి స్తంభాల గుడి', 'వేయి స్తంభాల గుడి', ['Rudreshwara Swamy temple', 'Veyi Sthambala Gudi', 'Hanamkonda temple'], 'Rudreshwara (Shiva)', 'Shaiva', 'Heritage temple', 'Hanamkonda, Warangal', 18.003700, 79.574700,
                'A Kakatiya-era temple at Hanamkonda built in the twelfth century, with three shrines (trikutalaya) and a celebrated pillared hall. It remains a place of worship as well as a protected monument.', 'heritage', 110],
            ['Sri Bhadrakali Temple', 'warangal', 'శ్రీ భద్రకాళి దేవాలయం', 'భద్రకాళి అమ్మవారి గుడి', ['Bhadrakali Warangal'], 'Bhadrakali', 'Shakta', 'Lakeside temple', 'Between Hanamkonda and Warangal, beside Bhadrakali lake', 17.994600, 79.582100,
                'A temple to Goddess Bhadrakali on a rocky hill beside a lake between Hanamkonda and Warangal. The Goddess is depicted in a seated form with eight arms, and Navaratri is the main festival.', 'general', 30],
            ['Ramappa Temple', 'warangal', 'రామప్ప దేవాలయం', 'రామప్ప గుడి', ['Rudreswara Temple Palampet', 'Ramappa'], 'Rudreswara (Shiva)', 'Shaiva', 'Heritage temple (UNESCO World Heritage)', 'Palampet, Mulugu district — about 65 km from Warangal', 18.259400, 79.943600,
                'A thirteenth-century Kakatiya temple to Lord Shiva at Palampet, inscribed as a UNESCO World Heritage Site in 2021. It is famous for its sculpted bracket figures and is popularly known by the name of its sculptor, Ramappa.', 'heritage', 180],

            // Bengaluru
            ['Dodda Ganapathi Temple', 'bengaluru', 'దొడ్డ గణపతి దేవాలయం', 'ದೊಡ್ಡ ಗಣಪತಿ ದೇವಸ್ಥಾನ', ['Big Ganesha temple Basavanagudi'], 'Ganesha', 'Smarta', 'City temple', 'Bull Temple Road, Basavanagudi, Bengaluru', 12.942800, 77.568100,
                'A temple in Basavanagudi with a large monolithic image of Lord Ganesha. It is often visited together with the nearby Bull Temple.', 'general', 50],
            ['Dodda Basavana Gudi (Bull Temple)', 'bengaluru', 'దొడ్డ బసవన్న గుడి (బుల్ టెంపుల్)', 'ದೊಡ್ಡ ಬಸವನ ಗುಡಿ', ['Bull Temple', 'Nandi temple Basavanagudi'], 'Nandi', 'Shaiva', 'Heritage temple', 'Bull Temple Road, Basavanagudi, Bengaluru', 12.942600, 77.568300,
                'A sixteenth-century temple housing a large monolithic Nandi, the sacred bull of Lord Shiva, which gave the Basavanagudi neighbourhood its name. The annual groundnut fair (Kadalekai Parishe) is held nearby.', 'heritage', 140],
            ['Gavi Gangadhareshwara Temple', 'bengaluru', 'గవి గంగాధరేశ్వర దేవాలయం', 'ಗವಿ ಗಂಗಾಧರೇಶ್ವರ ದೇವಸ್ಥಾನ', ['Gavipuram cave temple'], 'Shiva', 'Shaiva', 'Cave temple', 'Gavipuram, Bengaluru', 12.948000, 77.565000,
                'A natural cave temple to Lord Shiva in Gavipuram. It is known for the evening of Makara Sankranti, when sunlight passes between the stone frames to fall on the linga.', 'general', 65],

            // Srisailam
            ['Sri Bhramaramba Mallikarjuna Swamy Temple', 'srisailam', 'శ్రీ భ్రమరాంబ మల్లికార్జున స్వామి దేవాలయం', 'శ్రీశైలం మల్లన్న', ['Srisailam', 'Mallikarjuna Jyotirlinga'], 'Mallikarjuna (Shiva) and Bhramaramba', 'Shaiva', 'Pilgrimage centre', 'Srisailam, Nallamala hills, Nandyal district', 16.074000, 78.868000,
                'An ancient temple in the Nallamala hills above the Krishna river, revered both as one of the twelve Jyotirlingas of Lord Shiva (as Mallikarjuna) and as a Shakti Peetha of Goddess Bhramaramba. Maha Shivaratri is its largest festival.', 'pilgrimage', 85],

            // Bhadrachalam
            ['Sri Sita Ramachandra Swamy Temple, Bhadrachalam', 'bhadrachalam', 'శ్రీ సీతారామచంద్ర స్వామి దేవాలయం, భద్రాచలం', 'భద్రాద్రి రామాలయం', ['Bhadradri', 'Bhadrachalam Rama temple', 'Ramadasu temple'], 'Rama', 'Vaishnava', 'Pilgrimage centre', 'Bhadrachalam, on the Godavari river', 17.668800, 80.893600,
                'A temple to Lord Rama with Sita and Lakshmana on the banks of the Godavari, closely associated with the seventeenth-century devotee-poet Bhakta Ramadasu (Kancherla Gopanna). The Sita Rama Kalyanam on Sri Rama Navami draws pilgrims from across the Telugu states.', 'pilgrimage', 120],
        ];

        foreach ($temples as $index => $row) {
            [$name, $citySlug, $teluguName, $localName, $aliases, $deity, $tradition, $category, $address, $lat, $lng, $introduction, $etiquetteKey, $checkedDaysAgo] = $row;
            $officialUrl = $row[14] ?? null;
            $city = $cities[$citySlug] ?? null;

            if (! $city) {
                continue;
            }

            Temple::updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name,
                'local_name' => $localName,
                'aliases' => $aliases,
                'deity' => $deity,
                'tradition' => $tradition,
                'category' => $category,
                'city_id' => $city->id,
                'address' => $address,
                'latitude' => $lat,
                'longitude' => $lng,
                'introduction' => $introduction,
                'etiquette' => $etiquette[$etiquetteKey],
                'accessibility_info' => null,
                'opening_notes' => null,
                'contact_phone' => null,
                'official_url' => $officialUrl,
                'official_url_verified' => false,
                'sources' => [
                    ['label' => 'Editorial seed — verify before launch', 'kind' => 'unverified', 'checked_at' => now()->subDays($checkedDaysAgo)->toDateString()],
                ],
                'relationship' => 'informational',
                'accent' => ['#FFC83D', '#F2414D', '#3D6DFF', '#22C55E', '#A855F7'][$index % 5],
                'status' => 'published',
                'reviewed_by' => $reviewer?->id,
                'last_checked_at' => now()->subDays($checkedDaysAgo),
                'published_at' => now()->subDays(200),
                'translations' => ['te' => [
                    'name' => $teluguName,
                    'deity' => $deityTelugu[$deity],
                    'tradition' => $traditionTelugu[$tradition],
                    'category' => $categoryTelugu[$category],
                    'address' => $listingTelugu[$name]['address'],
                    'introduction' => $listingTelugu[$name]['introduction'],
                    'etiquette' => $etiquetteTelugu[$etiquetteKey],
                    'approved' => true,
                ]],
            ]);
        }

        // One draft listing proves drafts never leak into public pages or search.
        if ($city = $cities['hyderabad'] ?? null) {
            Temple::updateOrCreate(['slug' => 'draft-listing-awaiting-review'], [
                'name' => 'Draft listing awaiting review',
                'deity' => 'Shiva',
                'city_id' => $city->id,
                'introduction' => 'Unreviewed draft.',
                'sources' => [['label' => 'Unverified submission', 'kind' => 'unverified', 'checked_at' => now()->toDateString()]],
                'status' => 'draft',
            ]);
        }
    }
}
