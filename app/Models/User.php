<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Currencies;
use App\Enums\Languages;
use App\Enums\PlayerPermissionLevels;
use App\Enums\Roles;
use App\Interfaces\HasFilesInterface;
use App\Jobs\SyncPlayerAccess;
use App\Notifications\ResetPassword;
use App\Traits\HasFiles;
use App\Traits\IsFilterable;
use App\Traits\NameFormatter;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A user of the panel. With a gamertag, they are also a player of the server: the allowlist of the server is the
 * users with a gamertag that are not blocked in the game (see PlayerAccessService), who play with their permission.
 *
 * @property ?string $gamertag
 * @property PlayerPermissionLevels $game_permission
 * @property ?Carbon $game_blocked_at
 *
 * @mixin IdeHelperUser
 */
class User extends Authenticatable implements HasFilesInterface, HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory,
        HasFiles,
        HasUlids,
        IsFilterable,
        NameFormatter,
        Notifiable,
        SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'role',
        'password',
        'currency',
        'language',
        'age',
        'gamertag',
        'game_permission',
        'game_blocked_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'avatar',
    ];

    protected $appends = [
        'avatar_url',
    ];

    /**
     * The avatar is shown wherever the user is: in the lists and in the menu of the logged one.
     */
    protected $with = [
        'avatar',
    ];

    /**
     * Mirrors the column defaults declared in the users table migration, so a
     * freshly-instantiated model (before any database round-trip) reflects the
     * same values it would have once persisted.
     */
    protected $attributes = [
        'role' => Roles::USER->value,
        'language' => Languages::ES->value,
        'currency' => Currencies::EURO->value,
        'game_permission' => PlayerPermissionLevels::MEMBER->value,
    ];

    /**
     * The fields that change who can play in the server, or how
     */
    private const array GAME_ACCESS = ['gamertag', 'game_permission', 'game_blocked_at', 'deleted_at'];

    /**
     * A change in the access to the game is taken to the allowlist and the permissions of the server, and a new
     * gamertag links the players of the log that connected with it.
     */
    protected static function booted(): void
    {
        static::created(function (User $user) {
            if ($user->gamertag !== null) {
                $user->linkPlayers();
                SyncPlayerAccess::dispatch()->afterCommit();
            }
        });

        static::updated(function (User $user) {
            if ($user->wasChanged('gamertag')) {
                $user->linkPlayers();
            }

            if ($user->wasChanged(self::GAME_ACCESS)) {
                SyncPlayerAccess::dispatch()->afterCommit();
            }
        });

        static::deleted(fn () => SyncPlayerAccess::dispatch()->afterCommit());
        static::restored(fn () => SyncPlayerAccess::dispatch()->afterCommit());
    }

    public function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Roles::class,
            'language' => Languages::class,
            'currency' => Currencies::class,
            'age' => 'integer',
            'game_permission' => PlayerPermissionLevels::class,
            'game_blocked_at' => 'datetime',
        ];
    }

    public function fileCollections(): array
    {
        return [
            'avatar' => ['single' => true, 'mimes' => ['jpg', 'jpeg', 'png', 'webp'], 'max' => 2048],
        ];
    }

    /**
     * @return MorphOne<File, $this>
     */
    public function avatar(): MorphOne
    {
        return $this->fileOf('avatar');
    }

    /**
     * The players of the log that are this user.
     *
     * @return HasMany<Player, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    /**
     * Whether the user can join the server: they have a gamertag and are not blocked in the game.
     */
    public function canPlay(): bool
    {
        return $this->gamertag !== null && $this->game_blocked_at === null && ! $this->trashed();
    }

    /**
     * Links the players of the log with the gamertag of the user, that nobody else has.
     */
    public function linkPlayers(): void
    {
        if ($this->gamertag === null) {
            return;
        }

        Player::query()
            ->whereNull('user_id')
            ->whereRaw('lower(name) = ?', [mb_strtolower($this->gamertag)])
            ->update(['user_id' => $this->id]);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }

    public function preferredLocale(): string
    {
        return $this->language->value ?? Languages::ES->value;
    }

    /**
     * @return Attribute<never, string>
     */
    protected function password(): Attribute
    {
        return Attribute::set(fn ($value) => Hash::make($value));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn () => $this->avatar?->url);
    }

    /**
     * A gamertag is kept without the spaces around it, and an empty one is none.
     *
     * @return Attribute<?string, ?string>
     */
    protected function gamertag(): Attribute
    {
        return Attribute::set(fn (?string $value) => trim((string) $value) ?: null);
    }

    /**
     * @return Attribute<never, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn ($value) => Str::of($value)->trim()->lower()->value());
    }
}
