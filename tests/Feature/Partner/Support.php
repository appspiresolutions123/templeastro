<?php

use App\Enums\ProviderType;
use App\Models\Provider;
use App\Models\User;

/*
 * Shared fixtures for partner portal tests (loaded with require_once by each test file).
 */

if (! function_exists('portalPartner')) {
    /**
     * An active partner account linked to a provider with portal access.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: User, 1: Provider}
     */
    function portalPartner(ProviderType $type = ProviderType::Priest, bool $enabled = true, array $attributes = []): array
    {
        $user = User::factory()->create();
        $provider = Provider::factory()->ofType($type)->create([
            'user_id' => $user->id,
            'portal_enabled' => $enabled,
            'timezone' => 'Asia/Kolkata',
            ...$attributes,
        ]);

        return [$user, $provider];
    }
}
