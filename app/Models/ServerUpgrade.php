<?php

namespace App\Models;

use App\Enums\UpgradeStatuses;
use App\Interfaces\HasCreatedByInterface;
use App\Traits\HasCreatedBy;
use Database\Factories\ServerUpgradeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An upgrade of the Bedrock server to a release of minecraft.net: who asked for it, how it went, and what it did,
 * step by step, in its log.
 *
 * @property string $id
 * @property ?string $from_version
 * @property string $to_version
 * @property string $download_url
 * @property UpgradeStatuses $status
 * @property ?list<array{at: string, message: string}> $log
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 */
class ServerUpgrade extends Model implements HasCreatedByInterface
{
    /** @use HasFactory<ServerUpgradeFactory> */
    use HasCreatedBy, HasFactory, HasUlids;

    protected $fillable = [
        'from_version',
        'to_version',
        'download_url',
        'status',
        'log',
        'started_at',
        'finished_at',
    ];

    protected $hidden = [
        'download_url',
    ];

    public function casts(): array
    {
        return [
            'status' => UpgradeStatuses::class,
            'log' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * The upgrades that have not ended yet.
     *
     * @param  Builder<ServerUpgrade>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [UpgradeStatuses::PENDING, UpgradeStatuses::RUNNING]);
    }

    /**
     * Writes a line in the log, and saves it at once, so it can be followed while the upgrade runs.
     */
    public function addLog(string $message): void
    {
        $this->log = [...($this->log ?? []), ['at' => now()->toIso8601String(), 'message' => $message]];
        $this->save();
    }
}
