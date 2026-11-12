<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\PartnerSubmission;
use App\Models\Provider;
use App\Models\Service;
use App\Models\User;
use App\Services\Partners\PartnerSubmissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo partner portal logins, scoped contributor staff and one pending partner change of each
 * type for the approval queue. Password for all: "password" (local only). Safe to re-run.
 */
class PartnerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $partners = $this->partnerLogins();
        $this->contributors();
        $this->pendingChanges($partners);
    }

    /**
     * Portal logins for one provider of each position.
     *
     * @return array<string, array{0: User, 1: Provider}>
     */
    private function partnerLogins(): array
    {
        $rows = [
            'astrologer' => ['sarada-devi-jyotishi', 'astrologer@templeastro.test', 'Sarada Devi'],
            'pandit' => ['venkata-ramana-sarma', 'pandit@templeastro.test', 'Venkata Ramana Sarma'],
            'vastu' => ['anirudh-vastu', 'vastu@templeastro.test', 'Anirudh Varma'],
        ];

        $out = [];

        foreach ($rows as $key => [$slug, $email, $name]) {
            $provider = Provider::query()->where('slug', $slug)->first();

            if ($provider === null) {
                continue;
            }

            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make('password'),
                'preferred_locale' => 'en',
            ]);
            $user->forceFill(['is_staff' => false, 'status' => 'active', 'email_verified_at' => $user->email_verified_at ?? now()])->save();

            Provider::query()->where('user_id', $user->id)->whereKeyNot($provider->id)->update(['user_id' => null, 'portal_enabled' => false]);
            $provider->forceFill(['user_id' => $user->id, 'portal_enabled' => true])->save();

            $out[$key] = [$user, $provider];
        }

        return $out;
    }

    /**
     * Staff contributors limited to one content type each.
     */
    private function contributors(): void
    {
        $approver = User::query()->where('email', 'admin@templeastro.test')->first();
        $rows = [
            ['Meera Krishnan', 'temples@templeastro.test', Role::TempleContributor],
            ['Gopal Rao', 'festivals@templeastro.test', Role::FestivalContributor],
            ['Srinivasa Bhat', 'panchangam@templeastro.test', Role::PanchangamContributor],
            ['Anjali Sharma', 'library@templeastro.test', Role::LibraryContributor],
        ];

        foreach ($rows as [$name, $email, $role]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make('password'),
                'preferred_locale' => 'en',
            ]);
            $user->forceFill(['is_staff' => true, 'status' => 'active', 'email_verified_at' => $user->email_verified_at ?? now()])->save();

            $user->roleGrants()->firstOrCreate(['role' => $role], [
                'status' => 'active',
                'granted_by' => $approver?->id,
                'approved_by' => $approver?->id,
                'approved_at' => now(),
                'reason' => 'Demo contributor',
            ]);
        }
    }

    /**
     * One pending price, profile and new-service proposal. When one already exists its approved
     * Telugu is refreshed in place instead of adding a duplicate, so re-running stays idempotent.
     *
     * @param  array<string, array{0: User, 1: Provider}>  $partners
     */
    private function pendingChanges(array $partners): void
    {
        $submissions = app(PartnerSubmissions::class);
        $pending = fn (Provider $provider, string $type) => PartnerSubmission::query()->pending()
            ->where('provider_id', $provider->id)->where('subject_type', $type)->latest('id')->first();

        if (isset($partners['astrologer'])) {
            [$user, $provider] = $partners['astrologer'];
            $service = $provider->services()->orderBy('services.id')->first();

            if ($service && ! $pending($provider, PartnerSubmission::SUBJECT_PRICE)) {
                $current = (int) ($service->pivot->price_minor ?? $service->price_minor ?? 150000);
                $submissions->submit($provider, $user, PartnerSubmission::SUBJECT_PRICE, $service->id, 'update', [
                    'price_minor' => $current + 30000,
                ], 'Session now includes a written summary.');
            }
        }

        if (isset($partners['pandit'])) {
            [$user, $provider] = $partners['pandit'];
            $telugu = [
                'headline' => 'హోమాలు, వ్రతాలు, గృహప్రవేశం మరియు సంస్కారాలకు స్మార్త పురోహితులు',
                'approved' => true,
            ];
            $proposal = $pending($provider, PartnerSubmission::SUBJECT_PROFILE);

            if ($proposal) {
                $this->refreshTelugu($proposal, $telugu);
            } else {
                $submissions->submit($provider, $user, PartnerSubmission::SUBJECT_PROFILE, null, 'update', [
                    'headline' => 'Smarta purohit for homams, vratams, gruhapravesam and samskaras',
                    'languages' => ['Telugu', 'Sanskrit', 'English', 'Hindi'],
                    'experience_years' => 23,
                    'translations' => ['te' => $telugu],
                ], 'Added Hindi and samskaras.');
            }
        }

        if (isset($partners['vastu'])) {
            [$user, $provider] = $partners['vastu'];
            $telugu = [
                'title' => 'దుకాణం మరియు కార్యాలయ వాస్తు పరిశీలన',
                'summary' => 'చిన్న దుకాణం లేదా కార్యాలయాన్ని నేరుగా సందర్శించి చేసే పరిశీలన — నిర్మాణ మార్పులు అవసరం లేని ఆచరణాత్మక సూచనలతో.',
                'description' => 'అనిరుధ్ మీ ప్రాంగణాన్ని సందర్శించి ప్రవేశ ద్వారం, క్యాష్ కౌంటర్, సీటింగ్ మరియు నిల్వ స్థలాలను పరిశీలిస్తారు; మూడు రోజుల్లో లిఖిత సారాంశం పంపుతారు.',
                'steps' => ['ఫ్లోర్ ప్లాన్ పంపండి', 'స్థల పరిశీలన (సుమారు 90 నిమిషాలు)', '3 రోజుల్లో లిఖిత సారాంశం'],
                'inclusions' => ['హైదరాబాద్ పరిధిలో స్థల సందర్శన', 'లిఖిత సారాంశం'],
                'exclusions' => ['నిర్మాణ మార్పులు', 'నిర్మాణ పర్యవేక్షణ'],
                'approved' => true,
            ];
            $proposal = PartnerSubmission::query()->where('provider_id', $provider->id)
                ->where('subject_type', PartnerSubmission::SUBJECT_SERVICE)->where('action', 'create')->latest('id')->first();
            $category = Service::query()->where('domain', $provider->type->domain())->value('service_category_id');

            if ($proposal === null) {
                $submissions->submit($provider, $user, PartnerSubmission::SUBJECT_SERVICE, null, 'create', [
                    'title' => 'Shop and office Vastu walkthrough',
                    'summary' => 'An on-site review of a small shop or office with practical, non-structural suggestions.',
                    'description' => 'Anirudh visits the premises, reviews the entrance, cash counter, seating and storage, and shares a written summary within three days.',
                    'steps' => ['Share the floor plan', 'On-site walkthrough (about 90 minutes)', 'Written summary within 3 days'],
                    'inclusions' => ['On-site visit within Hyderabad', 'Written summary'],
                    'exclusions' => ['Structural changes', 'Construction supervision'],
                    'delivery_modes' => ['on_site'],
                    'languages' => ['Telugu', 'English', 'Hindi'],
                    'duration_minutes' => 90,
                    'lead_time_hours' => 48,
                    'pricing_type' => 'fixed',
                    'price_minor' => 450000,
                    'service_category_id' => $category,
                    'service_city_ids' => array_values(array_filter([$provider->city_id])),
                    'translations' => ['te' => $telugu],
                ], 'New on-site service for small businesses.');
            } elseif ($proposal->status === 'pending') {
                $this->refreshTelugu($proposal, $telugu);
            } elseif ($proposal->status === 'approved' && $proposal->subject_id !== null) {
                $service = Service::query()->find($proposal->subject_id);
                $service?->forceFill(['translations' => $this->mergeTelugu($service->translations, $telugu)])->save();
            }
        }
    }

    /**
     * Refresh the Telugu inside a still-pending proposal's payload.
     *
     * @param  array<string, mixed>  $telugu
     */
    private function refreshTelugu(PartnerSubmission $proposal, array $telugu): void
    {
        $data = $proposal->data ?? [];
        $data['translations'] = $this->mergeTelugu($data['translations'] ?? null, $telugu);
        $proposal->forceFill(['data' => $data])->save();
    }

    /**
     * Merge Telugu fields into a translations array, keeping any other stored keys.
     *
     * @param  array<string, mixed>|null  $translations
     * @param  array<string, mixed>  $telugu
     * @return array<string, mixed>
     */
    private function mergeTelugu(?array $translations, array $telugu): array
    {
        $translations ??= [];
        $translations['te'] = [...($translations['te'] ?? []), ...$telugu];

        return $translations;
    }
}
