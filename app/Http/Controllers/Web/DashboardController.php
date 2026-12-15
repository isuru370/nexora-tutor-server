<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\Dashboard;
use Illuminate\View\View;

/** Tutor home: today's classes, numbers, quick buttons. */
class DashboardController extends Controller
{
    public function __invoke(Dashboard $dashboard): View
    {
        return view('dashboard.index', $dashboard->data());
    }
}
