<?php

use App\Enums\Languages;
use App\Models\Player;
use App\Models\User;

const PLAYER_DIALOG = '[data-pc-name="dialog"]';

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'language' => Languages::EN]);
    $this->actingAs($this->admin);
});

test('the players of the log are listed with their account, or none', function () {
    User::factory()->create(['name' => 'Grace Hopper', 'gamertag' => 'GraceGames']);
    Player::factory()->create(['name' => 'GraceGames', 'last_seen_at' => now()->subDays(2)]);
    Player::factory()->create(['name' => 'Stranger', 'last_seen_at' => now()->subDay()]);

    $page = visit(route('players.index', absolute: false));

    $page->assertSee('Players')
        ->assertSeeIn('.p-datatable-tbody', 'GraceGames')
        ->assertSeeIn('.p-datatable-tbody', 'Grace Hopper')
        ->assertSeeIn('.p-datatable-tbody', 'Stranger')
        ->assertSeeIn('.p-datatable-tbody', 'No account')
        ->assertNoJavaScriptErrors();
});

test('an admin links a player to the account they choose, which joins with their gamertag', function () {
    $grace = User::factory()->create(['name' => 'Grace Hopper']);
    $player = Player::factory()->create(['name' => 'Stranger']);

    $page = visit(route('players.index', absolute: false));

    $page->assertSee('Stranger')
        ->click(rowAction(1, 'Edit'))
        ->assertSee('Link player')
        ->type(PLAYER_DIALOG.' input[name="user_id"]', 'Grace')
        ->click('.p-autocomplete-option:has-text("Grace Hopper")')
        ->click(PLAYER_DIALOG.' button[type="submit"]')
        ->assertSee('Player updated')
        ->assertSeeIn('.p-datatable-tbody', 'Grace Hopper')
        ->assertNoJavaScriptErrors();

    expect($player->fresh()->user_id)->toBe($grace->id)
        ->and($grace->fresh()->gamertag)->toBe('Stranger');
});

test('the button of the account lists the users without searching, to choose one', function () {
    $grace = User::factory()->create(['name' => 'Grace Hopper']);
    $player = Player::factory()->create(['name' => 'Stranger']);

    $page = visit(route('players.index', absolute: false));

    $page->assertSee('Stranger')
        ->click(rowAction(1, 'Edit'))
        ->assertAttribute(PLAYER_DIALOG.' input[name="user_id"]', 'placeholder', 'Search or choose a user')
        ->click(PLAYER_DIALOG.' .p-autocomplete-dropdown')
        ->click('.p-autocomplete-option:has-text("Grace Hopper")')
        ->click(PLAYER_DIALOG.' button[type="submit"]')
        ->assertSee('Player updated')
        ->assertNoJavaScriptErrors();

    expect($player->fresh()->user_id)->toBe($grace->id);
});
