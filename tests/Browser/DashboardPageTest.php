<?php

use App\Enums\Languages;
use App\Enums\Roles;
use App\Enums\UpgradeStatuses;
use App\Models\Player;
use App\Models\PlayerSession;
use App\Models\ServerOperation;
use App\Models\User;

/**
 * The cards of statistics, in the order of the page: its title and value (null while it is loading) and where it is.
 *
 * @return list<array{title: string, value: ?string, top: int, left: int, width: int}>
 */
function statCards($page): array
{
    return json_decode((string) $page->script(<<<'JS'
        JSON.stringify([...document.querySelectorAll('[data-stat-card]')].map(card => {
            const box = card.getBoundingClientRect()

            return {
                title: card.querySelector('.p-card-title span:not(.material-symbols-outlined)').innerText.trim(),
                value: card.querySelector('p')?.innerText.trim() ?? null,
                top: Math.round(box.top),
                left: Math.round(box.left),
                width: Math.round(box.width),
            }
        }))
    JS), true);
}

/**
 * What the chart is painted with: the pixels it draws on, and the color of its line (the most used one that is not a gray).
 *
 * @return array{painted: int, line: string}
 */
function chartPaint($page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
            const canvas = document.querySelector('.p-chart canvas')
            if (!canvas) return JSON.stringify({ painted: 0, line: '' })

            const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data
            const colors = {}
            let painted = 0

            for (let i = 0; i < pixels.length; i += 4) {
                if (pixels[i + 3] > 0) painted++
                const [red, green, blue] = [pixels[i], pixels[i + 1], pixels[i + 2]]
                if (pixels[i + 3] === 255 && Math.max(red, green, blue) - Math.min(red, green, blue) > 60) {
                    colors[`${red},${green},${blue}`] = (colors[`${red},${green},${blue}`] ?? 0) + 1
                }
            }

            const line = Object.entries(colors).sort((a, b) => b[1] - a[1])[0]?.[0] ?? ''

            return JSON.stringify({ painted, line })
        })()
    JS), true);
}

/**
 * The hours of each player in each day, as the chart tells them to a screen reader: "Steve42" => ["2 Dec" => 1.5, ...].
 *
 * @return array<string, array<string, float>>
 */
function chartHours($page): array
{
    $description = (string) $page->script("document.querySelector('.p-chart canvas')?.getAttribute('aria-label') ?? ''");

    return collect(array_slice(explode('. ', $description), 1))
        ->mapWithKeys(function (string $series) {
            [$name, $values] = explode(' - ', $series, 2);

            return [$name => collect(explode(', ', $values))
                ->mapWithKeys(function (string $value) {
                    [$day, $hours] = explode(': ', $value);

                    return [$day => (float) $hours];
                })
                ->all()];
        })
        ->all();
}

/**
 * The days of the chart, as it tells them to a screen reader, from the oldest to today.
 *
 * @return list<string>
 */
function chartDays($page): array
{
    return array_keys(collect(chartHours($page))->first() ?? []);
}

/**
 * A session of the player that started at noon of the given days ago.
 */
function playedDaysAgo(string $name, int $daysAgo, int $minutes): void
{
    $player = Player::query()->firstOrCreate(['name' => $name], ['xuid' => (string) random_int(1, PHP_INT_MAX)]);
    $connectedAt = now()->startOfDay()->subDays($daysAgo)->setTime(12, 0);

    PlayerSession::factory()->for($player)->create(['connected_at' => $connectedAt, 'disconnected_at' => $connectedAt->copy()->addMinutes($minutes)]);
}

/**
 * Waits for the statistics to be loaded: every card with its value and the chart painted.
 */
function expectDashboardLoaded($page): void
{
    $loaded = false;

    for ($attempt = 0; $attempt < 80 && ! $loaded; $attempt++) {
        $cards = statCards($page);
        $loaded = count($cards) === 4
            && count(array_filter($cards, fn (array $card) => $card['value'] !== null)) === 4
            && (chartPaint($page)['painted'] > 0 || $page->script("(() => { const chart = document.querySelector('[data-chart]'); return !!chart && !chart.querySelector('canvas, .p-skeleton') })()"))
            && $page->script("document.querySelector('[data-server-status]')?.dataset.state") !== 'loading';

        if (! $loaded) {
            usleep(100_000);
        }
    }

    expect($loaded)->toBeTrue();
}

beforeEach(function () {
    $this->admin = User::factory()->admin()->create([
        'name' => 'Ada Admin',
        'language' => Languages::EN,
        'created_at' => now(),
    ]);

    $this->actingAs($this->admin);
});

