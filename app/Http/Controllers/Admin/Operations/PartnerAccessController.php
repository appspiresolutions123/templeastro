<?php

namespace App\Http\Controllers\Admin\Operations;

use App\Enums\ProviderType;
use App\Http\Controllers\Admin\Operations\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Operations\Partners\CreatePartnerLoginRequest;
use App\Http\Requests\Admin\Operations\Partners\StorePartnerRequest;
use App\Models\Provider;
use App\Models\User;
use App\Services\Partners\PartnerAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Partner portal logins issued by admins (permission partners.manage). Temporary passwords are
 * flashed once as `partnerCredentials` and never stored in plain text.
 */
class PartnerAccessController extends Controller
{
    use FlashesToasts;

    public function __construct(private PartnerAccounts $accounts) {}

    /**
     * "Add partner": provider draft for a position plus an optional login.
     */
    public function storePartner(StorePartnerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        [$provider, $credentials] = DB::transaction(function () use ($data, $request): array {
            $provider = $this->accounts->createProviderDraft(ProviderType::from($data['type']), $data['name'], $data['city_id'] ?? null, $request->user());
            $credentials = ($data['create_login'] ?? false)
                ? $this->accounts->createLogin($provider, $data['login_name'], $data['login_email'], $request->user())
                : null;

            return [$provider, $credentials];
        });

        if ($credentials !== null) {
            $this->flashCredentials($credentials['user'], $credentials['password']);
        }

        $this->toast('Partner draft created. Complete the profile, evidence and consent, then submit it for verification.');

        return to_route('admin.providers.show', $provider);
    }

    /**
     * Create a new login for the provider.
     */
    public function store(CreatePartnerLoginRequest $request, Provider $provider): RedirectResponse
    {
        $result = $this->accounts->createLogin($provider, $request->validated('name'), $request->validated('email'), $request->user());
        $this->flashCredentials($result['user'], $result['password']);

        return $this->backWithToast('Partner login created. Share the temporary password securely.');
    }

    /**
     * Link an existing devotee account as the provider's login.
     */
    public function link(Request $request, Provider $provider): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:160'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $user = $this->accounts->linkExisting($provider, $data['email'], $request->user(), $data['reason']);

        return $this->backWithToast("{$user->name}'s account can now sign in to the partner portal.");
    }

    /**
     * Turn portal access back on.
     */
    public function enable(Request $request, Provider $provider): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']])['reason'];
        $this->accounts->setPortalAccess($provider, true, $request->user(), $reason);

        return $this->backWithToast('Partner portal access enabled.');
    }

    /**
     * Turn portal access off and sign the partner out everywhere.
     */
    public function disable(Request $request, Provider $provider): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']])['reason'];
        $ended = $this->accounts->setPortalAccess($provider, false, $request->user(), $reason);

        return $this->backWithToast('Partner portal access disabled'.($ended ? " and {$ended} session(s) ended." : '.'));
    }

    /**
     * Issue a new temporary password.
     */
    public function regenerate(Request $request, Provider $provider): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']])['reason'];
        $password = $this->accounts->regeneratePassword($provider, $request->user(), $reason);
        $this->flashCredentials($provider->user, $password);

        return $this->backWithToast('New temporary password issued. The partner has been signed out.');
    }

    /**
     * Flash the one-time credentials for the dialog on the provider page.
     */
    private function flashCredentials(User $user, string $password): void
    {
        Inertia::flash('partnerCredentials', [
            'name' => $user->name,
            'email' => $user->email,
            'password' => $password,
            'login_url' => route('login'),
        ]);
    }
}
