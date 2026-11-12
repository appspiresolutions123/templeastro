<?php

namespace Database\Seeders;

use App\Enums\BirthTimeCertainty;
use App\Enums\BookingStatus;
use App\Enums\FamilyDateKind;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\Booking;
use App\Models\Consent;
use App\Models\Festival;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use App\Services\Ecosystem\FamilyHub;
use App\Services\Reviews\ReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Ecosystem demo data: curated cross-links between seeded temples, festivals, services and
 * articles; a family hub (members, family dates, saved items) for devotee@templeastro.test; and
 * verified reviews (approved and pending) on completed demo bookings.
 *
 * Bookings are completed through the same domain services as DemoBookingSeeder, and reviews go
 * through ReviewService (owner submits, a different staff moderator approves).
 */
class EcosystemSeeder extends DemoBookingSeeder
{
    /**
     * Submission key prefix offset so demo keys never collide with DemoBookingSeeder.
     */
    private const SEQUENCE_START = 900;

    /**
     * Curated links by slug: [model, slug, column, target model, target slugs].
     *
     * @var list<array{0: class-string<Model>, 1: string, 2: string, 3: class-string<Model>, 4: list<string>}>
     */
    private const LINKS = [
        // Temples → festivals celebrated there, poojas, reading.
        [Temple::class, 'karmanghat-hanuman-temple', 'related_festival_ids', Festival::class, ['hanuman-jayanti']],
        [Temple::class, 'karmanghat-hanuman-temple', 'related_article_ids', Article::class, ['hanuman-devotion-and-strength']],
        [Temple::class, 'sri-ujjaini-mahakali-temple', 'related_festival_ids', Festival::class, ['bonalu']],
        [Temple::class, 'peddamma-thalli-temple', 'related_festival_ids', Festival::class, ['bonalu', 'bathukamma']],
        [Temple::class, 'sri-kanaka-durga-temple', 'related_festival_ids', Festival::class, ['vijayadashami']],
        [Temple::class, 'chilkur-balaji-temple', 'related_festival_ids', Festival::class, ['vaikuntha-ekadashi']],
        [Temple::class, 'chilkur-balaji-temple', 'related_service_ids', Service::class, ['satyanarayana-vratham']],
        [Temple::class, 'birla-mandir', 'related_festival_ids', Festival::class, ['vaikuntha-ekadashi', 'krishna-janmashtami']],
        [Temple::class, 'sri-venkateswara-swamy-temple-tirumala', 'related_festival_ids', Festival::class, ['vaikuntha-ekadashi', 'ratha-saptami']],
        [Temple::class, 'sri-kapileswara-swamy-temple', 'related_festival_ids', Festival::class, ['maha-shivaratri', 'karthika-somavaram']],
        [Temple::class, 'thousand-pillar-temple', 'related_festival_ids', Festival::class, ['maha-shivaratri', 'karthika-purnima']],
        [Temple::class, 'sri-bhramaramba-mallikarjuna-swamy-temple', 'related_festival_ids', Festival::class, ['maha-shivaratri', 'karthika-somavaram', 'karthika-purnima']],
        [Temple::class, 'sri-bhramaramba-mallikarjuna-swamy-temple', 'related_service_ids', Service::class, ['rudrabhishekam']],
        [Temple::class, 'sri-bhramaramba-mallikarjuna-swamy-temple', 'related_article_ids', Article::class, ['karthika-masam-practices']],
        [Temple::class, 'dodda-ganapathi-temple', 'related_festival_ids', Festival::class, ['vinayaka-chavithi']],
        [Temple::class, 'sri-sampath-vinayagar-temple', 'related_festival_ids', Festival::class, ['vinayaka-chavithi']],
        [Temple::class, 'sri-sampath-vinayagar-temple', 'related_service_ids', Service::class, ['ganapathi-homam']],
        [Temple::class, 'sri-kanaka-mahalakshmi-temple', 'related_festival_ids', Festival::class, ['varalakshmi-vratam', 'deepavali']],
        [Temple::class, 'sri-kanaka-mahalakshmi-temple', 'related_service_ids', Service::class, ['lakshmi-kubera-puja-online']],
        [Temple::class, 'sri-padmavathi-ammavari-temple-tiruchanur', 'related_festival_ids', Festival::class, ['varalakshmi-vratam']],
        [Temple::class, 'sri-sita-ramachandra-swamy-temple-bhadrachalam', 'related_festival_ids', Festival::class, ['sri-rama-navami']],

        // Festivals → recommended poojas/services and reading.
        [Festival::class, 'vinayaka-chavithi', 'related_service_ids', Service::class, ['ganapathi-homam']],
        [Festival::class, 'vinayaka-chavithi', 'related_article_ids', Article::class, ['ganesha-remover-of-obstacles', 'shuklambaradharam-ganesha-sloka']],
        [Festival::class, 'varalakshmi-vratam', 'related_service_ids', Service::class, ['lakshmi-kubera-puja-online']],
        [Festival::class, 'varalakshmi-vratam', 'related_article_ids', Article::class, ['varalakshmi-vratam-at-home', 'lakshmi-goddess-of-abundance']],
        [Festival::class, 'deepavali', 'related_service_ids', Service::class, ['lakshmi-kubera-puja-online']],
        [Festival::class, 'maha-shivaratri', 'related_service_ids', Service::class, ['rudrabhishekam']],
        [Festival::class, 'karthika-somavaram', 'related_service_ids', Service::class, ['rudrabhishekam']],
        [Festival::class, 'karthika-purnima', 'related_service_ids', Service::class, ['satyanarayana-vratham', 'rudrabhishekam']],
        [Festival::class, 'karthika-purnima', 'related_article_ids', Article::class, ['karthika-masam-practices', 'what-happens-in-a-satyanarayana-puja']],
        [Festival::class, 'vaikuntha-ekadashi', 'related_service_ids', Service::class, ['satyanarayana-vratham']],
        [Festival::class, 'ugadi', 'related_service_ids', Service::class, ['navagraha-shanti', 'birth-chart-consultation', 'muhurtham-consultation']],
        [Festival::class, 'makara-sankranti', 'related_service_ids', Service::class, ['navagraha-shanti']],
        [Festival::class, 'hanuman-jayanti', 'related_article_ids', Article::class, ['hanuman-devotion-and-strength']],

        // Articles → services they explain.
        [Article::class, 'what-happens-in-a-satyanarayana-puja', 'related_service_ids', Service::class, ['satyanarayana-vratham']],
        [Article::class, 'homam-the-sacred-fire-ritual', 'related_service_ids', Service::class, ['ganapathi-homam', 'navagraha-shanti']],
        [Article::class, 'namakaranam-naming-ceremony', 'related_service_ids', Service::class, ['namakaranam', 'annaprasana']],
        [Article::class, 'understanding-sankalpam', 'related_service_ids', Service::class, ['satyanarayana-vratham', 'gruhapravesam']],
        [Article::class, 'karthika-masam-practices', 'related_service_ids', Service::class, ['rudrabhishekam']],

        // Services → festivals, temples and articles.
        [Service::class, 'gruhapravesam', 'related_article_ids', Article::class, ['understanding-sankalpam']],
        [Service::class, 'muhurtham-consultation', 'related_article_ids', Article::class, ['understanding-sankalpam']],
        [Service::class, 'vahana-puja', 'related_festival_ids', Festival::class, ['vijayadashami']],
    ];

