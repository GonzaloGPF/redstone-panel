<?php

use App\Services\Minecraft\BedrockReleaseService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->releases = app(BedrockReleaseService::class);
});

it('reads the latest release for Linux from the links of minecraft.net', function () {
    fakeLatestRelease('1.26.66.1');

    expect($this->releases->latest())->toBe([
        'version' => '1.26.66.1',
        'url' => 'https://www.minecraft.net/bedrockdedicatedserver/bin-linux/bedrock-server-1.26.66.1.zip',
    ]);
});

it('asks minecraft.net once in a while, not on every page', function () {
    fakeLatestRelease();

    $this->releases->latest();
    $this->releases->latest();

    Http::assertSentCount(1);
});

it('does not know the latest release when minecraft.net fails, and asks again the next time', function () {
    Http::fake(['net-secondary.web.minecraft-services.net/*' => Http::sequence()
        ->push('Service unavailable', 503)
        ->push(['result' => ['links' => [['downloadType' => 'serverBedrockLinux', 'downloadUrl' => 'https://www.minecraft.net/bedrockdedicatedserver/bin-linux/bedrock-server-1.26.70.1.zip']]]]),
    ]);

    expect($this->releases->latest())->toBeNull()
        ->and($this->releases->latest()['version'])->toBe('1.26.70.1');
});

it('does not know the latest release when the links have no server for Linux', function (array $links) {
    Http::fake(['net-secondary.web.minecraft-services.net/*' => Http::response(['result' => ['links' => $links]])]);

    expect($this->releases->latest())->toBeNull();
})->with([
    'no links' => [[]],
    'only Windows' => [[['downloadType' => 'serverBedrockWindows', 'downloadUrl' => 'https://www.minecraft.net/bedrockdedicatedserver/bin-win/bedrock-server-1.26.66.1.zip']]],
    'a file without version' => [[['downloadType' => 'serverBedrockLinux', 'downloadUrl' => 'https://www.minecraft.net/server.zip']]],
]);

it('compares the versions by the parts the installed one has', function (string $version, string $installed, bool $newer) {
    expect($this->releases->isNewer($version, $installed))->toBe($newer);
})->with([
    'a newer minor' => ['1.26.66.1', '1.26.52', true],
    'a newer major' => ['2.0.0.1', '1.26.52', true],
    'the same three parts' => ['1.26.52.3', '1.26.52', false],
    'an older one' => ['1.26.50.1', '1.26.52', false],
    'a hotfix of the four parts' => ['1.26.52.4', '1.26.52.3', true],
    'the same four parts' => ['1.26.52.3', '1.26.52.3', false],
    'numbers, not text' => ['1.26.100.1', '1.26.99', true],
]);
