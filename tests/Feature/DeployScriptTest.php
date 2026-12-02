<?php

use Symfony\Component\Process\Process;

/**
 * The steps of `composer deploy`, the way a new version reaches the VPS.
 *
 * @return list<string>
 */
function deploySteps(): array
{
    return json_decode((string) file_get_contents(base_path('composer.json')), true)['scripts']['deploy'];
}

it('deploys without the dependencies of development, builds, migrates and caches', function () {
    expect(deploySteps())->toContain(
        '@composer install --no-dev --optimize-autoloader --no-interaction',
        'yarn build',
        '@php artisan migrate --force',
        '@php artisan optimize',
    );
});

it('restarts the queue worker and the SSR server, also when the SSR server is not running yet', function () {
    expect(deploySteps())->toContain('@php artisan queue:restart', '@php artisan inertia:stop-ssr --graceful')
        ->and(array_search('@php artisan optimize', deploySteps(), true))->toBeLessThan(array_search('@php artisan queue:restart', deploySteps(), true));
});

it('runs only commands that exist', function () {
    $commands = array_keys(Artisan::all());

    collect(deploySteps())
        ->filter(fn (string $step) => str_starts_with($step, '@php artisan '))
        ->map(fn (string $step) => explode(' ', $step)[2])
        ->each(fn (string $command) => expect($commands)->toContain($command));
});

it('does not run the install scripts of development (git hooks, the browser of the tests)', function () {
    expect(deploySteps())->toContain('yarn install --frozen-lockfile --ignore-scripts');
});

it('deploys the commit being deployed, from the folder of the app, with a valid script', function () {
    $script = (string) file_get_contents(base_path('deploy.sh'));

    expect($script)->toContain('git reset --hard origin/master', 'deploy --no-interaction', 'artisan down', 'artisan up', 'flock')
        ->and((new Process(['bash', '-n', base_path('deploy.sh')]))->run())->toBe(0);
});

it('deploys only from pushes to master, once the tests pass, without being cancelled by the next push', function () {
    $workflow = (string) file_get_contents(base_path('.github/workflows/tests.yml'));

    expect($workflow)->toContain(
        'name: Run Tests & Deploy',
        "cancel-in-progress: \${{ github.event_name == 'pull_request' }}",
        'needs: tests',
        "if: github.event_name == 'push' && github.ref == 'refs/heads/master'",
        'StrictHostKeyChecking=yes',
    );
});