    /**
     * Telugu wording for reviews written by the Telugu-speaking demo devotees, keyed by the earlier
     * English title (existing demo databases are updated in place).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const TELUGU_REVIEWS = [
        'Calm, unhurried and clear' => ['ప్రశాంతంగా, తొందర లేకుండా, స్పష్టంగా', 'పంతులుగారు వ్రతంలోని ప్రతి దశను తెలుగులో, ఇంగ్లీషులో వివరించారు; మా తల్లిదండ్రులు ఆన్‌లైన్‌లో చేరే వరకు ఓపికగా ఆగారు. కథ చాలా బాగుంది.'],
        'Practical and honest' => ['ఆచరణాత్మకంగా, నిజాయితీగా', 'జ్యోతిష్కులు ఓపికగా, భయపెట్టకుండా జాతకాన్ని వివరించి ఆచరణాత్మక సూచనలు ఇచ్చారు. సమయానికి ప్రారంభించి సమయానికి ముగించారు.'],
        'A wonderful start to our new office' => ['మా కొత్త కార్యాలయానికి చక్కని ప్రారంభం', 'హోమం ఎంతో శ్రద్ధగా జరిగింది; పురోహితులు సంకల్పాన్ని మా బృందం అందరికీ వివరించారు.'],
    ];

    /**
     * Seed cross-links, the demo family hub and demo reviews.
     */
    public function run(): void
    {
        $this->curateLinks();

        $devotee = User::where('email', 'devotee@templeastro.test')->first();

        if ($devotee) {
            $this->family($devotee);
            $this->savedItems($devotee);
        }

        $this->reviews();
        $this->teluguReviews();
    }