test('the dashboard has the cards of the users, the hours and games of this month and the size of the world', function () {
    User::factory(4)->create();
    PlayerSession::factory()->create(['connected_at' => now()->startOfMonth()->addHour(), 'disconnected_at' => now()->startOfMonth()->addHours(2)->addMinutes(30)]);

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $cards = statCards($page);

    $page->assertSee('Total users')
        ->assertNoJavaScriptErrors();

    expect(array_column($cards, 'title'))->toBe(['Total users', 'Hours played this month', 'Games this month', 'Size of the current world'])
        ->and(array_column($cards, 'value'))->toBe([
            '5', // The admin and the 4 others
            '1.5 h',
            '1',
            '46 MB', // The current world of the fake server
        ]);
});

test('the chart gives the hours each player played in each of the last 30 days', function () {
    playedDaysAgo('Steve42', 2, 90);
    playedDaysAgo('Alex_Rose', 5, 30);
    playedDaysAgo('Steve42', 40, 60); // Too old for the chart

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $hours = chartHours($page);
    $day = fn (int $ago) => now()->subDays($ago)->format('j M');

    expect(array_keys($hours))->toBe(['Steve42', 'Alex_Rose']) // The one who played the most first
        ->and($hours['Steve42'][$day(2)])->toBe(1.5)
        ->and(array_sum($hours['Steve42']))->toBe(1.5)
        ->and($hours['Alex_Rose'][$day(5)])->toBe(0.5)
        ->and(chartPaint($page)['painted'])->toBeGreaterThan(1000);

    $page->assertSee('Hours played per day')
        ->assertSee('Last 30 days')
        ->assertNoJavaScriptErrors();
});

test('the chart says there is no data when nobody played in the last 30 days', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->assertNotPresent('.p-chart canvas')
        ->assertSeeIn('[data-chart]', 'Without data');
});

test('the numbers of the cards are written as the language of the user writes them', function (Languages $language, string $total) {
    $this->admin->update(['language' => $language]);
    User::factory(1234)->create(); // And the admin

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    expect(statCards($page)[0]['value'])->toBe($total);
})->with([
    'English' => [Languages::EN, '1,235'],
    'Spanish' => [Languages::ES, '1235'], // Spanish only groups the thousands from the ten thousands
]);

test('the days of the chart are the last 30, named in English', function () {
    playedDaysAgo('Steve42', 1, 60);

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $expected = collect(range(29, 0))->map(fn (int $ago) => now()->subDays($ago)->format('j M'))->all();

    expect(chartDays($page))->toBe($expected);
});

test('the days of the chart are named in the language of the user', function () {
    $this->admin->update(['language' => Languages::ES]);
    playedDaysAgo('Steve42', 1, 60);

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $names = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'];
    $expected = collect(range(29, 0))->map(function (int $ago) use ($names) {
        $day = now()->subDays($ago);

        return $day->format('j').' '.$names[$day->month - 1];
    })->all();

    expect(chartDays($page))->toBe($expected);
});

test('the days of the chart do not change with the time zone of the browser', function (string $timezone) {
    playedDaysAgo('Steve42', 1, 60);

    $page = visit(route('dashboard.show', absolute: false))->withTimezone($timezone);

    expectDashboardLoaded($page);

    $expected = collect(range(29, 0))->map(fn (int $ago) => now()->subDays($ago)->format('j M'))->all();

    expect(chartDays($page))->toBe($expected);
})->with([
    'behind UTC' => 'America/Los_Angeles',
    'ahead of UTC' => 'Pacific/Auckland',
]);

test('the cards are in a row in a large screen and one below the other in a small one', function () {
    $page = visit(route('dashboard.show', absolute: false))->resize(1280, 900);

    expectDashboardLoaded($page);

    $cards = statCards($page);

    expect(array_unique(array_column($cards, 'top')))->toHaveCount(1) // The 4 in the same row
        ->and(array_unique(array_column($cards, 'left')))->toHaveCount(4);

    $page->resize(400, 900);
    usleep(300_000);

    $cards = statCards($page);

    expect(array_unique(array_column($cards, 'left')))->toHaveCount(1) // All of them in the same column
        ->and(array_column($cards, 'top'))->toBe(collect(array_column($cards, 'top'))->sort()->values()->all())
        ->and(array_unique(array_column($cards, 'top')))->toHaveCount(4)
        ->and(array_unique(array_column($cards, 'width')))->toHaveCount(1);
});

