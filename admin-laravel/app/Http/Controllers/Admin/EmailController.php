<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class EmailController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Email/Index', [
            'webmailUrl' => '/webmail/',
            'themeCssUrl' => route('admin.email.theme'),
        ]);
    }

    public function themeCss(): HttpResponse
    {
        $path = resource_path('css/snappymail_theme.css');
        $css = is_file($path) ? (string) file_get_contents($path) : '';

        return response($css, 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
