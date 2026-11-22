<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\Template;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function index(Request $request, DefaultTemplateSeeder $seeder): Response
    {
        $seeder->ensureSeededFor($request->user());

        $templates = Template::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('templates', [
            'customTemplates' => TemplateResource::collection($templates)->resolve(),
        ]);
    }
}
