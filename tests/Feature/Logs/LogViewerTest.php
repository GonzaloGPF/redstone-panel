<?php

use App\Enums\Roles;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // The pages are in resources/js/Pages, not where Inertia looks by default, and a reload checks them again
    config(['inertia.testing.ensure_pages_exist' => false]);

    $this->base = storage_path('framework/testing/logs-'.Str::random(8));
    File::ensureDirectoryExists("{$this->base}/panel");
    config([
        'minecraft.log_path' => "{$this->base}/bedrock.log",
        'logging.channels.single.path' => "{$this->base}/panel/laravel.log",
    ]);

    File::put("{$this->base}/bedrock.log", implode("\n", [
        'NO LOG FILE! - setting up server logging...',
        '[2026-12-04 10:00:00:001 INFO] Starting Server',
        '[2026-12-04 10:05:00:002 WARN] Pack Furniture: unknown texture',
        '[2026-12-04 10:06:00:003 INFO] Player connected: GraceGames, xuid: 2535',
        '[2026-12-04 10:07:00:004 ERROR] Failed to load the behavior pack',
    ])."\n");

    $this->signIn();
});

afterEach(function () {
    File::deleteDirectory($this->base);
});

/**
 * The entries of the log the page gets, as [at, level, message].
 *
 * @param  array<string, string>  $query
 * @return list<array{?string, string, string}>
 */
function logEntries(array $query = []): array
{
    $entries = [];

    test()->get(route('logs.show', $query))
        ->assertInertia(function (Assert $page) use (&$entries) {
            $page->component('Logs/LogPage', false)
                ->missing('log')
                ->loadDeferredProps(function (Assert $reload) use (&$entries) {
                    $entries = $reload->toArray()['props']['log']['entries'];
                });
        });

    return array_map(fn (array $entry) => [$entry['at'], $entry['level'], $entry['message']], $entries);
}

it('gives the admins the last entries of the log of the server, the newest first', function () {
    expect(logEntries())->toBe([
        ['2026-12-04 10:07:00', 'error', 'Failed to load the behavior pack'],
        ['2026-12-04 10:06:00', 'info', 'Player connected: GraceGames, xuid: 2535'],
        ['2026-12-04 10:05:00', 'warning', 'Pack Furniture: unknown texture'],
        ['2026-12-04 10:00:00', 'info', 'Starting Server'],
        // A line without its prefix is an entry of its own
        [null, 'info', 'NO LOG FILE! - setting up server logging...'],
    ]);
});

it('gives the entries of a level or more serious, with the text looked for in any case', function (array $query, array $messages) {
    expect(array_column(logEntries($query), 2))->toBe($messages);
})->with([
    'warnings and errors' => [['level' => 'warning'], ['Failed to load the behavior pack', 'Pack Furniture: unknown texture']],
    'a text' => [['search' => 'PACK'], ['Failed to load the behavior pack', 'Pack Furniture: unknown texture']],
    'both' => [['search' => 'pack', 'level' => 'error'], ['Failed to load the behavior pack']],
]);

it('gives the entries of the newest log of the panel, with the lines that follow each one as its details', function () {
    File::put("{$this->base}/panel/laravel-2026-12-03.log", "[2026-12-03 09:00:00] production.ERROR: An old error\n");
    touch("{$this->base}/panel/laravel-2026-12-03.log", now()->subDay()->getTimestamp());
    File::put("{$this->base}/panel/laravel-2026-12-04.log", implode("\n", [
        '[2026-12-04 10:00:00] production.INFO: The queue started',
        '[2026-12-04T10:01:00.123456+01:00] production.CRITICAL: The disk is full {"exception":"..."}',
        '[stacktrace]',
        '#0 /var/www/app/Jobs/RunServerOperation.php(42)',
    ])."\n");

    $log = [];
    $this->get(route('logs.show', ['source' => 'panel']))
        ->assertInertia(function (Assert $page) use (&$log) {
            $page->loadDeferredProps(function (Assert $reload) use (&$log) {
                $log = $reload->toArray()['props']['log'];
            });
        });

    expect($log['file'])->toEndWith('laravel-2026-12-04.log')
        ->and($log['entries'])->toBe([
            ['at' => '2026-12-04 10:01:00', 'level' => 'error', 'message' => 'The disk is full {"exception":"..."}', 'details' => "[stacktrace]\n#0 /var/www/app/Jobs/RunServerOperation.php(42)"],
            ['at' => '2026-12-04 10:00:00', 'level' => 'info', 'message' => 'The queue started', 'details' => null],
        ]);
});

it('reads only the end of a large log, without the line it cuts', function () {
    // Over the 2 MB it reads: the first lines are left out
    $line = '[2026-12-04 09:00:00:000 INFO] '.str_repeat('a', 1000);
    File::put("{$this->base}/bedrock.log", 'FIRST LINE '.str_repeat("\n$line", 2200)."\n[2026-12-04 11:00:00:000 INFO] The last one\n");

    $entries = logEntries();

    expect($entries)->toHaveCount(300)
        ->and($entries[0][2])->toBe('The last one')
        ->and(collect($entries)->pluck(2)->contains(fn (string $message) => str_contains($message, 'FIRST LINE')))->toBeFalse();
});

it('says there is no log while there is no file', function () {
    File::delete("{$this->base}/bedrock.log");

    $this->get(route('logs.show'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('log.file', null)
            ->where('log.entries', [])));
});

it('only reads the logs there are, by the levels there are', function (array $query, string $error) {
    $this->get(route('logs.show', $query))->assertSessionHasErrors($error);
})->with([
    'another log' => [['source' => '../.env'], 'source'],
    'another level' => [['level' => 'loud'], 'level'],
]);

it('does not let anybody else read the logs', function () {
    $this->signIn(User::factory()->create(['role' => Roles::USER]));

    $this->get(route('logs.show'))->assertForbidden();
});
