<?php

namespace App\Models;

use App\Jobs\SyncPlayerAccess;
use App\Traits\IsFilterable;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody who has played in the server, as its log tells: their gamertag and their Xbox user id (xuid), which
 * stays when the gamertag changes. They are a user of the panel when they connected with the gamertag of the user, or
 * an admin linked them.
 *
 * @property string $id
 * @property ?string $user_id
 * @property string $name
 * @property ?string $xuid
 * @property ?Carbon $first_seen_at
 * @property ?Carbon $last_seen_at
 */
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, HasUlids, IsFilterable;

    protected $fillable = [
        'user_id',
        'name',
        'xuid',
        'first_seen_at',
        'last_seen_at',
    ];

    protected $hidden = [
        'xuid',
    ];

    public function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * A new player of the log is the user whose gamertag they connected with. The permission of a user reaches
     * the server by the xuid of their players, so it is synced when a player gets or loses a user, or gets a xuid.
     */
    protected static function booted(): void
    {
        static::creating(function (Player $player) {
            $player->user_id ??= User::query()->whereRaw('lower(gamertag) = ?', [mb_strtolower($player->name)])->value('id');
        });

        static::created(function (Player $player) {
            if ($player->user_id !== null) {
                SyncPlayerAccess::dispatch()->afterCommit();
            }
        });

        static::updated(function (Player $player) {
            if ($player->wasChanged(['user_id', 'xuid'])) {
                SyncPlayerAccess::dispatch()->afterCommit();
            }
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PlayerSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(PlayerSession::class);
    }

    /**
     * Seconds played, the session on the way included.
     */
    public function playtime(): int
    {
        return (int) $this->sessions->sum(fn (PlayerSession $session) => $session->duration());
    }
}
