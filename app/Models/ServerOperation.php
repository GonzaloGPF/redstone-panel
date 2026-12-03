<?php

namespace App\Models;

use App\Enums\ServerOperationTypes;
use App\Enums\UpgradeStatuses;
use App\Interfaces\HasCreatedByInterface;
use App\Traits\HasCreatedBy;
use Database\Factories\ServerOperationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An operation that stops the server for a while, other than an upgrade: switching its world or restoring a backup.
 * It goes through the same steps as an upgrade (UpgradeStatuses), and tells what it did in its log.
 *
 * @property string $id
 * @property ServerOperationTypes $type
 * @property string $target
 * @property ?array<string, string> $payload
 * @property UpgradeStatuses $status
 * @property ?list<array{at: string, message: string}> $log
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 */
class ServerOperation extends Model implements HasCreatedByInterface
{
    /** @use HasFactory<ServerOperationFactory> */
    use HasCreatedBy, HasFactory, HasUlids;

    protected $fillable = [
        'type',
        'target',
        'payload',
        'status',
        'log',
        'started_at',
        'finished_at',
    ];

    public function casts(): array
    {
        return [
            'type' => ServerOperationTypes::class,
            'status' => UpgradeStatuses::class,
            'payload' => 'array',
            'log' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * The operations that have not ended yet.
     *
     * @param  Builder<ServerOperation>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [UpgradeStatuses::PENDING, UpgradeStatuses::RUNNING]);
    }

    /**
     * Writes a line in the log, and saves it at once, so it can be followed while the operation runs.
     */
    public function addLog(string $message): void
    {
        $this->log = [...($this->log ?? []), ['at' => now()->toIso8601String(), 'message' => $message]];
        $this->save();
    }
}
