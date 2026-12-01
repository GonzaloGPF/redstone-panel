<?php

namespace App\Models;

use Database\Factories\PlayerSessionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A time a player was connected. It is open (without disconnected_at) while they play.
 *
 * @property string $id
 * @property string $player_id
 * @property Carbon $connected_at
 * @property ?Carbon $disconnected_at
 */
class PlayerSession extends Model
{
    /** @use HasFactory<PlayerSessionFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'player_id',
        'connected_at',
        'disconnected_at',
    ];

    public function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'disconnected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * The sessions of the players that are connected.
     *
     * @param  Builder<PlayerSession>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('disconnected_at');
    }

    /**
     * Seconds it lasted, or has lasted so far.
     */
    public function duration(): int
    {
        return (int) max(0, $this->connected_at->diffInSeconds($this->disconnected_at ?? now()));
    }
}
