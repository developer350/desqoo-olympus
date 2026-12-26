<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the authenticated production dashboard.
     */
    public function __invoke(Request $request): Response
    {
        // Web Crypto history encryption requires a secure context (HTTPS).
        if ($request->isSecure()) {
            Inertia::encryptHistory();
        }

        return Inertia::render('Dashboard/Index');
    }
}
