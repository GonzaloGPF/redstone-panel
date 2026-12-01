<?php

use App\Enums\Roles;
use App\Enums\UpgradeStatuses;
use App\Jobs\UpgradeServer;
use App\Models\ServerUpgrade;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    config(['minecraft.driver' => 'bedrock']);
    fakeServer(['online' => true, 'version' => '1.26.52']);
});

/**
 * The flash message the last request left.
 *
 * @return array{message: string, type: string}|null
 */
function flashed(): ?array
{
    return session('flash_message_data');
}

it('lets an admin upgrade the server to the latest release, in the queue', function () {
    fakeLatestRelease('1.26.66.1');
    $admin = $this->signIn();

    $this->from(route('root'))
        ->post(route('server-upgrades.store'))
        ->assertRedirect(route('root'));

    $upgrade = ServerUpgrade::query()->sole();

    expect($upgrade->only('from_version', 'to_version', 'download_url'))->toBe([
        'from_version' => '1.26.52',
        'to_version' => '1.26.66.1',
        'download_url' => 'https://www.minecraft.net/bedrockdedicatedserver/bin-linux/bedrock-server-1.26.66.1.zip',
    ])
        ->and($upgrade->status)->toBe(UpgradeStatuses::PENDING)
        ->and($upgrade->created_by)->toBe($admin->id)
        ->and(flashed())->toBe(['message' => tl('upgrade_started'), 'type' => 'success']);

    Queue::assertPushed(UpgradeServer::class, fn (UpgradeServer $job) => $job->upgrade->is($upgrade));
});

it('does not let anybody else upgrade the server', function () {
    $this->post(route('server-upgrades.store'))->assertRedirect(route('login'));

    $this->signIn(User::factory()->create(['role' => Roles::USER]));
    $this->post(route('server-upgrades.store'))->assertForbidden();

    expect(ServerUpgrade::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('does not start an upgrade when it makes no sense', function (Closure $setUp, string $reason) {
    $this->signIn();
    $setUp();
    $before = ServerUpgrade::query()->count();

    $this->from(route('root'))->post(route('server-upgrades.store'))->assertRedirect(route('root'));

    expect(ServerUpgrade::query()->count())->toBe($before)
        ->and(flashed())->toBe(['message' => tl($reason), 'type' => 'warning']);

    Queue::assertNothingPushed();
})->with([
    'the server is the demo one' => [fn () => config(['minecraft.driver' => 'fake']), 'upgrade_not_available'],
    'it is up to date' => [function () {
        fakeLatestRelease('1.26.66.1');
        fakeServer(['version' => '1.26.66']);
    }, 'server_up_to_date'],
    'another one is on the way' => [function () {
        fakeLatestRelease('1.26.66.1');
        ServerUpgrade::factory()->running()->create();
    }, 'upgrade_in_progress'],
    'minecraft.net does not tell the latest release' => [fn () => Http::fake(['*' => Http::response(status: 503)]), 'latest_version_unknown'],
]);

it('marks the upgrade as failed when the worker could not finish it', function () {
    $upgrade = ServerUpgrade::factory()->running()->create();

    (new UpgradeServer($upgrade))->failed(new RuntimeException('Timed out'));

    expect($upgrade->fresh()->status)->toBe(UpgradeStatuses::FAILED)
        ->and(last($upgrade->fresh()->log)['message'])->toBe('Error: Timed out');
});

it('is not given to another worker while it runs', function () {
    $job = new UpgradeServer(ServerUpgrade::factory()->create());

    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan($job->timeout);
});
