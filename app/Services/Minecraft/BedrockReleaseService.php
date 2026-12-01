<?php

namespace App\Services\Minecraft;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The releases of the Bedrock dedicated server, as minecraft.net publishes them: the latest one comes from the
 * endpoint its download page uses, so there is no need to read the page nor to copy its link by hand.
 *
 * @phpstan-type Release array{version: string, url: string}
 */
class BedrockReleaseService
{
    public const string CACHE_KEY = 'minecraft.latest_release';

    /**
     * The latest release for Linux, kept for config('minecraft.release_ttl'). Null when minecraft.net does not tell
     * it: nothing is kept then, so it is asked again the next time.
     *
     * @return Release|null
     */
    public function latest(): ?array
    {
        /** @var Release|null $cached */
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached) {
            return $cached;
        }

        $release = $this->fetchLatest();

        if ($release) {
            Cache::put(self::CACHE_KEY, $release, config()->integer('minecraft.release_ttl'));
        }

        return $release;
    }

    /**
     * Whether $version is newer than $installed. The server tells only three parts of its version (1.26.52), and a
     * release has four (1.26.52.3): only the parts both have are compared then, so a hotfix of the same version
     * cannot be told apart.
     */
    public function isNewer(string $version, string $installed): bool
    {
        $installedParts = explode('.', $installed);
        $versionParts = array_slice(explode('.', $version), 0, count($installedParts));

        return version_compare(implode('.', $versionParts), $installed, '>');
    }

    /**
     * The version of a release, from the name of its file (bedrock-server-1.26.66.1.zip).
     */
    public function versionOf(string $url): ?string
    {
        return preg_match('/bedrock-server-([\d.]+)\.zip$/', $url, $matches) ? $matches[1] : null;
    }

    /**
     * @return Release|null
     */
    private function fetchLatest(): ?array
    {
        try {
            $links = Http::acceptJson()
                ->timeout(10)
                ->get(config()->string('minecraft.releases_url'))
                ->throw()
                ->json('result.links');
        } catch (Throwable $exception) { // Whatever goes wrong, the latest release is just not known
            Log::warning('The latest Bedrock release could not be read', ['exception' => $exception->getMessage()]);

            return null;
        }

        $url = collect(is_array($links) ? $links : [])
            ->firstWhere('downloadType', config()->string('minecraft.release_type'))['downloadUrl'] ?? null;

        if (! is_string($url)) {
            return null;
        }

        $version = $this->versionOf($url);

        return $version ? ['version' => $version, 'url' => $url] : null;
    }
}
