<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Services\Search\SerperReferenceSearcher;
use Inertia\Inertia;
use Inertia\Response;

/** The Search module: keyword search across news articles and social platforms. */
class SearchController extends Controller
{
    public function index(SerperReferenceSearcher $searcher): Response
    {
        return Inertia::render('search', [
            'configured' => $searcher->isConfigured(),
        ]);
    }
}
