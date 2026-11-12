<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use App\Services\Content\ContentTypes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string $preferred_locale
 * @property int|null $city_id
 * @property bool $is_staff
 * @property string $status
 * @property bool $marketing_opt_in
 * @property bool $service_notices
 * @property Carbon|null $terms_accepted_at
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property bool $must_change_password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $last_login_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone', 'preferred_locale', 'city_id', 'marketing_opt_in', 'service_notices'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Default attribute values (mirror the database defaults).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'is_staff' => false,
        'preferred_locale' => 'en',
        'marketing_opt_in' => false,
        'service_notices' => true,
        'must_change_password' => false,
    ];

    /**
     * Memoized permission list for the request.
     *
     * @var list<string>|null
     */
    protected ?array $permissionCache = null;

    /**
     * Scoped contributor permissions and the single content type each one unlocks.
     *
     * @var array<string, Permission>
     */
    public const SCOPED_CONTENT_PERMISSIONS = [
        'temple' => Permission::EditTemples,
        'festival' => Permission::EditFestivals,
        'article' => Permission::EditLibrary,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_staff' => 'boolean',
            'marketing_opt_in' => 'boolean',
            'service_notices' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RoleGrant, $this>
     */
    public function roleGrants(): HasMany
    {
        return $this->hasMany(RoleGrant::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<Participant, $this>
     */
    public function savedParticipants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /**
     * Family birthdays, anniversaries and shraddhams (family hub).
     *
     * @return HasMany<FamilyDate, $this>
     */
    public function familyDates(): HasMany
    {
        return $this->hasMany(FamilyDate::class);
    }

    /**
     * Temples, providers, services, articles and festivals the devotee saved.
     *
     * @return HasMany<SavedItem, $this>
     */
    public function savedItems(): HasMany
    {
        return $this->hasMany(SavedItem::class);
    }

    /**
     * @return HasMany<SupportCase, $this>
     */
    public function supportCases(): HasMany
    {
        return $this->hasMany(SupportCase::class);
    }

    /**
     * @return HasMany<PrivacyRequest, $this>
     */
    public function privacyRequests(): HasMany
    {
        return $this->hasMany(PrivacyRequest::class);
    }

    /**
     * Provider profile this account manages through the partner portal, if any.
     *
     * @return HasOne<Provider, $this>
     */
    public function provider(): HasOne
    {
        return $this->hasOne(Provider::class);
    }

    /**
     * Whether the account may use the partner portal.
     */
    public function isPartner(): bool
    {
        return $this->status === 'active' && (bool) $this->provider?->portal_enabled;
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * Roles currently in force.
     *
     * @return list<Role>
     */
    public function activeRoles(): array
    {
        if (! $this->is_staff || $this->status !== 'active') {
            return [];
        }

        return $this->roleGrants()->effective()->get()->pluck('role')->unique()->values()->all();
    }

    /**
     * Whether the user holds a role.
     */
    public function hasRole(Role $role): bool
    {
        return in_array($role, $this->activeRoles(), true);
    }

    /**
     * Permission values granted through active roles.
     *
     * @return list<string>
     */
    public function permissionValues(): array
    {
        return $this->permissionCache ??= collect($this->activeRoles())
            ->flatMap(fn (Role $role) => $role->permissions())
            ->map(fn (Permission $permission) => $permission->value)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Whether the user holds a permission.
     */
    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission->value, $this->permissionValues(), true);
    }

    /**
     * Editorial content types (App\Services\Content\ContentTypes::editorial() keys) this user
     * may create and edit. Content editors see every type; contributors only their own.
     *
     * @return list<string>
     */
    public function editableContentTypes(): array
    {
        if ($this->hasPermission(Permission::EditContent)) {
            return array_keys(ContentTypes::editorial());
        }

        return collect(self::SCOPED_CONTENT_PERMISSIONS)
            ->filter(fn (Permission $permission) => $this->hasPermission($permission))
            ->keys()
            ->values()
            ->all();
    }

    /**
     * Whether the user may draft content of a type ('panchangam' covers manual Panchangam days).
     */
    public function canEditContentType(string $type): bool
    {
        if ($type === 'panchangam') {
            return $this->hasPermission(Permission::EditContent) || $this->hasPermission(Permission::EditPanchangam);
        }

        return in_array($type, $this->editableContentTypes(), true);
    }

    /**
     * Forget memoized permissions (after grants change).
     */
    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
    }

    /**
     * Masked email for support views, e.g. ra•••@gmail.com.
     */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->email), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }
}
