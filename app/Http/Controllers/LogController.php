<?php

namespace App\Http\Controllers;

use App\Enums\LogLevels;
use App\Enums\LogSources;
use App\Http\Requests\LogRequest;
use App\Services\LogViewerService;
use Inertia\Inertia;
use Inertia\Response;

class LogController extends Controller
{
    /**
     * The last entries of the log of the server or of the panel, for the admins, deferred, as the page polls them.
     * The lines of a file are not entities of the database, so they are not behind the Filter System: the search and
     * the level are filtered here, on the end of the file.
     */
    public function show(LogRequest $request, LogViewerService $logs): Response
    {
        $source = $request->enum('source', LogSources::class) ?? LogSources::SERVER;
        $search = $request->string('search')->trim()->value() ?: null;
        $level = $request->enum('level', LogLevels::class);

        return Inertia::render('Logs/LogPage', [
            'filters' => ['source' => $source->value, 'search' => $search, 'level' => $level?->value],
            'log' => Inertia::defer(fn () => $logs->entries($source, $search, $level)),
        ]);
    }
}
