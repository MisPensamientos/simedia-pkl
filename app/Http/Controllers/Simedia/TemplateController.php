<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Services\Cache\SimediaCache;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function index(Request $request, DefaultTemplateSeeder $seeder, SimediaCache $cache): Response
    {
        $seeder->ensureSeededFor($request->user());

        return Inertia::render('templates', [
            'customTemplates' => $cache->templatesRecent($request->user()->id),
        ]);
    }
}
