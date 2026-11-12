<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\LibraryCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Dharma library seed (REQ L01–L03): six MVP categories and original editorial articles.
 * Verse originals are public-domain texts; transliterations follow IAST and every meaning is a
 * fresh plain-English rendering written for this project.
 */
class ContentLibrarySeeder extends Seeder
{
    /**
     * Seed categories and articles.
     */
    public function run(): void
    {
        $reviewer = User::where('email', 'reviewer@templeastro.test')->first();

        $categories = [];

        foreach ($this->categories() as $sort => [$slug, $name, $te, $description, $teDescription, $icon, $accent]) {
            $categories[$slug] = LibraryCategory::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'icon' => $icon,
                'accent' => $accent,
                'sort' => $sort,
                'translations' => ['te' => ['name' => $te, 'description' => $teDescription, 'approved' => true]],
            ]);
        }

        foreach ($this->articles() as $index => $article) {
            $daysAgo = 4 + $index * 3;

            Article::updateOrCreate(['slug' => $article['slug']], [
                'library_category_id' => $categories[$article['category']]->id,
                'type' => $article['type'] ?? 'article',
                'title' => $article['title'],
                'summary' => $article['summary'],
                'body' => $article['body'],
                'tradition' => $article['tradition'] ?? 'Pan-Hindu (general introduction)',
                'author_name' => 'Temple Astro editorial',
                'content_nature' => $article['nature'] ?? 'editorial',
                'references' => $article['references'],
                'tags' => $article['tags'],
                'reading_minutes' => $article['minutes'] ?? max(2, (int) ceil(str_word_count(json_encode($article['body']) ?: '') / 200)),
                'rights' => [
                    'original' => $article['rights'] ?? 'Original text written for Temple Astro.',
                    'translation' => isset($article['type']) && $article['type'] === 'verse' ? 'Transliteration and meaning written for Temple Astro.' : null,
                    'media' => 'No third-party media.',
                ],
                'status' => 'published',
                'reviewed_by' => $reviewer?->id,
                'reviewed_at' => now()->subDays($daysAgo),
                'review_due_at' => now()->subDays($daysAgo)->addDays(180),
                'published_at' => now()->subDays($daysAgo),
                'translations' => $article['te'] ?? null,
            ]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>
     */
    private function categories(): array
    {
        return [
            ['dharma-foundations', 'Dharma foundations', 'ధర్మ మూలాలు', 'Core ideas — dharma, karma, the goals of life — explained plainly, with their sources.', 'ధర్మం, కర్మ, జీవిత లక్ష్యాల వంటి మూల భావనలు — మూలాలతో సహా సరళంగా.', 'landmark', '#3D6DFF'],
            ['deities', 'Deities', 'దేవతలు', 'Introductions to the forms of the Divine most worshipped in Telugu homes and temples.', 'తెలుగు ఇళ్లలో మరియు దేవాలయాల్లో ఎక్కువగా ఆరాధించే దేవతా స్వరూపాల పరిచయం.', 'sparkles', '#FFC83D'],
            ['ritual-introductions', 'Ritual introductions', 'పూజా విధుల పరిచయం', 'What happens in common pujas and homams, step by step, and why.', 'సాధారణ పూజలు మరియు హోమాల్లో ఏమి జరుగుతుంది, ఎందుకు — దశలవారీగా.', 'flame', '#F2414D'],
            ['scripture-introductions', 'Scripture introductions', 'గ్రంథాల పరిచయం', 'Orientations to the Vedas, Upanishads, Itihasas and the Bhagavad Gita — where to begin and what to expect.', 'వేదాలు, ఉపనిషత్తులు, ఇతిహాసాలు, భగవద్గీత — ఎక్కడ మొదలుపెట్టాలి, ఏమి ఆశించాలి.', 'book-open', '#A855F7'],
            ['slokas-stotras', 'Slokas & stotras', 'శ్లోకాలు & స్తోత్రాలు', 'Short verses in the original script with transliteration and a plain meaning.', 'మూల లిపిలో చిన్న శ్లోకాలు — లిప్యంతరీకరణ మరియు సరళ అర్థంతో.', 'music', '#22C55E'],
            ['family-observances', 'Family observances', 'కుటుంబ ఆచారాలు', 'Vratams, samskaras and seasonal observances as families commonly keep them.', 'వ్రతాలు, సంస్కారాలు మరియు ఋతు ఆచారాలు — కుటుంబాలు సాధారణంగా పాటించే విధంగా.', 'home', '#FF9F43'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function articles(): array
    {
        $p = fn (string $text): array => ['type' => 'paragraph', 'text' => $text];
        $h = fn (string $text): array => ['type' => 'heading', 'text' => $text];
        $list = fn (array $items, bool $ordered = false): array => ['type' => 'list', 'ordered' => $ordered, 'items' => $items];
        $note = fn (string $text): array => ['type' => 'note', 'text' => $text];
        $quote = fn (string $text, string $cite): array => ['type' => 'quote', 'text' => $text, 'cite' => $cite];
        $verse = fn (string $original, string $lang, string $transliteration, string $meaning): array => ['type' => 'verse', 'original' => $original, 'script_lang' => $lang, 'transliteration' => $transliteration, 'meaning' => $meaning];

        return [
            // Dharma foundations
            [
                'category' => 'dharma-foundations', 'slug' => 'what-is-dharma', 'title' => 'What is dharma?',
                'summary' => 'Dharma is often translated as “religion” or “duty”, but neither word captures it. An introduction to the idea that holds the tradition together.',
                'tags' => ['dharma', 'foundations'],
                'references' => [['title' => 'Manusmriti and Dharmasutras (various public-domain editions)', 'detail' => 'Classical treatises on dharma'], ['title' => 'Mahabharata, Shanti Parva', 'detail' => 'Public-domain Sanskrit text']],
                'te' => ['te' => [
                    'title' => 'ధర్మం అంటే ఏమిటి?',
                    'summary' => 'ధర్మాన్ని తరచుగా “మతం” లేదా “కర్తవ్యం” అని అనువదిస్తారు, కానీ ఏ పదమూ దాన్ని పూర్తిగా చెప్పదు. సంప్రదాయాన్ని కలిపి ఉంచే భావనకు పరిచయం.',
                    'body' => [
                        $p('సంస్కృత పదం “ధర్మం” ధృ (dhṛ) అనే ధాతువు నుండి వచ్చింది — దీని అర్థం “ధరించడం” లేదా “నిలబెట్టడం”. అన్నింటినీ కలిపి నిలిపి ఉంచేది ధర్మం: విశ్వ క్రమం, కుటుంబాన్ని మరియు సమాజాన్ని ఆరోగ్యంగా ఉంచే సరైన ప్రవర్తన, ప్రతి జీవి యొక్క అంతర్గత స్వభావం.'),
                        $h('ఒకటి కంటే ఎక్కువ అర్థాలు'),
                        $p('రోజువారీ వాడుకలో ఈ పదానికి పరస్పరం సంబంధమున్న అనేక అర్థాలు ఉన్నాయి. అది నైతిక నియమం కావచ్చు, జీవితంలోని దశ మరియు పరిస్థితిని బట్టి ఒక వ్యక్తి కర్తవ్యాలు కావచ్చు, ఒక సంప్రదాయపు బోధనలు కావచ్చు, లేదా కేవలం ఏదైనా వస్తువు యొక్క మౌలిక గుణం కావచ్చు — అగ్ని ధర్మం కాల్చడం.'),
                        $list(['ఋతం (Ṛta) — విశ్వ క్రమం, ఋతువులు మరియు నక్షత్రాల క్రమబద్ధత', 'సామాన్య ధర్మం — సత్యం, అహింస, ఆత్మనిగ్రహం వంటి, ప్రతి ఒక్కరి నుండి ఆశించే విలువలు', 'స్వధర్మం — ఒకరి సామర్థ్యాలు, సంబంధాలు మరియు జీవిత దశను బట్టి వారి స్వంత కర్తవ్యం', 'ఆపద్ధర్మం — సాధారణ నియమాలు పాటించలేని ఆపత్కాలంలో అనుమతించబడేది']),
                        $h('ధర్మం మరియు విచక్షణ'),
                        $p('ధర్మం సూక్ష్మమైనదని సంప్రదాయం పదే పదే నొక్కి చెబుతుంది. మహాభారతం వంటి ఇతిహాసాలు మంచివారు కూడా విభేదించే, కర్తవ్యాలు ఒకదానితో ఒకటి ఢీకొనే సందర్భాలను చూపిస్తాయి. అందుకే ధర్మం కేవలం యాంత్రికంగా నియమాలు పాటించడాన్ని కాకుండా — ఆలోచనను, జ్ఞానుల (శిష్టుల) నుండి నేర్చుకోవడాన్ని, అంతరాత్మను వినడాన్ని కోరుతుంది.'),
                        $quote('ధర్మాన్ని రక్షించేవారిని ధర్మం రక్షిస్తుంది.', 'విస్తృతంగా ఉదహరించే సూక్తి (ధర్మో రక్షతి రక్షితః)'),
                        $h('నేడు ఆచరించడం'),
                        $p('చాలా కుటుంబాలకు ధర్మం చిన్న, నిలకడైన ఆచరణల్లో కనిపిస్తుంది: పనిలో నిజాయితీ, తల్లిదండ్రులు మరియు పిల్లల పట్ల శ్రద్ధ, అతిథులకు ఆతిథ్యం, పూజ ద్వారా వ్యక్తం చేసే కృతజ్ఞత, మాటలో మరియు ఆహారంలో నిగ్రహం.'),
                        $note('ఇది సంపాదకీయ పరిచయం. వివిధ సంప్రదాయాలు మరియు గురువులు ధర్మాన్ని వేర్వేరు దృష్టికోణాలతో వివరిస్తారు; నిర్దిష్ట పరిస్థితుల్లో మార్గదర్శనం కోసం మీ కుటుంబ సంప్రదాయాన్ని లేదా గురువును సంప్రదించండి.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('The Sanskrit word dharma comes from the root dhṛ, “to hold” or “to sustain”. Dharma is what holds things together: the order of the cosmos, the right conduct that keeps a family and society healthy, and the inner nature of each being.'),
                    $h('More than one meaning'),
                    $p('In everyday use the word carries several related senses. It can mean moral law, a person’s duties in their stage and situation of life, the teachings of a tradition, or simply the essential quality of something — the dharma of fire is to burn.'),
                    $list(['Ṛta — cosmic order, the regularity of seasons and stars', 'Sāmānya dharma — values expected of everyone, such as truthfulness, non-violence and self-restraint', 'Svadharma — one’s own duty given one’s abilities, relationships and stage of life', 'Āpad dharma — what is permitted in emergencies when ordinary rules cannot be kept']),
                    $h('Dharma and judgement'),
                    $p('The tradition repeatedly insists that dharma is subtle. Epics such as the Mahabharata present situations where good people disagree and duties collide. Dharma therefore asks for reflection, learning from wise people (śiṣṭa) and listening to conscience — not just mechanical rule-following.'),
                    $quote('Dharma protects those who protect it.', 'A widely quoted saying (dharmo rakṣati rakṣitaḥ)'),
                    $h('Living it today'),
                    $p('For most families, dharma shows up in small, steady practices: honesty in work, care for parents and children, hospitality to guests, gratitude expressed through worship, and restraint in speech and appetite.'),
                    $note('This is an editorial introduction. Traditions and teachers explain dharma with different emphases; consult your family tradition or a teacher for guidance on specific situations.'),
                ],
            ],
            [
                'category' => 'dharma-foundations', 'slug' => 'the-four-purusharthas', 'title' => 'The four goals of life (purusharthas)',
                'summary' => 'Dharma, artha, kama and moksha — how the tradition frames a balanced human life.',
                'tags' => ['dharma', 'purushartha', 'foundations'],
                'references' => [['title' => 'Mahabharata (public-domain editions)', 'detail' => 'Discussions of the purusharthas'], ['title' => 'Kautilya’s Arthashastra', 'detail' => 'On artha']],
                'te' => ['te' => [
                    'title' => 'జీవితంలోని నాలుగు లక్ష్యాలు (పురుషార్థాలు)',
                    'summary' => 'ధర్మం, అర్థం, కామం, మోక్షం — సమతుల్యమైన మానవ జీవితాన్ని సంప్రదాయం ఎలా వివరిస్తుంది.',
                    'body' => [
                        $p('ఒక మనిషి సాధించదగిన నాలుగు న్యాయమైన లక్ష్యాలను — పురుషార్థాలను — శాస్త్రీయ గ్రంథాలు వివరిస్తాయి. ఇవి కలిసి లోకాన్ని త్యజించడాన్ని కాకుండా, ఒక సంపూర్ణ జీవితాన్ని వర్ణిస్తాయి.'),
                        $h('నాలుగు లక్ష్యాలు'),
                        $list(['ధర్మం — సరైన ప్రవర్తన మరియు కర్తవ్యం, మిగిలిన వాటికి పునాది', 'అర్థం — సంపద, జీవనోపాధి మరియు భద్రత, నిజాయితీగా సాధించేది', 'కామం — ఆనందం, ప్రేమ మరియు సౌందర్యాన్ని ఆస్వాదించడం, ధర్మ పరిధిలో', 'మోక్షం — విముక్తి, జనన మరణ చక్రం నుండి స్వేచ్ఛ'], true),
                        $h('ధర్మం ఎందుకు మొదట వస్తుంది'),
                        $p('సంపదను, ఆనందాన్ని గ్రంథాలు ఖండించవు. కానీ వాటిని ధర్మం లోపల ఉంచుతాయి: ఇతరులకు హాని చేసి సంపాదించిన ధనం, లేదా ఇచ్చిన మాటను తప్పే ఆనందం — మంచి జీవితాన్ని సాధ్యం చేసే క్రమాన్నే దెబ్బతీస్తాయి.'),
                        $h('జీవిత దశలు'),
                        $p('ఆశ్రమ వ్యవస్థ — విద్యార్థి, గృహస్థు, విశ్రాంత జీవి (వానప్రస్థుడు) మరియు సన్యాసి — ఈ లక్ష్యాలను జీవితకాలమంతటా అమరుస్తుంది. గృహస్థాశ్రమం సంపదను సృష్టించి పంచుకుంటుంది కాబట్టి, మిగిలిన అన్నింటికీ ఆధారంగా దాన్ని ప్రశంసిస్తారు.'),
                        $note('సంపాదకీయ అవలోకనం. వివిధ సంప్రదాయ శాఖలు ఈ లక్ష్యాలకు వేర్వేరు ప్రాధాన్యం ఇస్తాయి.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Classical texts describe four legitimate aims a human being may pursue — the puruṣārthas. Together they describe a full life rather than a renunciation of the world.'),
                    $h('The four aims'),
                    $list(['Dharma — right conduct and duty, the foundation for the others', 'Artha — prosperity, livelihood and security, pursued honestly', 'Kāma — pleasure, love and the enjoyment of beauty, within the bounds of dharma', 'Mokṣa — liberation, freedom from the cycle of birth and death'], true),
                    $h('Why dharma comes first'),
                    $p('Wealth and pleasure are not condemned. But the texts place them inside dharma: wealth gained by harming others, or pleasure that breaks commitments, undermines the very order that makes a good life possible.'),
                    $h('Stages of life'),
                    $p('The āśrama scheme — student, householder, retiree and renunciant — maps these aims across a lifetime. The householder (gṛhastha) stage is praised as the support of all the others because it produces and shares wealth.'),
                    $note('Editorial overview. Specific schools weigh these aims differently.'),
                ],
            ],
            [
                'category' => 'dharma-foundations', 'slug' => 'understanding-karma', 'title' => 'Understanding karma',
                'summary' => 'Karma is not fate. A clear look at action, consequence and freedom in the tradition.',
                'tags' => ['karma', 'foundations', 'gita'],
                'references' => [['title' => 'Bhagavad Gita, chapters 2–5', 'detail' => 'Public-domain Sanskrit text'], ['title' => 'Brihadaranyaka Upanishad 4.4.5', 'detail' => 'Public-domain Sanskrit text']],
                'te' => ['te' => [
                    'title' => 'కర్మను అర్థం చేసుకోవడం',
                    'summary' => 'కర్మ అంటే విధి కాదు. సంప్రదాయంలో కర్మ, దాని ఫలితం మరియు స్వేచ్ఛపై స్పష్టమైన దృష్టి.',
                    'body' => [
                        $p('కర్మ అంటే అక్షరాలా “క్రియ” లేదా “పని”. ఉద్దేశపూర్వకంగా చేసే పనులు వాటిని చేసే వ్యక్తిని తీర్చిదిద్దుతాయని, ఈ జన్మలోనూ ఆ తర్వాతా ఫలితాలను ఇస్తాయని కర్మ సిద్ధాంతం చెబుతుంది.'),
                        $h('కర్మ అంటే విధివాదం కాదు'),
                        $p('కర్మను మార్చలేని విధిగా భావించడం ఒక సాధారణ అపోహ. సంప్రదాయం దానికి విరుద్ధంగా చెబుతుంది: పనులకు ప్రాముఖ్యత ఉంది కాబట్టే, ఇప్పటి ఎంపికలు భవిష్యత్తును తీర్చిదిద్దగలవు. మనం ఎదుర్కొనే కొన్ని పరిస్థితులను గత కర్మ వివరిస్తుంది; వాటికి మనం ఎలా స్పందిస్తామనేది ఇప్పుడు మనం చేసే కర్మే.'),
                        $h('మూడు రకాల కర్మ'),
                        $list(['సంచిత — గతం నుండి పోగైన నిల్వ', 'ప్రారబ్ధ — ఈ జన్మలో ఇప్పటికే ఫలమిస్తున్న భాగం', 'ఆగామి (క్రియమాణ) — ఇప్పటి పనుల వల్ల ఏర్పడే కొత్త కర్మ']),
                        $h('ఆసక్తి లేకుండా కర్మ చేయడం'),
                        $p('భగవద్గీతలోని కర్మయోగం, ఫలితాలపై ఆందోళనతో కూడిన ఆసక్తిని విడిచిపెట్టి, తన కర్తవ్యాన్ని చక్కగా నిర్వర్తించమని బోధిస్తుంది. దీని అర్థం ఫలితాలను పట్టించుకోకపోవడం కాదు; దురాశ లేదా భయంతో కాకుండా కర్తవ్యం మరియు భక్తితో కర్మ చేయడం.'),
                        $note('కర్మను “తొలగించడానికి” Temple Astro పరిహారాలను విక్రయించదు. డబ్బు తీసుకుని ఖచ్చితమైన ఫలితాలకు హామీ ఇచ్చే ఎవరి విషయంలోనైనా జాగ్రత్తగా ఉండండి.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Karma literally means “action”. The teaching of karma holds that intentional actions shape the person who acts and produce consequences, in this life and beyond.'),
                    $h('Karma is not fatalism'),
                    $p('A common misunderstanding treats karma as an unchangeable destiny. The tradition says the opposite: because actions matter, present choices can shape the future. Past karma explains some of the circumstances we meet; how we respond is our own action now.'),
                    $h('Three kinds of karma'),
                    $list(['Sañcita — the accumulated store from the past', 'Prārabdha — the portion already bearing fruit in this life', 'Āgāmi (kriyamāṇa) — new karma created by present actions']),
                    $h('Acting without attachment'),
                    $p('The Bhagavad Gita’s karma yoga teaches doing one’s duty well while letting go of anxious attachment to results. This does not mean not caring about outcomes; it means acting from duty and devotion rather than from greed or fear.'),
                    $note('Temple Astro does not sell remedies to “remove” karma. Be cautious of anyone who promises guaranteed outcomes for payment.'),
                ],
            ],

            // Deities
            [
                'category' => 'deities', 'slug' => 'ganesha-remover-of-obstacles', 'title' => 'Ganesha, remover of obstacles',
                'summary' => 'Why Ganesha is worshipped first, and what his familiar form signifies.',
                'tags' => ['ganesha', 'vinayaka-chavithi', 'deities'], 'tradition' => 'Pan-Hindu; especially Ganapatya and Smarta',
                'references' => [['title' => 'Mudgala Purana and Ganesha Purana', 'detail' => 'Public-domain Sanskrit texts'], ['title' => 'Ganapati Atharvashirsha', 'detail' => 'Public-domain Sanskrit text']],
                'te' => ['te' => [
                    'title' => 'విఘ్నాలను తొలగించే వినాయకుడు',
                    'summary' => 'వినాయకుణ్ణి మొదట ఎందుకు పూజిస్తారు, ఆయన సుపరిచిత రూపం దేనిని సూచిస్తుంది.',
                    'body' => [
                        $p('గణేశుడు — వినాయకుడు, గణపతి, విఘ్నేశ్వరుడు అని కూడా పిలుస్తారు — దాదాపు ప్రతి పూజ, ప్రయాణం మరియు కొత్త ప్రయత్నం ప్రారంభంలో ఆయనను ఆవాహన చేస్తారు. విఘ్నేశ్వరుడిగా ఆయన విఘ్నాలకు అధిపతి: మంచి పనులకు అడ్డుగా నిలిచే వాటిని ఆయన తొలగిస్తారు.'),
                        $h('రూపం మరియు దాని అర్థం'),
                        $list(['ఏనుగు తల — జ్ఞానం మరియు శ్రద్ధగా వినే సామర్థ్యం', 'పెద్ద పొట్ట — సుఖమైనా దుఃఖమైనా అన్ని అనుభవాలను ఇముడ్చుకునే శక్తి', 'విరిగిన దంతం — త్యాగం; వ్యాసుడు చెబుతుండగా మహాభారతాన్ని రాయడానికి ఆయన దాన్ని విరిచారని ఒక కథ చెబుతుంది', 'వాహనంగా మూషికం — చంచలమైన కోరికపై అదుపు', 'చేతిలో మోదకం — ఆధ్యాత్మిక సాధన యొక్క మాధుర్యం']),
                        $h('ఇంట్లో పూజ'),
                        $p('సరళమైన వినాయక పూజ సంకల్పం (ఉద్దేశ ప్రకటన)తో మొదలవుతుంది; తర్వాత గరిక, ఎర్రని పూలు, మోదకాలు లేదా పండ్లు సమర్పించి, ఆయన నామాలను పఠిస్తారు. వినాయక చవితి నాడు కుటుంబాలు మట్టి విగ్రహాన్ని ఇరవై ఒక్క రకాల పత్రాలతో పూజిస్తాయి.'),
                        $h('తెలుగు ఇళ్లలో వినాయకుడు'),
                        $p('దాదాపు ప్రతి తెలుగు పూజకు ముందు “శుక్లాంబరధరం” శ్లోకం పఠిస్తారు; పిల్లలు సంప్రదాయంగా తమ మొదటి పాఠాలను వినాయక ప్రార్థనతో ప్రారంభిస్తారు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Ganesha — also called Vinayaka, Ganapati and Vighneshwara — is invoked at the beginning of almost every ritual, journey and new venture. As Vighneshwara he is the lord of obstacles: he removes those that stand in the way of good undertakings.'),
                    $h('The form and its meaning'),
                    $list(['Elephant head — wisdom and the capacity to listen', 'Large belly — the ability to hold all experiences, pleasant and unpleasant', 'Broken tusk — sacrifice; one story says he broke it to write the Mahabharata as Vyasa dictated', 'Mouse (mūṣika) as vehicle — mastery over restless desire', 'Modaka in hand — the sweetness of spiritual attainment']),
                    $h('Worship at home'),
                    $p('A simple Ganesha puja begins with a sankalpam (statement of intent), followed by offerings of durva grass, red flowers, modakas or fruit, and the recitation of his names. On Vinayaka Chavithi families worship a clay image with twenty-one kinds of leaves.'),
                    $h('Ganesha in Telugu homes'),
                    $p('The verse “Śuklāmbaradharaṃ” is recited before nearly every Telugu puja, and children traditionally begin their first lessons with a prayer to Ganesha.'),
                ],
            ],
            [
                'category' => 'deities', 'slug' => 'lakshmi-goddess-of-abundance', 'title' => 'Lakshmi, goddess of abundance',
                'summary' => 'Lakshmi as prosperity, auspiciousness and grace — and how she is worshipped in Telugu households.',
                'tags' => ['lakshmi', 'varalakshmi-vratam', 'deepavali', 'deities'], 'tradition' => 'Vaishnava and pan-Hindu',
                'references' => [['title' => 'Sri Suktam (Rig Veda khila)', 'detail' => 'Public-domain Sanskrit hymn'], ['title' => 'Vishnu Purana, on the churning of the ocean', 'detail' => 'Public-domain Sanskrit text']],
                'te' => ['te' => [
                    'title' => 'లక్ష్మీదేవి — సమృద్ధికి అధిదేవత',
                    'summary' => 'సంపద, శుభం మరియు అనుగ్రహ స్వరూపిణి అయిన లక్ష్మీదేవి — తెలుగు ఇళ్లలో ఆమెను ఎలా పూజిస్తారు.',
                    'body' => [
                        $p('లక్ష్మీదేవి సంపద, సౌందర్యం మరియు శుభానికి (శ్రీ) అధిదేవత, శ్రీమహావిష్ణువు యొక్క నిత్య సహచరి. క్షీరసాగర మథనం కథలో ఆమె కమలంపై ఆసీనురాలై ఆవిర్భవించి, విష్ణువును తన సహచరుడిగా ఎన్నుకుంటుంది.'),
                        $h('సంపద కంటే ఎక్కువ'),
                        $p('భక్తి గ్రంథాలు ఆమె ఎనిమిది రూపాలను (అష్టలక్ష్మి) వర్ణిస్తాయి — ధాన్యం, ధైర్యం, సంతానం, విద్య మరియు విజయం వంటి సంపదలతో సహా. ఈ దృష్టిలో సమృద్ధి అంటే కేవలం డబ్బు మాత్రమే కాదు; ఆరోగ్యం, సామరస్యం మరియు సత్ప్రవర్తన కూడా.'),
                        $h('ఆచారాలు'),
                        $list(['శుక్రవారాలు సంప్రదాయంగా లక్ష్మీ పూజకు సంబంధించినవి', 'శ్రావణ మాసంలో వరలక్ష్మీ వ్రతం', 'దీపావళి సాయంత్రం లక్ష్మీ పూజ', 'ఆమెను స్వాగతించడానికి ఇంటిని శుభ్రంగా ఉంచి, గడపను ముగ్గులతో అలంకరించడం']),
                        $note('సమృద్ధి కోసం ప్రార్థన భక్తి చర్య, లావాదేవీ కాదు. ఏ పూజ కూడా ఆర్థిక ఫలితాలకు హామీ ఇవ్వలేదు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Lakshmi is the goddess of prosperity, beauty and auspiciousness (śrī), and the eternal consort of Lord Vishnu. In the story of the churning of the milk ocean she emerges seated on a lotus and chooses Vishnu as her companion.'),
                    $h('More than wealth'),
                    $p('Devotional texts describe eight forms (Aṣṭa Lakṣmī), including the wealth of grain, courage, children, knowledge and victory. Prosperity in this view includes health, harmony and good character, not only money.'),
                    $h('Observances'),
                    $list(['Fridays are traditionally associated with Lakshmi worship', 'Varalakshmi Vratam in the Shravana month', 'Lakshmi Puja on Deepavali evening', 'Keeping the home clean and the threshold decorated with rangoli to welcome her']),
                    $note('Prayer for prosperity is an act of devotion, not a transaction. No ritual can guarantee financial results.'),
                ],
            ],
            [
                'category' => 'deities', 'slug' => 'hanuman-devotion-and-strength', 'title' => 'Hanuman: devotion and strength',
                'summary' => 'The ideal devotee of Lord Rama, worshipped as Anjaneya across the Telugu states.',
                'tags' => ['hanuman', 'hanuman-jayanti', 'rama', 'deities'], 'tradition' => 'Pan-Hindu',
                'references' => [['title' => 'Valmiki Ramayana, Sundara Kanda', 'detail' => 'Public-domain Sanskrit text'], ['title' => 'Hanuman Chalisa (Tulsidas)', 'detail' => 'Public-domain Awadhi text']],
                'te' => ['te' => [
                    'title' => 'హనుమంతుడు: భక్తి మరియు బలం',
                    'summary' => 'శ్రీరాముని ఆదర్శ భక్తుడు — తెలుగు రాష్ట్రాల అంతటా ఆంజనేయుడిగా పూజలందుకునే దైవం.',
                    'body' => [
                        $p('ఆంజనేయుడు (అంజనాదేవి కుమారుడు), మారుతి (వాయుదేవుని కుమారుడు) అని పిలువబడే హనుమంతుడు, రామాయణంలో శ్రీరాముని అంకిత సేవకుడిగా కీర్తించబడ్డారు. సుందరకాండలో వర్ణించిన, సీతమ్మను వెతకడానికి ఆయన సముద్రాన్ని లంఘించిన ఘట్టం భారతీయ సాహిత్యంలో అత్యంత ప్రియమైన భాగాలలో ఒకటి.'),
                        $h('భక్తులు కోరుకునే గుణాలు'),
                        $list(['నిస్వార్థ భక్తి (దాస్య భక్తి)', 'ధైర్యం మరియు శారీరక బలం', 'విద్య మరియు వాక్చాతుర్యం — ఆయనను వ్యాకరణ పండితుడిగా వర్ణిస్తారు', 'అపార శక్తి ఉన్నా వినయం']),
                        $h('పూజ'),
                        $p('మంగళవారాలు మరియు శనివారాలు హనుమంతుని పూజకు సంప్రదాయ దినాలు. భక్తులు హనుమాన్ చాలీసా లేదా సుందరకాండ పఠిస్తారు, సిందూరం, తమలపాకులు మరియు వడమాల (వడలతో చేసిన మాల) సమర్పిస్తారు. తెలుగు రాష్ట్రాల్లో చాలా మంది హనుమాన్ జయంతితో ముగిసే నలభై రోజుల హనుమాన్ దీక్షను పాటిస్తారు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Hanuman, called Anjaneya (son of Anjana) and Maruti (son of the wind god Vayu), is celebrated in the Ramayana as Lord Rama’s devoted servant. His leap across the ocean to find Sita, told in the Sundara Kanda, is one of the best-loved passages in Indian literature.'),
                    $h('Qualities devotees seek'),
                    $list(['Unselfish devotion (dāsya bhakti)', 'Courage and physical strength', 'Learning and eloquence — he is described as a master of grammar', 'Humility despite great power']),
                    $h('Worship'),
                    $p('Tuesdays and Saturdays are traditional days for Hanuman worship. Devotees recite the Hanuman Chalisa or Sundarakanda, and offer sindoor, betel leaves and vadamala (garlands of vadas). In the Telugu states many observe a forty-day Hanuman deeksha ending on Hanuman Jayanti.'),
                ],
            ],

            // Ritual introductions
            [
                'category' => 'ritual-introductions', 'slug' => 'understanding-sankalpam', 'title' => 'Understanding sankalpam',
                'summary' => 'The statement of intention that opens every puja — what is said and why your name, gotra and place are included.',
                'tags' => ['sankalpam', 'gotra', 'pooja', 'rituals'],
                'references' => [['title' => 'Grihya Sutras (various public-domain editions)', 'detail' => 'Domestic ritual manuals']],
                'te' => ['te' => [
                    'title' => 'సంకల్పం అర్థం చేసుకోవడం',
                    'summary' => 'ప్రతి పూజను ప్రారంభించే సంకల్ప వాక్యం — ఏమి చెబుతారు, మీ పేరు, గోత్రం మరియు స్థలం ఎందుకు చేరుస్తారు.',
                    'body' => [
                        ['type' => 'paragraph', 'text' => 'సంకల్పం అంటే దృఢమైన ఉద్దేశం. పూజ ప్రారంభంలో పురోహితుడు ఎవరు, ఎక్కడ, ఎప్పుడు, ఏ ఉద్దేశంతో ఈ పూజ చేస్తున్నారో ప్రకటిస్తారు.'],
                        ['type' => 'heading', 'text' => 'సంకల్పంలో ఏమి ఉంటుంది'],
                        ['type' => 'list', 'ordered' => false, 'items' => ['కాలం — సంవత్సరం, ఆయనం, ఋతువు, మాసం, పక్షం, తిథి, వారం', 'స్థలం — దేశం మరియు ప్రదేశం', 'కర్త — పేరు, గోత్రం మరియు కుటుంబ సభ్యులు', 'ఉద్దేశం — ఏ ఫలం కోసం పూజ చేస్తున్నారు']],
                        ['type' => 'heading', 'text' => 'గోత్రం తెలియకపోతే'],
                        ['type' => 'paragraph', 'text' => 'గోత్రం తెలియకపోవడం చాలా సాధారణం. అలాంటప్పుడు పురోహితులు సంప్రదాయ పద్ధతిలో సంకల్పం చెబుతారు. టెంపుల్ ఆస్ట్రోలో గోత్రం ఐచ్ఛికం — “తెలియదు” అని ఎంచుకోవచ్చు.'],
                        ['type' => 'heading', 'text' => 'ఎందుకు ముఖ్యం'],
                        ['type' => 'paragraph', 'text' => 'సంకల్పం పూజను ఒక నిర్దిష్ట సమయానికి, స్థలానికి మరియు వ్యక్తికి అనుసంధానిస్తుంది. మనసును ఒకే లక్ష్యంపై నిలుపుతుంది.'],
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Sankalpam means a firm resolve. At the start of a puja the priest states who is performing the ritual, where and when it is being done, and for what purpose. It turns a set of actions into a deliberate offering.'),
                    $h('What a sankalpam contains'),
                    $list(['Time — the samvatsara, ayana, ritu, masa, paksha, tithi and weekday', 'Place — the land and locality, described in traditional terms', 'The performer — name, gotra and family members included', 'The purpose — the wish or gratitude for which the ritual is offered']),
                    $h('If you do not know your gotra'),
                    $p('Many families do not know their gotra, and that is common. Priests have a customary way to perform the sankalpam in that case. On Temple Astro, gotra is always optional — you can choose “Unknown” when you request a pooja.'),
                    $h('Why it matters'),
                    $p('The sankalpam anchors the ritual to a specific time, place and person, and gathers the mind on a single intention. That is why the almanac details — tithi, nakshatra and so on — are recited aloud.'),
                ],
            ],
            [
                'category' => 'ritual-introductions', 'slug' => 'what-happens-in-a-satyanarayana-puja', 'title' => 'What happens in a Satyanarayana puja',
                'summary' => 'A step-by-step guide to the most popular household puja in the Telugu states.',
                'tags' => ['satyanarayana', 'vishnu', 'karthika-purnima', 'pooja', 'rituals'], 'tradition' => 'Vaishnava and Smarta households',
                'references' => [['title' => 'Skanda Purana, Reva Khanda (Satyanarayana katha)', 'detail' => 'Public-domain Sanskrit text']],
                'te' => ['te' => [
                    'title' => 'సత్యనారాయణ పూజలో ఏమి జరుగుతుంది',
                    'summary' => 'తెలుగు రాష్ట్రాల్లో అత్యంత ప్రజాదరణ పొందిన గృహ పూజకు దశలవారీ మార్గదర్శి.',
                    'body' => [
                        $p('సత్యనారాయణ వ్రతంలో సత్యస్వరూపుడైన సత్యనారాయణుడిగా శ్రీమహావిష్ణువును ఆరాధిస్తారు. కుటుంబాలు కృతజ్ఞతగా దీనిని చేస్తాయి — గృహప్రవేశం, వివాహం, కొత్త ఉద్యోగం తర్వాత — అలాగే పౌర్ణమి రోజుల్లో, ముఖ్యంగా కార్తీక పౌర్ణమి నాడు.'),
                        $h('పూజకు ముందు'),
                        $list(['పూజా స్థలాన్ని శుభ్రం చేసి, ఒక చిన్న పీఠం ఏర్పాటు చేయండి', 'కలశం, బియ్యం, పసుపు, కుంకుమ, పూలు, పండ్లు, తమలపాకులు మరియు వక్కలు సిద్ధంగా ఉంచండి', 'ప్రసాదం సిద్ధం చేయండి — అరటిపండు, నెయ్యి మరియు పాలతో చేసే రవ్వ కేసరి (షీరా) సంప్రదాయం']),
                        $h('పూజా క్రమం'),
                        $list(['విఘ్నాల నివారణకు గణపతి పూజ', 'ఉద్దేశాన్ని ప్రకటించే సంకల్పం', 'కలశ పూజ, నవగ్రహాలు మరియు ఇతర దేవతల పూజ', 'షోడశోపచారాలతో (పదహారు ఉపచారాలు) సత్యనారాయణ స్వామి ప్రధాన పూజ', 'ఐదు అధ్యాయాల కథ చదవడం లేదా వినడం', 'హారతి, ప్రసాద వితరణ'], true),
                        $h('వ్రత కథ'),
                        $p('ఐదు చిన్న కథలు, వ్రతం చేస్తామని ఇచ్చిన మాటను నిలబెట్టుకున్న లేదా మరచిపోయిన వ్యక్తుల గురించి చెబుతాయి. ఇచ్చిన మాటను నిలబెట్టుకోవడం, మంచి రోజుల్లో కృతజ్ఞతను మరచిపోకపోవడం వాటి సందేశం.'),
                        $h('ఎంత సమయం పడుతుంది'),
                        $p('ఇంట్లో చేసే సత్యనారాయణ పూజకు సాధారణంగా రెండు నుండి మూడు గంటలు పడుతుంది. ఏమి సిద్ధంగా ఉంచాలో మీ పురోహితులు నిర్ధారిస్తారు.'),
                        $note('Temple Astroలో సత్యనారాయణ పూజ స్వతంత్ర సేవాదాత సేవగా జాబితా చేయబడింది. ఏ బుకింగ్ అయినా అభ్యర్థన, ఖచ్చితమైన ఆఫర్ మరియు చెల్లింపు ప్రక్రియను అనుసరిస్తుంది.'),
                    ],
                    'approved' => true,
                ]],
                'minutes' => 5,
                'body' => [
                    $p('The Satyanarayana vratam honours Lord Vishnu as Satyanarayana, the embodiment of truth. Families perform it to give thanks — after a housewarming, a wedding, a new job — and on full-moon days, especially Karthika Purnima.'),
                    $h('Before the puja'),
                    $list(['Clean the puja space and set up a low platform (peetham)', 'Keep ready: kalasham, rice, turmeric, kumkum, flowers, fruits, betel leaves and nuts', 'Prepare the prasadam — sheera (rava kesari) made with banana, ghee and milk is traditional']),
                    $h('The order of the ritual'),
                    $list(['Ganapati puja to remove obstacles', 'Sankalpam stating the purpose', 'Kalasha puja and worship of the navagrahas and other deities', 'Main puja of Satyanarayana with the sixteen upacharas (offerings)', 'Reading or listening to the five chapters of the katha', 'Aarti, distribution of prasadam'], true),
                    $h('The katha'),
                    $p('The five short stories tell of people who kept or forgot their promise to perform the vratam. Their message is about keeping one’s word and remembering gratitude in good times.'),
                    $h('How long it takes'),
                    $p('A household Satyanarayana puja usually takes two to three hours. Your purohit will confirm what to keep ready.'),
                    $note('Temple Astro lists Satyanarayana puja as an independent provider service. Any booking follows the request, exact offer and payment flow.'),
                ],
            ],
            [
                'category' => 'ritual-introductions', 'slug' => 'homam-the-sacred-fire-ritual', 'title' => 'Homam: the sacred fire ritual',
                'summary' => 'Why offerings are made into fire, and what to expect when a homam is performed at home.',
                'tags' => ['homam', 'agni', 'ganesha', 'rituals'],
                'references' => [['title' => 'Rig Veda 1.1 (Agni Suktam)', 'detail' => 'Public-domain Sanskrit text'], ['title' => 'Grihya Sutras', 'detail' => 'Domestic fire rituals']],
                'te' => ['te' => [
                    'title' => 'హోమం: పవిత్ర అగ్ని కార్యం',
                    'summary' => 'అగ్నిలో ఆహుతులు ఎందుకు సమర్పిస్తారు, ఇంట్లో హోమం చేసేటప్పుడు ఏమి ఆశించవచ్చు.',
                    'body' => [
                        $p('హోమం (హోమ లేదా హవన్ అని కూడా అంటారు) అనేది మంత్రాలు జపిస్తూ, ప్రతిష్ఠించిన అగ్నిలో ఆహుతులు సమర్పించే క్రతువు. అగ్నిని దేవతలకు ఆహుతులను చేర్చే దూతగా భావిస్తారు — ఋగ్వేదం అగ్నిని స్తుతించే సూక్తంతోనే ప్రారంభమవుతుంది.'),
                        $h('ఏమి సమర్పిస్తారు'),
                        $list(['నెయ్యి — ప్రధాన ఆహుతి', 'సమిధలు — పవిత్ర వృక్షాల చిన్న పుల్లలు', 'హోమాన్ని బట్టి ధాన్యాలు, నువ్వులు, మూలికలు మరియు నిర్దిష్ట ద్రవ్యాలు', 'చివరి సంపూర్ణ ఆహుతి (పూర్ణాహుతి), తరచుగా వస్త్రంలో చుట్టిన కొబ్బరికాయ']),
                        $h('ఇంట్లో భద్రత'),
                        $p('హోమాల వల్ల పొగ మరియు వేడి వస్తాయి. గాలి బాగా ఆడే స్థలాన్ని ఎంచుకోండి, హోమకుండం చుట్టూ ఖాళీ ఉంచండి, దగ్గరలో నీరు ఉంచండి, పిల్లలను మరియు పెంపుడు జంతువులను దూరంగా ఉంచండి. స్మోక్ అలారాలు అమర్చి ఉంటే భవన నిర్వహణకు తెలియజేయండి.'),
                        $h('సాధారణ హోమాలు'),
                        $p('కొత్త ప్రారంభాలకు ముందు గణపతి హోమం చేస్తారు; నవగ్రహ హోమం తొమ్మిది గ్రహాలకు సంబంధించినది; రక్షణ మరియు ఆరోగ్యం కోసం సుదర్శన మరియు మృత్యుంజయ హోమాలు చేస్తారు. హోమం ఒక ఆరాధన — అది ఏ నిర్దిష్ట ఫలితానికీ హామీ ఇవ్వదు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('A homam (also homa or havan) is a ritual in which offerings are made into a consecrated fire while mantras are chanted. Agni, the fire, is regarded as the messenger who carries offerings to the deities — the Rig Veda opens with a hymn to Agni.'),
                    $h('What is offered'),
                    $list(['Ghee (clarified butter) — the principal offering', 'Samidhas — small sticks of sacred woods', 'Grains, sesame, herbs and specific items depending on the homam', 'A final full offering (purnahuti), often a coconut wrapped in cloth']),
                    $h('Safety at home'),
                    $p('Homams produce smoke and heat. Choose a ventilated space, keep a clear area around the homa kundam, keep water nearby, and keep children and pets at a distance. Inform building management if smoke alarms are installed.'),
                    $h('Common homams'),
                    $p('Ganapathi homam is performed before new beginnings; Navagraha homam addresses the nine planets; Sudarshana and Mrityunjaya homams are performed for protection and health. A homam is an act of worship — it does not guarantee any particular outcome.'),
                ],
            ],

            // Scripture introductions
            [
                'category' => 'scripture-introductions', 'slug' => 'introduction-to-the-bhagavad-gita', 'title' => 'An introduction to the Bhagavad Gita',
                'summary' => 'Seven hundred verses on a battlefield: what the Gita is, how it is structured and how to begin reading it.',
                'tags' => ['gita', 'krishna', 'scriptures', 'krishna-janmashtami'],
                'references' => [['title' => 'Bhagavad Gita (Mahabharata, Bhishma Parva 25–42)', 'detail' => 'Public-domain Sanskrit text'], ['title' => 'Classical commentaries of Shankara, Ramanuja and Madhva', 'detail' => 'Public-domain Sanskrit texts']],
                'te' => ['te' => [
                    'title' => 'భగవద్గీతకు ఒక పరిచయం',
                    'summary' => 'యుద్ధభూమిలో ఏడు వందల శ్లోకాలు: గీత అంటే ఏమిటి, దాని నిర్మాణం ఎలా ఉంటుంది, చదవడం ఎలా ప్రారంభించాలి.',
                    'body' => [
                        $p('భగవద్గీత (“భగవంతుని గానం”) మహాభారతంలో సుమారు ఏడు వందల శ్లోకాల సంభాషణ. కురుక్షేత్ర యుద్ధభూమిలో, తన స్వంత బంధువులతో యుద్ధం చేయాల్సి రావడం చూసి యోధుడైన అర్జునుడు దుఃఖంతో కుంగిపోతాడు. అతని రథసారథిగా ఉన్న శ్రీకృష్ణుడు కర్తవ్యం, ఆత్మ మరియు భక్తి గురించిన బోధనలతో సమాధానం ఇస్తారు.'),
                        $h('నిర్మాణం'),
                        $p('గీతలో పద్దెనిమిది అధ్యాయాలు ఉన్నాయి. వాటిని ఆరేసి అధ్యాయాల మూడు సమూహాలుగా చదవడం ఒక సంప్రదాయ పద్ధతి: మొదటిది కర్మకు, మధ్యది భక్తికి, చివరిది జ్ఞానానికి ప్రాధాన్యం ఇస్తాయి — అయితే ఈ మూడు అంశాలు గ్రంథమంతటా ఉంటాయి.'),
                        $h('ముఖ్య భావనలు'),
                        $list(['ఆత్మ శాశ్వతమైనది, శరీరం మరణించినప్పుడు అది నశించదు', 'ఫలితాలపై స్వార్థపూరిత ఆసక్తి లేకుండా మీ కర్తవ్యం ప్రకారం కర్మ చేయండి', 'భగవంతునిపై భక్తే అత్యున్నత శరణం', 'జయాపజయాలలో సమభావం']),
                        $h('ఎలా ప్రారంభించాలి'),
                        $p('నెమ్మదిగా చదవండి — రోజుకు కొన్ని శ్లోకాలు. 2వ అధ్యాయం ఒక అవలోకనం ఇస్తుంది; 12వ అధ్యాయం చిన్నది, భక్తిపై దృష్టి పెడుతుంది. సంస్కృతంతో పాటు అనువాదాన్ని ఉపయోగించడం సహాయపడుతుంది; వేర్వేరు వ్యాఖ్యాతలు (అద్వైతం, విశిష్టాద్వైతం, ద్వైతం) ముఖ్య శ్లోకాలను వేర్వేరుగా వ్యాఖ్యానిస్తారు.'),
                        $h('వ్యాఖ్యాన సంప్రదాయాలు'),
                        $p('శంకరాచార్యులు, రామానుజాచార్యులు మరియు మధ్వాచార్యులు ప్రతి ఒక్కరూ ప్రభావవంతమైన వ్యాఖ్యానాలు రాశారు. వారి మధ్య భేదాలను చదవడం, సంప్రదాయం జాగ్రత్తైన చర్చను స్వాగతిస్తుందని గ్రహించడానికి ఉత్తమ మార్గాలలో ఒకటి.'),
                    ],
                    'approved' => true,
                ]],
                'minutes' => 5,
                'body' => [
                    $p('The Bhagavad Gita (“Song of the Lord”) is a dialogue of about seven hundred verses within the Mahabharata. On the battlefield of Kurukshetra, the warrior Arjuna is overcome by grief at the prospect of fighting his own relatives. Lord Krishna, serving as his charioteer, responds with teachings on duty, the self and devotion.'),
                    $h('The structure'),
                    $p('The Gita has eighteen chapters. A traditional way to read it groups them into three sets of six: the first emphasising action (karma), the middle devotion (bhakti), and the last knowledge (jñāna) — though all three themes run throughout.'),
                    $h('Key ideas'),
                    $list(['The self (ātman) is eternal and is not destroyed when the body dies', 'Act according to your duty without selfish attachment to results', 'Devotion to the Lord as the highest refuge', 'Equanimity in success and failure']),
                    $h('How to begin'),
                    $p('Read slowly — a few verses a day. Chapter 2 gives an overview; chapter 12 is short and focuses on devotion. Using a translation alongside the Sanskrit helps, and different commentators (Advaita, Vishishtadvaita, Dvaita) interpret key verses differently.'),
                    $h('Commentary traditions'),
                    $p('Shankaracharya, Ramanujacharya and Madhvacharya each wrote influential commentaries. Reading their differences is one of the best ways to see that the tradition welcomes careful debate.'),
                ],
            ],
            [
                'category' => 'scripture-introductions', 'slug' => 'the-upanishads-an-orientation', 'title' => 'The Upanishads: an orientation',
                'summary' => 'The philosophical heart of the Vedas — what the Upanishads ask, and which ones to read first.',
                'tags' => ['upanishads', 'vedas', 'scriptures'],
                'references' => [['title' => 'Isha, Kena, Katha, Mundaka, Mandukya, Taittiriya, Chandogya and Brihadaranyaka Upanishads', 'detail' => 'Public-domain Sanskrit texts']],
                'te' => ['te' => [
                    'title' => 'ఉపనిషత్తులు: ఒక పరిచయం',
                    'summary' => 'వేదాల తాత్విక హృదయం — ఉపనిషత్తులు ఏమి ప్రశ్నిస్తాయి, ముందుగా ఏవి చదవాలి.',
                    'body' => [
                        $p('ఉపనిషత్తులు వేదాల ముగింపు భాగాలు — అందుకే వాటికి వేదాంతం, “వేదం యొక్క అంతం” అనే పేరు. అవి అత్యంత లోతైన ప్రశ్నలను పరిశీలిస్తాయి: ఆత్మ అంటే ఏమిటి? పరమ సత్యం (బ్రహ్మం) అంటే ఏమిటి? ఆ రెండింటికీ సంబంధం ఏమిటి?'),
                        $h('ప్రధాన ఉపనిషత్తులు'),
                        $p('సంప్రదాయం వందకు పైగా ఉపనిషత్తులను లెక్కిస్తుంది, కానీ గొప్ప ఆచార్యులు వ్యాఖ్యానాలు రాసినందున సుమారు పది నుండి పదమూడు ఉపనిషత్తుల సమూహాన్ని ప్రధానమైనవిగా పరిగణిస్తారు. అవి చాలా చిన్నదైన ఈశ (పద్దెనిమిది శ్లోకాలు) నుండి దీర్ఘమైన బృహదారణ్యకం వరకు ఉంటాయి.'),
                        $h('ఎక్కడ ప్రారంభించాలి'),
                        $list(['ఈశ — లోకంలో నిర్లిప్తతతో జీవించడంపై సంక్షిప్త ధ్యానం', 'కఠ — సాక్షాత్తు మృత్యుదేవుణ్ణే ప్రశ్నించిన బాలుడు నచికేతుని కథ', 'కేన — మనస్సు మరియు ఇంద్రియాల వెనుక ఉన్న శక్తి గురించి', 'తైత్తిరీయ — “సహ నావవతు” శాంతి మంత్రాన్ని మరియు పంచకోశాల బోధనను కలిగి ఉంటుంది']),
                        $h('గురువుతో అధ్యయనం'),
                        $p('ఉపనిషత్తుల భాష సంక్షిప్తమైనది, వేదాంత శాఖలు వాటిని వేర్వేరుగా అర్థం చేసుకుంటాయి కాబట్టి, వాటిని సంప్రదాయంగా గురువు వద్ద అధ్యయనం చేస్తారు. ఇలాంటి పరిచయం మీకు దిశను చూపగలదు, కానీ ఆ అధ్యయనానికి ప్రత్యామ్నాయం కాదు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('The Upanishads are the concluding portions of the Vedas — hence the name Vedānta, “the end of the Veda”. They explore the deepest questions: What is the self? What is the ultimate reality (Brahman)? How are they related?'),
                    $h('The principal Upanishads'),
                    $p('Tradition counts more than a hundred Upanishads, but a group of about ten to thirteen is regarded as principal because the great teachers commented on them. They range from the very short Isha (eighteen verses) to the long Brihadaranyaka.'),
                    $h('Where to begin'),
                    $list(['Isha — a compact meditation on living in the world with detachment', 'Katha — the story of the boy Nachiketa who questions Death itself', 'Kena — on the power behind the mind and senses', 'Taittiriya — includes the Shanti mantra “Saha nāvavatu” and the teaching of the five sheaths']),
                    $h('Reading with a teacher'),
                    $p('The Upanishads are traditionally studied with a teacher, because their language is compressed and the schools of Vedanta read them differently. An introduction like this one can orient you, but not replace that study.'),
                ],
            ],
            [
                'category' => 'scripture-introductions', 'type' => 'verse', 'nature' => 'quotation', 'slug' => 'bhagavad-gita-2-47', 'title' => 'Bhagavad Gita 2.47 — on action and its fruits',
                'summary' => 'Perhaps the most quoted verse of the Gita: act, but do not be bound by the results.',
                'tags' => ['gita', 'karma', 'verse'], 'rights' => 'Sanskrit original in the public domain.',
                'references' => [['title' => 'Bhagavad Gita 2.47', 'detail' => 'Mahabharata, Bhishma Parva; public-domain Sanskrit text']],
                'minutes' => 2,
                'te' => ['te' => [
                    'title' => 'భగవద్గీత 2.47 — కర్మ మరియు దాని ఫలం',
                    'summary' => 'గీతలో అత్యంత ప్రసిద్ధమైన శ్లోకం: కర్మ చేయి, కానీ ఫలానికి బంధీ కాకు.',
                    'body' => [
                        $verse("कर्मण्येवाधिकारस्ते मा फलेषु कदाचन ।\nमा कर्मफलहेतुर्भूर्मा ते सङ्गोऽस्त्वकर्मणि ॥", 'sa-Deva', "karmaṇy evādhikāras te mā phaleṣu kadācana |\nmā karmaphalahetur bhūr mā te saṅgo 'stv akarmaṇi ||", 'నీ బాధ్యత కర్మ చేయడం వరకే, అది ఇచ్చే ఫలంతో ఎప్పుడూ కాదు. కర్మఫలాన్ని నీ ప్రేరణగా చేసుకోకు — అలాగని కర్మను విడిచిపెట్టే స్థితిలోకి కూడా జారిపోకు.'),
                        $h('సందర్భం'),
                        $p('అర్జునుడు యుద్ధం చేయనని నిరాకరించిన తర్వాత, రెండవ అధ్యాయంలో శ్రీకృష్ణుడు ఈ మాటలు చెబుతారు. తర్వాత కర్మయోగంగా విస్తరించిన సూత్రాన్ని ఈ శ్లోకం నిర్దేశిస్తుంది.'),
                        $h('ఒక సాధారణ అపార్థం'),
                        $p('ఈ శ్లోకాన్ని కొన్నిసార్లు “ఫలితాల గురించి పట్టించుకోవద్దు” అని ఉదహరిస్తారు. దాని రెండవ పంక్తి వ్యతిరేక తప్పును కూడా నిరాకరిస్తుంది: కర్మను విడిచిపెట్టకూడదు. పూర్తిగా, బాధ్యతాయుతంగా కర్మ చేయాలి — ఫలితాలపై దురాశ లేదా ఆందోళన ఆ కర్మను నడిపించకుండా చూసుకోవాలి — అనేదే బోధన.'),
                        $note('అర్థం Temple Astro కోసం రాయబడింది. శంకరాచార్యులు, రామానుజాచార్యులు వంటి వ్యాఖ్యాతలు ఈ శ్లోకాన్ని వేర్వేరు దృష్టికోణాలతో వివరిస్తారు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $verse("कर्मण्येवाधिकारस्ते मा फलेषु कदाचन ।\nमा कर्मफलहेतुर्भूर्मा ते सङ्गोऽस्त्वकर्मणि ॥", 'sa-Deva', "karmaṇy evādhikāras te mā phaleṣu kadācana |\nmā karmaphalahetur bhūr mā te saṅgo 'stv akarmaṇi ||", 'Your concern is with the action alone, never with what it yields. Do not make the fruit of action your motive — and do not let yourself slide into inaction either.'),
                    $h('Context'),
                    $p('Krishna speaks these words to Arjuna in the second chapter, after Arjuna refuses to fight. The verse sets out the principle later developed as karma yoga.'),
                    $h('A common misreading'),
                    $p('The verse is sometimes quoted as “do not care about results”. Its second line rules out the opposite error too: one should not give up action. The teaching is to act fully and responsibly, without letting greed or anxiety about outcomes drive the action.'),
                    $note('Meaning rendered for Temple Astro. Commentators such as Shankara and Ramanuja explain the verse with different emphases.'),
                ],
            ],

            // Slokas & stotras
            [
                'category' => 'slokas-stotras', 'type' => 'verse', 'nature' => 'quotation', 'slug' => 'gayatri-mantra', 'title' => 'Gayatri mantra',
                'summary' => 'The Rig Vedic prayer to Savitr for an illumined mind, recited at dawn and dusk.',
                'tags' => ['gayatri', 'surya', 'mantra', 'verse', 'ratha-saptami'], 'rights' => 'Vedic text in the public domain.',
                'references' => [['title' => 'Rig Veda 3.62.10', 'detail' => 'Attributed to the seer Vishvamitra; public-domain Sanskrit text']],
                'minutes' => 2,
                'te' => ['te' => [
                    'title' => 'గాయత్రీ మంత్రం',
                    'summary' => 'ప్రకాశవంతమైన బుద్ధి కోసం సవితృ దేవునికి చేసే ఋగ్వేద ప్రార్థన — ఉదయం, సాయంత్రం జపిస్తారు.',
                    'body' => [
                        $verse("ॐ भूर्भुवः स्वः ।\nतत्सवितुर्वरेण्यं भर्गो देवस्य धीमहि ।\nधियो यो नः प्रचोदयात् ॥", 'sa-Deva', "oṃ bhūr bhuvaḥ svaḥ |\ntat savitur vareṇyaṃ bhargo devasya dhīmahi |\ndhiyo yo naḥ pracodayāt ||", 'ఓం. భూమి, అంతరిక్షం మరియు స్వర్గం. ఆరాధనీయమైన సవితృ దేవుని దివ్య తేజస్సును మేము ధ్యానిస్తాము; ఆ వెలుగు మా బుద్ధులను మేల్కొలిపి నడిపించుగాక.'),
                        $h('మూలం మరియు వినియోగం'),
                        $p('ఈ మంత్రం ఋగ్వేదంలోని మూడవ మండలం నుండి వచ్చింది; జీవాన్ని ఇచ్చే, ప్రేరణనిచ్చే శక్తిగా సూర్యుడైన సవితృ దేవునికి ఉద్దేశించబడింది. దైనందిన ఆరాధనలో (సంధ్యావందనం) పఠించేటప్పుడు “భూర్భువః స్వః” (మూడు లోకాలు) అనే ప్రారంభ పదాలను సంప్రదాయంగా ముందు చేరుస్తారు.'),
                        $h('పఠన ఆచారాలు'),
                        $p('దీన్ని ఎవరు, ఎలా పఠించాలనే విషయంలో సంప్రదాయాలు వేర్వేరుగా ఉంటాయి — కొన్ని సంప్రదాయాలు విధివత్ పఠనానికి ఉపనయనం (దీక్ష) అవసరమని చెబుతాయి. మీ కుటుంబ సంప్రదాయం లేదా గురువు మార్గదర్శనాన్ని అనుసరించండి.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $verse("ॐ भूर्भुवः स्वः ।\nतत्सवितुर्वरेण्यं भर्गो देवस्य धीमहि ।\nधियो यो नः प्रचोदयात् ॥", 'sa-Deva', "oṃ bhūr bhuvaḥ svaḥ |\ntat savitur vareṇyaṃ bhargo devasya dhīmahi |\ndhiyo yo naḥ pracodayāt ||", 'Om. Earth, sky and heaven. We meditate on the worshipful radiance of the divine Savitr; may that light awaken and guide our minds.'),
                    $h('Source and use'),
                    $p('The mantra comes from the third book of the Rig Veda and is addressed to Savitr, the sun as the life-giving, inspiring power. The opening words “bhūr bhuvaḥ svaḥ” (the three worlds) are traditionally prefixed when it is recited in daily worship (sandhyāvandanam).'),
                    $h('Recitation customs'),
                    $p('Traditions differ on who recites it and how — some require initiation (upanayanam) for formal recitation. Follow the guidance of your family tradition or teacher.'),
                ],
            ],
            [
                'category' => 'slokas-stotras', 'type' => 'verse', 'nature' => 'quotation', 'slug' => 'shuklambaradharam-ganesha-sloka', 'title' => 'Śuklāmbaradharaṃ — the opening prayer',
                'summary' => 'The verse recited at the start of nearly every Telugu puja for the removal of obstacles.',
                'tags' => ['ganesha', 'vinayaka-chavithi', 'sloka', 'verse'], 'rights' => 'Traditional verse in the public domain.',
                'references' => [['title' => 'Traditional dhyāna śloka', 'detail' => 'Widely recited; found in many public-domain stotra collections']],
                'te' => ['te' => [
                    'title' => 'శుక్లాంబరధరం — ప్రారంభ ప్రార్థన',
                    'summary' => 'విఘ్న నివారణ కోసం దాదాపు ప్రతి తెలుగు పూజ ప్రారంభంలో పఠించే శ్లోకం.',
                    'body' => [
                        $verse("शुक्लाम्बरधरं विष्णुं शशिवर्णं चतुर्भुजम् ।\nप्रसन्नवदनं ध्यायेत् सर्वविघ्नोपशान्तये ॥", 'sa-Deva', "śuklāmbaradharaṃ viṣṇuṃ śaśivarṇaṃ caturbhujam |\nprasannavadanaṃ dhyāyet sarvavighnopaśāntaye ||", 'తెల్లని వస్త్రాలు ధరించిన, చంద్రుని వంటి కాంతి గల, నాలుగు భుజాలు మరియు ప్రసన్నమైన ముఖం గల సర్వవ్యాపిని — అన్ని విఘ్నాలు శాంతించడానికి — ధ్యానించాలి.'),
                        $verse("శుక్లాంబరధరం విష్ణుం శశివర్ణం చతుర్భుజమ్ ।\nప్రసన్నవదనం ధ్యాయేత్ సర్వవిఘ్నోపశాంతయే ॥", 'sa-Telu', "śuklāmbaradharaṃ viṣṇuṃ śaśivarṇaṃ caturbhujam |\nprasannavadanaṃ dhyāyet sarvavighnopaśāntaye ||", 'ఇదే శ్లోకం తెలుగు లిపిలో, అనేక గృహ పూజా పుస్తకాలలో ముద్రించిన విధంగా.'),
                        $h('ఇది ఎవరిని ఉద్దేశించినది?'),
                        $p('చాలా తెలుగు ఇళ్లలో ఏ పూజ ప్రారంభించే ముందైనా ఈ శ్లోకాన్ని వినాయకునికి పఠిస్తారు. “విష్ణుం” (సర్వవ్యాపి) అనే పదాన్ని శ్రీమహావిష్ణువును ఉద్దేశించినదిగా కూడా చదవవచ్చని కొందరు వ్యాఖ్యాతలు పేర్కొంటారు. రెండు అర్థాలూ సంప్రదాయసిద్ధమైనవే.'),
                    ],
                    'approved' => true,
                ]],
                'minutes' => 2,
                'body' => [
                    $verse("शुक्लाम्बरधरं विष्णुं शशिवर्णं चतुर्भुजम् ।\nप्रसन्नवदनं ध्यायेत् सर्वविघ्नोपशान्तये ॥", 'sa-Deva', "śuklāmbaradharaṃ viṣṇuṃ śaśivarṇaṃ caturbhujam |\nprasannavadanaṃ dhyāyet sarvavighnopaśāntaye ||", 'One should meditate on the all-pervading one, clothed in white, bright as the moon, with four arms and a gracious face, so that every obstacle is calmed.'),
                    $verse("శుక్లాంబరధరం విష్ణుం శశివర్ణం చతుర్భుజమ్ ।\nప్రసన్నవదనం ధ్యాయేత్ సర్వవిఘ్నోపశాంతయే ॥", 'sa-Telu', "śuklāmbaradharaṃ viṣṇuṃ śaśivarṇaṃ caturbhujam |\nprasannavadanaṃ dhyāyet sarvavighnopaśāntaye ||", 'The same verse in Telugu script, as printed in many household puja books.'),
                    $h('To whom is it addressed?'),
                    $p('In most Telugu homes the verse is recited to Lord Ganesha before beginning any puja. Some commentators note that the word “viṣṇum” (the all-pervading one) can also be read as addressing Lord Vishnu. Both readings are traditional.'),
                ],
            ],
            [
                'category' => 'slokas-stotras', 'type' => 'verse', 'nature' => 'quotation', 'slug' => 'saha-navavatu-shanti-mantra', 'title' => 'Saha nāvavatu — a peace invocation',
                'summary' => 'The Shanti mantra recited by teacher and student together before study.',
                'tags' => ['shanti-mantra', 'upanishads', 'verse', 'guru-purnima'], 'rights' => 'Upanishadic text in the public domain.',
                'references' => [['title' => 'Taittiriya Upanishad (Brahmananda Valli) and Katha Upanishad', 'detail' => 'Public-domain Sanskrit texts']],
                'te' => ['te' => [
                    'title' => 'సహ నావవతు — శాంతి ప్రార్థన',
                    'summary' => 'అధ్యయనానికి ముందు గురువు, శిష్యుడు కలిసి పఠించే శాంతి మంత్రం.',
                    'body' => [
                        $verse("ॐ सह नाववतु । सह नौ भुनक्तु ।\nसह वीर्यं करवावहै ।\nतेजस्वि नावधीतमस्तु मा विद्विषावहै ॥\nॐ शान्तिः शान्तिः शान्तिः ॥", 'sa-Deva', "oṃ saha nāv avatu | saha nau bhunaktu |\nsaha vīryaṃ karavāvahai |\ntejasvi nāv adhītam astu mā vidviṣāvahai ||\noṃ śāntiḥ śāntiḥ śāntiḥ ||", 'ఓం. పరమాత్మ మా ఇద్దరినీ కలిసి రక్షించుగాక; మా ఇద్దరినీ కలిసి పోషించుగాక. మేము కలిసి ఉత్సాహంతో శ్రమించెదము గాక. మా అధ్యయనం తేజస్సుతో నిండుగాక. మేము ఎప్పుడూ ఒకరినొకరు ద్వేషించకుందుము గాక. ఓం, శాంతి, శాంతి, శాంతి.'),
                        $h('గురువు మరియు శిష్యుడు'),
                        $p('“మా ఇద్దరినీ” అంటే గురువు మరియు శిష్యుడు. ఈ ప్రార్థన విద్యలో విజయాన్ని మాత్రమే కాక, వారి మధ్య సామరస్యాన్ని కూడా కోరుతుంది — విద్య అనేది ఇద్దరూ కలిసి చేసే ప్రయత్నమని గుర్తు చేస్తుంది.'),
                        $h('“శాంతి” మూడుసార్లు ఎందుకు?'),
                        $p('మూడుసార్లు చెప్పే శాంతి, మూడు రకాల అలజడుల నుండి శాంతిని కోరుతుందనేది ఒక సాధారణ వివరణ: మనలోపలి నుండి, ఇతర జీవుల నుండి, మన నియంత్రణలో లేని ప్రకృతి శక్తుల నుండి.'),
                    ],
                    'approved' => true,
                ]],
                'minutes' => 2,
                'body' => [
                    $verse("ॐ सह नाववतु । सह नौ भुनक्तु ।\nसह वीर्यं करवावहै ।\nतेजस्वि नावधीतमस्तु मा विद्विषावहै ॥\nॐ शान्तिः शान्तिः शान्तिः ॥", 'sa-Deva', "oṃ saha nāv avatu | saha nau bhunaktu |\nsaha vīryaṃ karavāvahai |\ntejasvi nāv adhītam astu mā vidviṣāvahai ||\noṃ śāntiḥ śāntiḥ śāntiḥ ||", 'Om. May the Divine protect us both together; may it nourish us both together. May we work together with vigour. May our study be full of light. May we never turn against each other. Om, peace, peace, peace.'),
                    $h('Teacher and student'),
                    $p('“Us both” refers to the teacher and the student. The prayer asks not only for success in learning but for harmony between them — a reminder that learning is a shared undertaking.'),
                    $h('Why “peace” three times?'),
                    $p('A common explanation is that the threefold śānti asks for peace from three sources of disturbance: from within ourselves, from other beings, and from natural forces beyond our control.'),
                ],
            ],

            // Family observances
            [
                'category' => 'family-observances', 'slug' => 'varalakshmi-vratam-at-home', 'title' => 'Varalakshmi Vratam at home',
                'summary' => 'How families prepare for and perform the Shravana vratam to Goddess Lakshmi.',
                'tags' => ['varalakshmi-vratam', 'lakshmi', 'vratam', 'family'], 'tradition' => 'Telugu, Kannada and Tamil households',
                'references' => [['title' => 'Varalakshmi vratha katha (Skanda Purana tradition)', 'detail' => 'Public-domain text; many printed editions']],
                'te' => ['te' => [
                    'title' => 'ఇంట్లో వరలక్ష్మీ వ్రతం',
                    'summary' => 'శ్రావణ మాసంలో లక్ష్మీదేవికి చేసే వ్రతానికి కుటుంబాలు ఎలా సిద్ధమవుతాయి, ఎలా ఆచరిస్తాయి.',
                    'body' => [
                        $p('వరలక్ష్మీ వ్రతాన్ని శ్రావణ పౌర్ణమికి ముందు వచ్చే శుక్రవారం నాడు చేస్తారు. సంప్రదాయంగా కుటుంబ శ్రేయస్సు కోసం వివాహిత స్త్రీలు దీనిని ఆచరిస్తారు, అయితే ఆచారాలు వేర్వేరుగా ఉంటాయి, చాలా ఇళ్లలో అందరూ పాల్గొంటారు.'),
                        $h('సన్నాహాలు'),
                        $list(['ఇంటిని శుభ్రం చేసి, ద్వారం వద్ద మరియు పూజా స్థలంలో ముగ్గులు వేయండి', 'నీరు లేదా బియ్యంతో నింపిన కలశాన్ని మామిడాకులు, కొబ్బరికాయతో సిద్ధం చేయండి', 'కొబ్బరికాయను లేదా అమ్మవారి ముఖాన్ని పసుపు, కుంకుమ, ఆభరణాలు మరియు చీరతో అలంకరించండి', 'తోరం సిద్ధం చేయండి — తొమ్మిది ముడులు, పూలతో కూడిన పసుపు దారం']),
                        $h('వ్రతం'),
                        $list(['గణపతి పూజ మరియు సంకల్పం', 'కలశంలోకి అమ్మవారి ఆవాహన', 'పూలు, కుంకుమతో అష్టోత్తర (108 నామాలు) అర్చన', 'వ్రత కథ పఠనం', 'కుడి మణికట్టుకు తోరం కట్టుకోవడం', 'నైవేద్యం, హారతి మరియు ఆహ్వానించిన స్త్రీలకు తాంబూలం'], true),
                        $h('ఈ సంవత్సరం చేయలేకపోతే'),
                        $p('అమ్మవారు వైభవం కంటే భక్తికే విలువ ఇస్తారని కుటుంబాలు తరచుగా చెబుతాయి. నిష్కపటమైన ప్రార్థనతో చేసే సరళమైన పూజ వ్రత స్ఫూర్తికి తగినదే.'),
                    ],
                    'approved' => true,
                ]],
                'minutes' => 4,
                'body' => [
                    $p('Varalakshmi Vratam is performed on the Friday before the full moon of Shravana. It is traditionally kept by married women for the well-being of the family, though customs vary and many households involve everyone.'),
                    $h('Preparing'),
                    $list(['Clean the home and draw rangoli at the entrance and puja space', 'Prepare a kalasham filled with water or rice, topped with mango leaves and a coconut', 'Decorate the coconut or a face of the Goddess with turmeric, kumkum, jewellery and a sari', 'Prepare the toram — a yellow thread with nine knots and flowers']),
                    $h('The vratam'),
                    $list(['Ganapati puja and sankalpam', 'Invocation of the Goddess into the kalasham', 'Ashtottara (108 names) archana with flowers and kumkum', 'Reading the vratha katha', 'Tying the toram on the right wrist', 'Naivedyam, aarti and tambulam for invited women'], true),
                    $h('If you cannot perform it this year'),
                    $p('Families often say that the Goddess values devotion over grandeur. A simple puja with sincere prayer is in keeping with the spirit of the vratam.'),
                ],
            ],
            [
                'category' => 'family-observances', 'slug' => 'karthika-masam-practices', 'title' => 'Karthika masam practices',
                'summary' => 'Lamps, early baths and Monday fasts — the month many Telugu families hold most sacred.',
                'tags' => ['karthika-somavaram', 'karthika-purnima', 'shiva', 'family'], 'tradition' => 'Telugu households (Shaiva and Vaishnava)',
                'references' => [['title' => 'Kartika Mahatmyam (Skanda and Padma Purana traditions)', 'detail' => 'Public-domain texts']],
                'te' => ['te' => [
                    'title' => 'కార్తీక మాస ఆచారాలు',
                    'summary' => 'దీపాలు, తెల్లవారుజాము స్నానాలు, సోమవారం ఉపవాసాలు — చాలా తెలుగు కుటుంబాలు అత్యంత పవిత్రంగా భావించే మాసం.',
                    'body' => [
                        $p('అక్టోబర్–నవంబర్‌లో వచ్చే కార్తీక చాంద్రమాసం శివ భక్తులకు, విష్ణు భక్తులకు ఇద్దరికీ ప్రియమైనది. దీని ఆచారాలు సరళమైనవి, ఎవరైనా పాటించవచ్చు.'),
                        $h('సాధారణ ఆచారాలు'),
                        $list(['తెల్లవారుజామున, సంధ్యా సమయంలో దీపం వెలిగించడం — ముఖ్యంగా తులసి కోట వద్ద మరియు గడప వద్ద', 'తెల్లవారుజామున స్నానం, వీలైతే నదిలో', 'సోమవారాల్లో ఉపవాసం (కార్తీక సోమవారం) మరియు శివాలయ దర్శనం', 'రోజుకు ఒక అధ్యాయం చొప్పున కార్తీక పురాణం పఠనం', 'వన భోజనం — ఉసిరి వంటి చెట్ల కింద అందరూ కలిసి చేసే భోజనం']),
                        $h('కార్తీక పౌర్ణమి'),
                        $p('పౌర్ణమి ఈ మాసంలో అత్యంత ముఖ్యమైన రోజు. దేవాలయాల్లో వందలాది దీపాలు వెలిగిస్తారు, చాలా కుటుంబాలు సత్యనారాయణ వ్రతం చేస్తాయి.'),
                        $note('ఉపవాసం వ్యక్తిగత నియమం. ఆరోగ్య సమస్యలు ఉన్నవారు వైద్య సలహాను పాటించాలి; సంప్రదాయాలు కూడా సరళమైన ఆచరణను అనుమతిస్తాయి.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('The lunar month of Kartika, falling in October–November, is dear to devotees of both Shiva and Vishnu. Its practices are simple and can be kept by anyone.'),
                    $h('Common practices'),
                    $list(['Lighting a lamp at dawn and dusk, especially at the tulasi plant and the threshold', 'Early-morning baths, in a river where possible', 'Fasting on Mondays (Karthika Somavaram) and visiting a Shiva temple', 'Reading the Kartika Purana a chapter a day', 'Vana bhojanam — a shared meal under trees such as amla']),
                    $h('Karthika Purnima'),
                    $p('The full moon is the high point of the month. Temples light hundreds of lamps and many families perform the Satyanarayana vratam.'),
                    $note('Fasting is a personal discipline. People with health conditions should follow medical advice; traditions themselves allow simpler observance.'),
                ],
            ],
            [
                'category' => 'family-observances', 'slug' => 'namakaranam-naming-ceremony', 'title' => 'Namakaranam: the naming ceremony',
                'summary' => 'One of the sixteen samskaras — when and how a newborn is formally named.',
                'tags' => ['namakaranam', 'samskara', 'family', 'pooja'],
                'references' => [['title' => 'Grihya Sutras (Ashvalayana, Apastamba)', 'detail' => 'Public-domain Sanskrit texts']],
                'te' => ['te' => [
                    'title' => 'నామకరణం: పేరు పెట్టే వేడుక',
                    'summary' => 'షోడశ సంస్కారాలలో ఒకటి — నవజాత శిశువుకు ఎప్పుడు, ఎలా అధికారికంగా పేరు పెడతారు.',
                    'body' => [
                        $p('నామకరణం అనేది బిడ్డకు పేరు పెట్టే సంస్కారం. సంప్రదాయంగా దీన్ని జన్మించిన పదకొండవ లేదా పన్నెండవ రోజున చేస్తారు, అయితే చాలా కుటుంబాలు బంధువులకు అనుకూలమైన తర్వాతి తేదీని ఎంచుకుంటాయి.'),
                        $h('ఏమి జరుగుతుంది'),
                        $list(['గణపతి పూజ మరియు పుణ్యాహవాచనం (శుద్ధి)', 'తండ్రి లేదా ఒక పెద్దవారు ఎంచుకున్న పేరును బిడ్డ కుడి చెవిలో మెల్లగా చెబుతారు', 'బియ్యం పోసిన పళ్ళెంలో పేరు రాస్తారు', 'పెద్దల ఆశీర్వాదాలు మరియు అందరూ కలిసి భోజనం'], true),
                        $h('పేరు ఎంచుకోవడం'),
                        $p('కొన్ని కుటుంబాలు బిడ్డ జన్మ నక్షత్రానికి సంబంధించిన అక్షరంతో మొదలయ్యే పేరును ఎంచుకుంటాయి; మరికొన్ని దేవత, పూర్వీకులు లేదా అర్థవంతమైన గుణం పేరు మీద పేరు పెడతాయి. ఇవన్నీ సంప్రదాయసిద్ధమైనవే.'),
                        $note('Temple Astro పేర్లను రూపొందించదు, జన్మ నక్షత్రాలను స్వయంచాలకంగా లెక్కించదు. మీ కుటుంబం నక్షత్ర అక్షర ఆచారాన్ని పాటిస్తే, పురోహితులు లేదా జ్యోతిష్కులు సలహా ఇవ్వగలరు.'),
                    ],
                    'approved' => true,
                ]],
                'body' => [
                    $p('Namakaranam is the samskara (rite of passage) in which a child is given a name. It is traditionally performed on the eleventh or twelfth day after birth, though many families choose a later date convenient for relatives.'),
                    $h('What happens'),
                    $list(['Ganapati puja and punyahavachanam (purification)', 'The father or an elder whispers the chosen name into the baby’s right ear', 'The name is written on a plate of rice', 'Blessings from elders and a shared meal'], true),
                    $h('Choosing a name'),
                    $p('Some families choose a name that begins with a syllable linked to the baby’s birth nakshatra; others name the child after a deity, an ancestor or a meaningful quality. All of these are traditional.'),
                    $note('Temple Astro does not generate names or compute birth stars automatically. A purohit or astrologer can advise if your family follows the nakshatra syllable custom.'),
                ],
            ],
        ];
    }
}
