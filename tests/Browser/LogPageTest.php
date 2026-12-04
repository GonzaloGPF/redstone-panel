<?php

use App\Enums\Languages;
use App\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->base = storage_path('framework/testing/logs-'.Str::random(8));
    File::ensureDirectoryExists("{$this->base}/panel");
    config([
        'minecraft.log_path' => "{$this->base}/bedrock.log",
        'logging.channels.single.path' => "{$this->base}/panel/laravel.log",
    ]);

    File::put("{$this->base}/bedrock.log", implode("\n", [
        '[2026-12-04 10:00:00:001 INFO] Starting Server',
        '[2026-12-04 10:05:00:002 WARN] Pack Furniture: unknown texture',
        '[2026-12-04 10:07:00:004 ERROR] Failed to load the behavior pack',
    ])."\n");
    File::put("{$this->base}/panel/laravel.log", implode("\n", [
        '[2026-12-04 10:01:00] production.ERROR: The disk is full',
        '[stacktrace]',
        '#0 /var/www/app/Jobs/RunServerOperation.php(42)',
    ])."\n");

    $this->actingAs(User::factory()->admin()->create(['language' => Languages::EN]));
});

afterEach(function () {
    File::deleteDirectory($this->base);
});

test('an admin reads the log of the server, the newest first, with the level of each entry', function () {
    $page = visit(route('logs.show', absolute: false));

    $page->assertSee('Logs')
        ->assertCount('[data-log-entry]', 3)
        ->assertSeeIn('[data-log-entry]:first-child', 'Failed to load the behavior pack')
        ->assertSeeIn('[data-log-entry]:first-child', 'Error')
        ->assertAttribute('[data-log-entry]:first-child', 'data-level', 'error')
        ->assertSeeIn('[data-log-entry]:last-child', 'Starting Server')
        ->assertSeeIn('[data-log-file]', 'bedrock.log')
        ->assertNoJavaScriptErrors();
});

test('the text looked for and the level are in the url and filter the entries', function () {
    $page = visit(route('logs.show', absolute: false));

    $page->assertCount('[data-log-entry]', 3)
        ->type('input[name="search"]', 'pack')
        ->assertQueryStringHas('search', 'pack')
        ->assertCount('[data-log-entry]', 2)
        ->click('[name="level"]')
        ->click('li[aria-label="Error"]')
        ->assertQueryStringHas('level', 'error')
        ->assertCount('[data-log-entry]', 1)
        ->assertSeeIn('[data-log-entry]', 'Failed to load the behavior pack')
        ->assertNoJavaScriptErrors();
});

test('the log of the panel shows the trace of an error in its details', function () {
    $page = visit(route('logs.show', absolute: false));

    $page->click('[data-log-source="panel"] button')
        ->assertQueryStringHas('source', 'panel')
        ->assertSeeIn('[data-log-entry]', 'The disk is full')
        ->assertDontSee('RunServerOperation.php')
        ->click('[data-log-details] summary')
        ->assertSeeIn('[data-log-details]', 'RunServerOperation.php(42)')
        ->assertNoJavaScriptErrors();
});

test('an admin clears the log after confirming it, and the entries are shown in a box that scrolls', function () {
    $page = visit(route('logs.show', absolute: false));

    expect($page->script("getComputedStyle(document.querySelector('[data-log-entries]')).overflowY"))->toBe('auto');

    $page->assertCount('[data-log-entry]', 3)
        ->click('[data-log-clear] button')
        ->assertSee('The file is not deleted')
        ->click('.p-dialog button:has-text("Clear")')
        ->assertSee('Log cleared')
        ->assertSee('No entries with these filters.')
        ->assertPresent('[data-log-cleared]')
        ->assertNoJavaScriptErrors();
});
