<?php

namespace App\Http\Controllers;

use App\Services\SeoService;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * The public pages, for the search engines
     */
    public function show(SeoService $seoService): Response
    {
        return response()
            ->view('sitemap', ['urls' => $seoService->indexableUrls()])
            ->header('Content-Type', 'application/xml');
    }
}
