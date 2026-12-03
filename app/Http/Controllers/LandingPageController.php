<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\View\View;

/**
 * The public landing page at the root URL (ADR-35). Guests only; signed-in users go to their dashboard.
 */
class LandingPageController extends Controller
{
    public function __invoke(): View
    {
        return view('welcome', [
            'plans' => Plan::query()->ordered()->get(),
        ]);
    }
}
