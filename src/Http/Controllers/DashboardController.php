<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Http\Controllers;

use Illuminate\Contracts\View\View;

class DashboardController
{
    /**
     * Display the main LogLens dashboard.
     */
    public function index(): View
    {
        return view('log-lens::dashboard');
    }
}
