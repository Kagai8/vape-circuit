<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Services\Content\ContentLinkChecker;
use Inertia\Inertia;
use Inertia\Response;

class LinkController extends Controller
{
    public function index(ContentLinkChecker $checker): Response
    {
        return Inertia::render('admin/content/links', [
            'report' => $checker->report(),
            'refresh_url' => route('admin.content.links.index'),
        ]);
    }
}
