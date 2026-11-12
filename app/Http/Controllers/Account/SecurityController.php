<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\LoginCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign-in and security: the devices where the devotee is signed in (database sessions) and
 * their recent email-code sign-ins, with sign-out for one device or every other device.
 */
class SecurityController extends Controller
{
    /**
     * Recent sign-ins listed.
     */
    private const RECENT_SIGN_INS = 8;

    /**
     * Show signed-in devices and recent sign-ins.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();
        $currentId = $request->session()->getId();
        $lifetime = (int) config('session.lifetime', 120);

        $sessions = $this->sessions($request)?->where('last_activity', '>=', now()->subMinutes($lifetime)->getTimestamp())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session) => [
                'id' => $session->id === $currentId ? 'current' : substr(hash('sha256', $session->id), 0, 16),
                'device' => self::device((string) $session->user_agent),
                'ip' => self::maskIp($session->ip_address),
                'last_active' => CarbonImmutable::createFromTimestamp((int) $session->last_activity)->toIso8601String(),
                'current' => $session->id === $currentId,
            ])
            ->sortByDesc('current')
            ->values();

        return Inertia::render('account/Security', [
            'sessionsAvailable' => $sessions !== null,
            'sessions' => $sessions ?? [],
            'signIns' => LoginCode::query()
                ->where('email', $user->email)
                ->whereNotNull('consumed_at')
                ->latest('consumed_at')
                ->limit(self::RECENT_SIGN_INS)
                ->get()
                ->map(fn (LoginCode $code) => [
                    'id' => $code->id,
                    'at' => $code->consumed_at?->toIso8601String(),
                    'ip' => self::maskIp($code->ip_address),
                ])->values(),
            'email' => $user->maskedEmail(),
            'lifetimeMinutes' => $lifetime,
        ]);
    }

    /**
     * Sign out one other device. The id is the short hash shown on the page, never the session id.
     */
    public function destroy(Request $request, string $locale, string $session): RedirectResponse
    {
        $currentId = $request->session()->getId();
        $match = $this->sessions($request)?->get(['id'])
            ->first(fn (object $row) => $row->id !== $currentId && hash_equals(substr(hash('sha256', $row->id), 0, 16), $session));

        abort_if($match === null, 404);

        DB::table(config('session.table', 'sessions'))->where('id', $match->id)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('That device is signed out. It will need a new sign-in code to come back.')]);

        return back();
    }

    /**
     * Readable device name from a user agent, for example "Chrome on Android".
     */
    public static function device(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'CrOS') => 'Chromebook',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser !== null && $system !== null => __(':browser on :system', ['browser' => $browser, 'system' => $system]),
            $browser !== null || $system !== null => (string) ($browser ?? $system),
            default => __('Unknown device'),
        };
    }

    /**
     * IP address with the last part hidden (enough to recognise a network, not a household).
     */
    public static function maskIp(?string $ip): ?string
    {
        if (blank($ip)) {
            return null;
        }

        if (str_contains((string) $ip, ':')) {
            return implode(':', array_slice(explode(':', (string) $ip), 0, 3)).':…';
        }

        $parts = explode('.', (string) $ip);

        return count($parts) === 4 ? "{$parts[0]}.{$parts[1]}.{$parts[2]}.•" : (string) $ip;
    }

    /**
     * This user's stored sessions (database session driver only).
     */
    private function sessions(Request $request): ?Builder
    {
        $table = config('session.table', 'sessions');

        if (config('session.driver') !== 'database' || ! DB::getSchemaBuilder()->hasTable($table)) {
            return null;
        }

        return DB::table($table)->where('user_id', $request->user()->id);
    }
}
