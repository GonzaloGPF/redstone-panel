<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody who has played in the server, as its log tells: their gamertag and their Xbox user id (xuid), which
 * stays when the gamertag changes.
 *
 * @property string $id
 * @property string $name
 * @property ?string $xuid
 * @property ?Carbon $first_seen_at
 * @property ?Carbon $last_seen_at
 */
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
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