test('the cards and the chart are a pulsing skeleton until the statistics arrive', function () {
    $page = visit('/about');

    // Holds back the request of the deferred props, so the skeletons can be seen
    $page->script(<<<'JS'
        (() => {
            const setRequestHeader = XMLHttpRequest.prototype.setRequestHeader
            const send = XMLHttpRequest.prototype.send

            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                if (name.toLowerCase() === 'x-inertia-partial-data') this.__deferred = true

                return setRequestHeader.call(this, name, value)
            }
            XMLHttpRequest.prototype.send = function (...args) {
                return this.__deferred ? setTimeout(() => send.apply(this, args), 2500) : send.apply(this, args)
            }
        })()
    JS);

    $page->click('Ada Admin')
        ->click('li[aria-label="Dashboard"]')
        ->assertRoute('dashboard.show');

    // The page is there before its statistics: the cards are shown, loading
    for ($attempt = 0; $attempt < 30 && count(statCards($page)) < 4; $attempt++) {
        usleep(100_000);
    }

    $skeletons = fn () => (int) $page->script("document.querySelectorAll('.p-skeleton').length");

    expect($skeletons())->toBe(19) // The 2 lines of the server status, the 2 of the backups, the 2 of the versions, the 4 of the game, the 4 cards, the chart, the 2 of the worlds, the 1 of the trash and the 1 of the addons
        ->and(array_column(statCards($page), 'value'))->each->toBeNull()
        ->and(chartPaint($page)['painted'])->toBe(0);

    expectDashboardLoaded($page);

    expect($skeletons())->toBe(0);

    $page->assertNoJavaScriptErrors();
});

test('the chart is painted with the colors of the dark mode when the system uses it', function () {
    playedDaysAgo('Steve42', 1, 600);

    $light = visit(route('dashboard.show', absolute: false));
    expectDashboardLoaded($light);

    $dark = visit(route('dashboard.show', absolute: false))->inDarkMode();
    expectDashboardLoaded($dark);

    [$lightLine, $darkLine] = [chartPaint($light)['line'], chartPaint($dark)['line']];

    expect($lightLine)->not->toBe('')
        ->and($darkLine)->not->toBe('')
        ->and($darkLine)->not->toBe($lightLine); // The primary color is a lighter one in the dark mode
});

test('the chart follows the theme chosen in the application, as the one of the system', function () {
    playedDaysAgo('Steve42', 1, 600);

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $light = chartPaint($page)['line'];

    $page->click('[aria-label="Theme"]')
        ->click('li[aria-label="Dark"]');

    $dark = $light;

    for ($attempt = 0; $attempt < 30 && $dark === $light; $attempt++) {
        usleep(100_000);
        $dark = chartPaint($page)['line'];
    }

    expect($light)->not->toBe('')
        ->and($dark)->not->toBe('')
        ->and($dark)->not->toBe($light); // The primary color is a lighter one in the dark theme
});

test('the dashboard is translated', function () {
    $this->admin->update(['language' => Languages::ES]);

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    expect(array_column(statCards($page), 'title'))->toBe(['Usuarios totales', 'Horas jugadas este mes', 'Partidas este mes', 'Tamaño del mundo actual']);

    $page->assertSee('Horas jugadas por día')
        ->assertSee('Últimos 30 días')
        ->assertNoJavaScriptErrors();
});

test('a regular user that lands on the dashboard gets no statistics', function () {
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));

    $page = visit(route('dashboard.show', absolute: false));

    $page->assertSee('Server status')
        ->assertDontSee('Total users')
        ->assertNoJavaScriptErrors();

    expect(statCards($page))->toBeEmpty()
        ->and(chartPaint($page)['painted'])->toBe(0);
});

test('an admin writes to the players, and can switch to the other world and restore the backups', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->assertSee('Message to the players')
        ->assertCount('[data-world][data-current="false"] [data-switch-world] button', 1)
        ->assertCount('[data-world][data-current="true"] [data-switch-world] button', 0)
        ->assertCount('[data-backup] [data-restore-backup] button', 3)
        ->assertSeeIn('[data-backup]:first-child [data-backup-world]', 'Bedrock level')
        ->assertPresent('[data-backup-now] button')
        ->type('message', 'The server stops in 5 minutes')
        ->click('[data-send-message] button')
        ->assertSee('Message sent to the players.')
        ->assertValue('[data-server-message] input', '')
        ->click('[data-switch-world] button')
        ->assertSee('to switch to the world Creative island')
        ->click('.p-dialog button:has-text("Play this world")')
        ->assertSee('The demo server cannot be touched.') // The fake server of the tests
        ->assertNoJavaScriptErrors();
});

