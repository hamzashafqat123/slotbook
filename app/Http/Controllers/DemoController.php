<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class DemoController extends Controller
{
    public function __invoke(): View
    {
        return view('demo', [
            'businessSlug' => config('slotbook.demo_business_slug'),
            'demoMode' => (bool) config('slotbook.demo_mode'),
        ]);
    }
}