    /**
     * Reviews by the Telugu-speaking demo devotees read in Telugu (they are shown as written).
     */
    private function teluguReviews(): void
    {
        foreach (self::TELUGU_REVIEWS as $english => [$title, $body]) {
            Review::query()->where('title', $english)->update(['title' => $title, 'body' => $body]);
        }
    }

    /**
     * Apply curated cross-links (merged with any existing ids).
     */
    private function curateLinks(): void
    {
        foreach (self::LINKS as [$model, $slug, $column, $target, $targetSlugs]) {
            $record = $model::query()->where('slug', $slug)->first();

            if ($record === null) {
                continue;
            }

            $ids = $target::query()->whereIn('slug', $targetSlugs)->get(['id', 'slug'])
                ->sortBy(fn (Model $row) => array_search($row->getAttribute('slug'), $targetSlugs, true))
                ->map(fn (Model $row) => (int) $row->getKey())->values()->all();

            if ($ids === []) {
                continue;
            }

            $record->forceFill([$column => array_values(array_unique([...($record->getAttribute($column) ?? []), ...$ids]))])->saveQuietly();
        }
    }

    /**
     * Family members, family dates relative to today so the hub timeline always has entries.
     */
    private function family(User $devotee): void
    {
        $today = CarbonImmutable::now(FamilyHub::TIMEZONE)->startOfDay();
        $soon = $today->addDays(5);

        $members = [
            ['Ananya Sharma', 'Self', '1991-03-14', '06:40', BirthTimeCertainty::Known, 'Hyderabad', 'Kashyapa', 'Rohini', 'Vrishabha'],
            ['Karthik Sharma', 'Spouse', '1988-'.$soon->format('m-d'), '21:15', BirthTimeCertainty::Approximate, 'Vijayawada', 'Kashyapa', 'Hasta', 'Kanya'],
            ['Saraswathi Iyer', 'Parent', '1962-08-22', null, BirthTimeCertainty::Unknown, 'Chennai', 'Bharadwaja', 'Shravana', 'Makara'],
        ];

        $saved = [];

        foreach ($members as [$name, $relation, $birthDate, $birthTime, $certainty, $place, $gotra, $nakshatra, $rashi]) {
            $participant = $devotee->savedParticipants()->get()->firstWhere('display_name', $name)
                ?? $devotee->savedParticipants()->make(['display_name' => $name]);

            $participant->fill([
                'relation' => $relation,
                'birth_date' => $birthDate,
                'birth_time' => $birthTime,
                'birth_time_certainty' => $certainty,
                'birth_place' => $place,
                'gotra' => $gotra,
                'nakshatra' => $nakshatra,
                'rashi' => $rashi,
                'permission_confirmed_at' => now(),
            ])->save();

            if ($participant->wasRecentlyCreated) {
                Consent::record($devotee, 'participant_profile', null, $participant);
            }

            $saved[$relation] = $participant;
        }

        // Labels are encrypted at rest, so existing rows are matched after decryption.
        $teluguLabels = [
            'Our wedding anniversary' => ['మా పెళ్లి రోజు', null],
            'Thatha’s shraddham' => ['తాతయ్య ఆబ్దికం', null],
            'Meghana’s birthday' => ['మేఘన పుట్టినరోజు', null],
            'Amma’s birthday' => ['అమ్మ పుట్టినరోజు', 'చాంద్రమానం ప్రకారం శ్రావణ పౌర్ణమి'],
        ];

        if ($devotee->familyDates()->exists()) {
            foreach ($devotee->familyDates()->get() as $date) {
                if (isset($teluguLabels[$date->label])) {
                    [$label, $note] = $teluguLabels[$date->label];
                    $date->forceFill(array_filter(['label' => $label, 'tithi_note' => $note]))->save();
                }
            }

            return;
        }

        $anniversary = $today->addDays(12);
        $daughter = $today->addDays(41);

        $devotee->familyDates()->createMany([
            ['kind' => FamilyDateKind::WeddingAnniversary, 'label' => 'మా పెళ్లి రోజు', 'participant_id' => $saved['Spouse']->id ?? null, 'month' => $anniversary->month, 'day' => $anniversary->day, 'year' => 2016, 'tithi_note' => null],
            ['kind' => FamilyDateKind::DeathAnniversary, 'label' => 'తాతయ్య ఆబ్దికం', 'participant_id' => null, 'month' => null, 'day' => null, 'year' => 2019, 'tithi_note' => null, 'lunar_masa' => 8, 'lunar_paksha' => 'krishna', 'lunar_tithi' => 10],
            ['kind' => FamilyDateKind::Birthday, 'label' => 'మేఘన పుట్టినరోజు', 'participant_id' => null, 'month' => $daughter->month, 'day' => $daughter->day, 'year' => null, 'tithi_note' => null],
            ['kind' => FamilyDateKind::Birthday, 'label' => 'అమ్మ పుట్టినరోజు', 'participant_id' => $saved['Parent']->id ?? null, 'month' => 8, 'day' => 22, 'year' => 1962, 'tithi_note' => 'చాంద్రమానం ప్రకారం శ్రావణ పౌర్ణమి'],
        ]);
    }