test('an admin edits the settings of the server in a form with the current ones, and confirms the restart', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->click('[data-edit-settings] button')
        ->assertSee('Server settings')
        ->assertValue('[data-server-settings-form] input[name="server_name"]', 'RedstonePanel demo')
        ->assertValue('[data-server-settings-form] input[name="max_players"]', '10')
        ->type('[data-server-settings-form] input[name="server_name"]', 'GuadalCraft')
        ->click('[data-server-settings-form] button[type="submit"]')
        ->assertSee('The server will warn the players in the chat and restart to apply the settings. Continue?')
        ->click('.p-dialog:not(:has([data-server-settings-form])) button:has-text("Save and restart")')
        ->assertSee('The demo server cannot be touched.') // The fake server of the tests
        ->assertNoJavaScriptErrors();
});

test('an admin creates a world with a name and a seed, and confirms the restart', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->click('[data-new-world] button')
        ->type('[data-world-create-form] input[name="name"]', 'Desert run')
        ->type('[data-world-create-form] input[name="seed"]', '-42')
        ->click('[data-world-create-form] button[type="submit"]')
        ->assertSee('restart and generate the world Desert run')
        ->click('.p-dialog:not(:has([data-world-create-form])) button:has-text("Create and restart")')
        ->assertSee('The demo server cannot be touched.') // The fake server of the tests
        ->assertNoJavaScriptErrors();
});

test('the .mcworld an admin chooses to import is sent with the form', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $world = sys_get_temp_dir().'/Island.mcworld';
    file_put_contents($world, 'a world');

    $page->click('[data-import-world] button')
        ->assertSeeIn('[data-world-import-form] [data-file-name]', 'No file chosen')
        ->attach('[data-world-import-form] input[type="file"]', $world)
        ->assertSeeIn('[data-world-import-form] [data-file-name]', 'Island.mcworld');

    recordRequests($page);

    $page->click('[data-world-import-form] button[type="submit"]')
        ->assertNoJavaScriptErrors();

    $request = sentRequest($page);

    expect($request['method'])->toBe('POST')
        ->and($request['url'])->toEndWith('/admin/server/world-imports')
        ->and($request['body']['world'])->toBe('file:Island.mcworld');

    unlink($world);
});

test('an admin moves a world to the trash and takes one out of it, which says when it is deleted for good', function () {
    $this->travelTo('2026-12-03 10:00:00');

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->assertSeeIn('[data-trashed-world]', 'Old island')
        ->assertSeeIn('[data-trashed-world] [data-purged-at]', 'Deleted for good on')
        ->assertMissing('[data-world][data-current="true"] [data-trash-world]')
        ->click('[data-world][data-current="false"] [data-trash-world] button')
        ->assertSee('You can restore it for 30 days')
        ->click('.p-dialog button:has-text("To the trash")')
        ->assertSee('The demo server cannot be touched.')
        ->click('[data-restore-world] button')
        ->assertSee('The world Old island goes back to the worlds of the server.')
        ->click('.p-dialog button:has-text("Restore")')
        ->assertSee('The demo server cannot be touched.')
        ->assertNoJavaScriptErrors();
});

test('an admin sees the addons, with the worlds that play them and warnings for the ones with scripts, missing packs or a newer Minecraft', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->assertCount('[data-addon]', 3)
        ->assertSeeIn('[data-addon]:first-child', 'Furniture')
        ->assertSeeIn('[data-addon]:first-child', 'Behavior')
        ->assertSeeIn('[data-addon]:first-child [data-addon-worlds]', 'Played in: Bedrock level')
        ->assertSeeIn('[data-addon]:first-child [data-addon-scripts]', 'experiments of the world')
        ->assertCount('[data-addon-scripts]', 1)
        ->assertSeeIn('[data-addon]:last-child [data-addon-missing]', 'It needs a pack that is not in the addons')
        ->assertSeeIn('[data-addon]:last-child [data-addon-newer]', 'It needs Minecraft 1.26.0 or newer')
        ->assertCount('[data-addon-missing]', 1)
        ->assertCount('[data-addon-newer]', 1)
        ->assertSeeIn('[data-addon]:last-child [data-addon-worlds]', 'No world plays it')
        ->assertSeeIn('[data-world][data-current="true"] [data-world-addons]', 'Addons (2)')
        ->assertSeeIn('[data-world][data-current="false"] [data-world-addons]', 'Addons')
        ->assertSeeIn('[data-trashed-addon]', 'Old torches v1.0.0')
        ->assertNoJavaScriptErrors();
});

