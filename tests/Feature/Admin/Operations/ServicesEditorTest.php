<?php

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\City;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

/**
 * Editor payload for an existing service, with overrides.
 *
 * @return array<string, mixed>
 */
function seServicePayload(Service $service, array $overrides = []): array
{
    return [
        'domain' => $service->domain->value,
        'service_category_id' => $service->service_category_id,
        'title' => $service->title,
        'slug' => $service->slug,
        'summary' => $service->summary,
        'description' => $service->description,
        'preparation' => ['Fast from morning'],
        'delivery_modes' => $service->delivery_modes,
        'languages' => $service->languages ?? [],
        'duration_minutes' => $service->duration_minutes,
        'capacity' => $service->capacity,
        'lead_time_hours' => $service->lead_time_hours,
        'pricing_type' => $service->pricing_type->value,
        'price_rupees' => $service->price_minor / 100,
        'assignment_model' => $service->assignment_model,
        'policy_version_id' => $service->policy_version_id,
        ...$overrides,
    ];
}

test('fees, tax, intake questions, eligibility and Telugu content are saved', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create(['preparation' => ['Fast from morning']]);

    $this->actingAs($admin)->put("/admin/services/{$service->id}", seServicePayload($service, [
        'platform_fee_rupees' => '99',
        'materials_fee_rupees' => '450.50',
        'tax_percent' => '18',
        'intake_questions' => [
            ['key' => '', 'label' => 'Occasion for the pooja', 'label_te' => 'పూజ సందర్భం', 'type' => 'select', 'options' => ['Griha pravesam', 'Birthday', ''], 'required' => true, 'help' => 'So the priest prepares the right sankalpam.'],
            ['key' => 'samagri_at_home', 'label' => 'Do you have samagri at home?', 'type' => 'yes_no', 'required' => false],
            ['key' => '', 'label' => '', 'type' => 'text'],
        ],
        'eligibility' => ['min_participants' => 1, 'max_participants' => 4, 'adults_only' => false, 'notes' => 'Family members only.'],
        'translation_te' => ['title' => 'సత్యనారాయణ పూజ', 'summary' => 'ఇంటి వద్ద పూజ', 'description' => '', 'preparation' => ['ఉదయం ఉపవాసం', '']],
    ]))->assertSessionHasNoErrors();

    $service->refresh();

    expect($service->platform_fee_minor)->toBe(9900)
        ->and($service->materials_fee_minor)->toBe(45050)
        ->and((float) $service->tax_percent)->toBe(18.0)
        ->and($service->intake_questions)->toHaveCount(2)
        ->and($service->intake_questions[0])->toMatchArray(['key' => 'occasion_for_the_pooja', 'type' => 'select', 'options' => ['Griha pravesam', 'Birthday'], 'required' => true, 'label_te' => 'పూజ సందర్భం'])
        ->and($service->intake_questions[1])->toMatchArray(['key' => 'samagri_at_home', 'type' => 'yes_no', 'options' => [], 'required' => false])
        ->and($service->eligibility)->toBe(['min_participants' => 1, 'max_participants' => 4, 'adults_only' => false, 'notes' => 'Family members only.'])
        ->and($service->translations['te'])->toBe(['title' => 'సత్యనారాయణ పూజ', 'summary' => 'ఇంటి వద్ద పూజ', 'preparation' => ['ఉదయం ఉపవాసం'], 'approved' => true])
        ->and($service->translated('title', 'te'))->toBe('సత్యనారాయణ పూజ')
        ->and($service->current_version)->toBe(2)
        ->and(AuditEvent::where('action', 'service.translation_saved')->exists())->toBeTrue();

    $this->actingAs($admin)
        ->get("/admin/services/{$service->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('service.platform_fee_rupees', 99)
            ->where('service.materials_fee_rupees', 450.5)
            ->where('service.tax_percent', 18)
            ->where('service.intake_questions.0.key', 'occasion_for_the_pooja')
            ->where('service.eligibility.max_participants', 4)
            ->where('service.translation_te.title', 'సత్యనారాయణ పూజ')
            ->where('service.translation_te.preparation', ['ఉదయం ఉపవాసం']));
});

test('invalid intake questions, eligibility and tax are rejected', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create();

    $this->actingAs($admin)->put("/admin/services/{$service->id}", seServicePayload($service, [
        'tax_percent' => '75',
        'intake_questions' => [
            ['key' => 'occasion', 'label' => 'Occasion', 'type' => 'select', 'options' => ['Only one'], 'required' => true],
            ['key' => 'occasion', 'label' => 'Again', 'type' => 'text'],
            ['key' => 'x', 'label' => 'Bad type', 'type' => 'file'],
        ],
        'eligibility' => ['min_participants' => 5, 'max_participants' => 2],
    ]))->assertSessionHasErrors([
        'tax_percent',
        'intake_questions.0.options',
        'intake_questions.0.key',
        'intake_questions.2.type',
        'eligibility.max_participants',
    ]);

    expect($service->refresh()->intake_questions)->toBeNull();
});

test('changing a fee or the tax rate creates a new pricing version', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $service = Service::factory()->create();

    $this->actingAs($admin)->put("/admin/services/{$service->id}", seServicePayload($service));
    $version = $service->refresh()->current_version;

    $this->actingAs($admin)->put("/admin/services/{$service->id}", seServicePayload($service, ['eligibility' => ['notes' => 'Bring a photo of the deity.']]));
    expect($service->refresh()->current_version)->toBe($version);

    $this->actingAs($admin)->put("/admin/services/{$service->id}", seServicePayload($service, ['eligibility' => ['notes' => 'Bring a photo of the deity.'], 'tax_percent' => '5']));
    expect($service->refresh()->current_version)->toBe($version + 1)
        ->and($service->versions()->latest('version')->first()->snapshot['tax_percent'])->toBe('5.00');
});

test('the catalog filters by category and city', function () {
    $admin = User::factory()->staff(Role::Admin)->create();
    $homam = ServiceCategory::factory()->create(['name' => 'Homams']);
    $hyderabad = City::factory()->create(['name' => 'Hyderabad']);
    $vizag = City::factory()->create(['name' => 'Visakhapatnam']);

    $match = Service::factory()->create(['service_category_id' => $homam->id, 'service_city_ids' => [$hyderabad->id]]);
    Service::factory()->create(['service_city_ids' => [$hyderabad->id]]);
    Service::factory()->create(['service_category_id' => $homam->id, 'service_city_ids' => [$vizag->id]]);

    $this->actingAs($admin)
        ->get("/admin/services?category={$homam->id}&city={$hyderabad->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.category', (string) $homam->id)
            ->where('filters.city', (string) $hyderabad->id)
            ->has('services.data', 1)
            ->where('services.data.0.id', $match->id)
            ->where('categories', fn ($options) => collect($options)->pluck('value')->contains((string) $homam->id))
            ->where('cities', fn ($options) => collect($options)->pluck('label')->contains('Hyderabad')));
});
