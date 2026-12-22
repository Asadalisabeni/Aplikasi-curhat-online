<?php

use App\Modules\Consent\Http\Controllers\PolicyController;
use Illuminate\Support\Facades\Route;

Route::get('policies', PolicyController::class)->middleware('throttle:60,1');