    /**
     * A few saved temples, providers, services, articles and a festival.
     */
    private function savedItems(User $devotee): void
    {
        $items = [
            ['temple', Temple::query()->published()->whereIn('slug', ['karmanghat-hanuman-temple', 'chilkur-balaji-temple', 'sri-kanaka-durga-temple'])->pluck('id')],
            ['provider', Provider::query()->bookable()->whereIn('slug', ['venkata-ramana-sarma', 'sarada-devi-jyotishi', 'anirudh-vastu'])->pluck('id')],
            ['service', Service::query()->published()->whereIn('slug', ['satyanarayana-vratham', 'muhurtham-consultation'])->pluck('id')],
            ['article', Article::query()->published()->whereIn('slug', ['what-happens-in-a-satyanarayana-puja', 'karthika-masam-practices'])->pluck('id')],
            ['festival', Festival::query()->where('status', 'published')->whereIn('slug', ['karthika-purnima'])->pluck('id')],
        ];

        foreach ($items as [$type, $ids]) {
            foreach ($ids as $id) {
                $devotee->savedItems()->firstOrCreate(['type' => $type, 'item_id' => (int) $id]);
            }
        }
    }

    /**
     * Complete a few more demo bookings and add verified reviews: approved ones show on provider
     * and service pages, pending ones fill the moderation queue.
     */
    private function reviews(): void
    {
        $this->sequence = self::SEQUENCE_START;

        if (Booking::query()->where('submission_key', 'demo-'.(self::SEQUENCE_START + 1))->exists() || ! Booking::query()->where('submission_key', 'like', 'demo-%')->exists()) {
            return;
        }

        $this->operator = User::where('email', 'operator@templeastro.test')->firstOrFail();
        $this->operatorTwo = User::where('email', 'operator2@templeastro.test')->firstOrFail();
        $moderator = User::query()->where('is_staff', true)->orderBy('id')->get()
            ->first(fn (User $user) => $user->hasPermission(Permission::ModerateReviews));

        $ananya = User::where('email', 'devotee@templeastro.test')->firstOrFail();
        $srinivas = User::where('email', 'srinivas@templeastro.test')->firstOrFail();
        $meera = User::where('email', 'meera@templeastro.test')->firstOrFail();

        $plans = [
            [$ananya, 'satyanarayana-vratham', ['mode' => 'online'], ['occasion' => 'Griha shanti after moving in', 'gotra' => 'Kashyapa'], 12,
                [5, 'Calm, unhurried and clear', 'Panditji explained each step of the vratham in Telugu and English and waited while my parents joined online. The katha was beautiful.'], true],
            [$srinivas, 'birth-chart-consultation', ['mode' => 'phone', 'language' => 'Telugu'], $this->birthIntake('Guidance on a career change.'), 9,
                [5, 'Practical and honest', 'The astrologer was patient, explained the chart without fear-mongering and gave practical suggestions. Started and finished on time.'], true],
            [$meera, 'rudrabhishekam', [], ['occasion' => 'Karthika Somavaram', 'gotra' => 'Atreya'], 7,
                [4, 'Devotional abhishekam at home', 'Everything was arranged well and the priest arrived early. Prasadam instructions were clear. The samagri list could have come a day earlier.'], true],
            [$ananya, 'ganapathi-homam', [], ['occasion' => 'Starting a new venture', 'gotra' => 'Kashyapa'], 3,
                [5, 'A wonderful start to our new office', 'The homam was performed with great care and the priest explained the sankalpam to our whole team.'], false],
            [$srinivas, 'career-and-education-guidance', ['mode' => 'online', 'language' => 'English'], $this->birthIntake('Higher studies abroad or a job offer.'), 2,
                [4, 'Helpful session', 'Clear guidance on timing for applications. The video link worked well.'], false],
            [$meera, 'lakshmi-kubera-puja-online', ['mode' => 'online'], ['occasion' => 'Diwali at home', 'gotra' => 'Atreya'], 5, null, false],
        ];

        foreach ($plans as [$user, $slug, $overrides, $intake, $daysAgo, $review, $approve]) {
            try {
                $booking = $this->confirm($this->submit($user, $slug, $overrides, $intake));
                $this->workflow->transition($booking, BookingStatus::InProgress, $this->operator, 'The session has started.');
                $this->workflow->transition($booking, BookingStatus::Completed, $this->operator, 'Completed. Thank you for booking with Temple Astro.', ['completed_at' => now()]);
                $this->shiftIntoPast($booking, $daysAgo);
            } catch (Throwable $exception) {
                $this->command?->warn("Ecosystem demo booking for {$slug} skipped: {$exception->getMessage()}");

                continue;
            }

            if ($review === null) {
                continue;
            }

            [$rating, $title, $body] = $review;
            $created = app(ReviewService::class)->submit($user, $booking->refresh(), ['rating' => $rating, 'title' => $title, 'body' => $body]);

            if ($approve && $moderator) {
                app(ReviewService::class)->approve($created, $moderator, 'Meets every guideline.');
            }
        }

        $navagraha = Booking::query()->where('status', BookingStatus::Completed)->whereHas('service', fn ($q) => $q->where('slug', 'navagraha-shanti'))->first();

        if ($navagraha && ! Review::query()->where('booking_id', $navagraha->id)->exists()) {
            $created = app(ReviewService::class)->submit($navagraha->user, $navagraha, [
                'rating' => 5,
                'title' => 'Peaceful graha shanti before travel',
                'body' => 'The priest was punctual, explained the significance of each graha and gave us simple practices to continue at home.',
            ]);

            if ($moderator) {
                app(ReviewService::class)->approve($created, $moderator, 'Meets every guideline.');
            }
        }
    }
}
