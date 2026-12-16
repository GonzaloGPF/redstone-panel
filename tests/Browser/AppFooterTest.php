<?php

test('the footer shows the name of the app from the configuration', function () {
    config(['app.name' => 'Acme Panel']);

    $page = visit('/');

    $page->assertSee(__('labels.tagline'))
        ->assertNoJavaScriptErrors();

    expect($page->script("[...document.querySelectorAll('.p-menubar')].at(-1).textContent.trim()"))
        ->toContain('Acme Panel')
        ->not->toContain('RedstonePanel');
});

test('the footer has a link to download minecraft that opens in a new tab', function () {
    $page = visit('/');

    $page->assertNoJavaScriptErrors();

    $link = json_decode($page->script("(() => {
        const link = document.querySelector('.p-menubar a[href=\"https://www.minecraft.net/en-us/download\"]');
        if (! link) return null;

        return JSON.stringify({ target: link.target, rel: link.rel, hasImage: !!link.querySelector('img') });
    })()"), true);

    expect($link)
        ->not->toBeNull()
        ->and($link['target'])->toBe('_blank')
        ->and($link['rel'])->toContain('noopener')
        ->and($link['hasImage'])->toBeTrue();
});
