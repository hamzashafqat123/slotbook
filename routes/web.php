<?php

use App\Http\Controllers\DemoController;
use Illuminate\Support\Facades\Route;

Route::get('/', DemoController::class)->name('demo');

// API docs (OpenAPI UI) are served by dedoc/scramble at /docs/api and /docs/api.json.