test('an admin chooses the addons a world plays, which are sent with the form', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->click('[data-world][data-current="true"] [data-world-addons] button')
        ->assertSee('Addons of Bedrock level')
        ->assertChecked('[data-world-addons-form] input[name="addon_8a1c3e52-6f0b-4d7e-9c21-3b5f7a9d1e40"]')
        ->assertNotChecked('[data-world-addons-form] input[name="addon_c4d2a8e6-1b3f-4a59-8e7c-0d6b2f9a4c15"]')
        ->assertSeeIn('[data-world-addons-form]', 'Needs Furniture textures')
        ->assertSeeIn('[data-world-addons-form] [data-restart-warning]', 'the server will restart')
        ->click('[data-world-addons-form] button:has-text("Cancel")')
        ->click('[data-world][data-current="false"] [data-world-addons] button')
        ->assertSee('Addons of Creative island')
        ->assertMissing('[data-world-addons-form] [data-restart-warning]')
        ->click('[data-world-addons-form] input[name="addon_c4d2a8e6-1b3f-4a59-8e7c-0d6b2f9a4c15"]');

    recordRequests($page);

    $page->click('[data-world-addons-form] button[type="submit"]')
        ->assertSee('The demo server cannot be touched.') // The fake server of the tests
        ->assertNoJavaScriptErrors();

    $request = sentRequest($page);

    expect($request['method'])->toBe('PUT')
        ->and($request['url'])->toEndWith('/admin/server/world-addons')
        ->and(json_decode($request['body'], true))->toBe(['folder' => 'Creative island', 'addons' => ['c4d2a8e6-1b3f-4a59-8e7c-0d6b2f9a4c15']]);
});

test('the .mcaddon an admin chooses to upload is sent with the form', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $addon = sys_get_temp_dir().'/Furniture.mcaddon';
    file_put_contents($addon, 'an addon');

    $page->click('[data-upload-addon] button')
        ->assertSee('A .mcpack or .mcaddon of up to 512 MB')
        ->attach('[data-addon-upload-form] input[type="file"]', $addon)
        ->assertSeeIn('[data-addon-upload-form] [data-file-name]', 'Furniture.mcaddon');

    recordRequests($page);

    $page->click('[data-addon-upload-form] button[type="submit"]')
        ->assertNoJavaScriptErrors();

    $request = sentRequest($page);

    expect($request['method'])->toBe('POST')
        ->and($request['url'])->toEndWith('/admin/server/addons')
        ->and($request['body']['addon'])->toBe('file:Furniture.mcaddon');

    unlink($addon);
});

test('an admin moves an addon to the trash and takes one out of it', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $page->click('[data-addon]:last-child [data-trash-addon] button')
        ->assertSee('The addon Soft leaves will go to the trash')
        ->assertSee('You can restore it for 30 days')
        ->click('.p-dialog button:has-text("To the trash")')
        ->assertSee('The demo server cannot be touched.')
        ->click('[data-restore-addon] button')
        ->assertSee('The addon Old torches goes back to the addons.')
        ->click('.p-dialog button:has-text("Restore")')
        ->assertSee('The demo server cannot be touched.')
        ->assertNoJavaScriptErrors();
});

test('the rest of the users do not get what manages the server', function () {
    $this->actingAs(User::factory()->create(['role' => Roles::USER, 'language' => Languages::EN]));

    $page = visit(route('dashboard.show', absolute: false));

    $page->assertPresent('[data-backup]')
        ->assertMissing('[data-server-message]')
        ->assertMissing('[data-server-worlds]')
        ->assertMissing('[data-restore-backup]')
        ->assertMissing('[data-backup-now]')
        ->assertMissing('[data-edit-settings]')
        ->assertMissing('[data-world-trash]')
        ->assertMissing('[data-server-addons]')
        ->assertMissing('[data-addon-trash]')
        ->assertNoJavaScriptErrors();
});

test('a poll during a deploy leaves the dashboard as it is', function () {
    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);

    $this->artisan('down')->assertSuccessful();

    try {
        $page->wait(11) // A poll, every 10 seconds, gets the 503 of the maintenance
            ->assertPresent('[data-server-status]')
            ->assertDontSee('503');
    } finally {
        $this->artisan('up');
    }
});

test('the numbers are asked again when an operation in the server ends', function () {
    $operation = ServerOperation::factory()->running()->create();

    $page = visit(route('dashboard.show', absolute: false));

    expectDashboardLoaded($page);
    expect(statCards($page)[0]['value'])->toBe('1');

    User::factory()->create();
    $operation->update(['status' => UpgradeStatuses::SUCCEEDED, 'finished_at' => now()]);

    $page->wait(12); // The poll sees the operation ended, and the numbers are asked again

    expect(statCards($page)[0]['value'])->toBe('2');
});
