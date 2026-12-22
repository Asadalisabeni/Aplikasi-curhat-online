<?php

use App\Modules\Settings\Http\Controllers\BootstrapController;
use Illuminate\Support\Facades\Route;

Route::get('config/bootstrap', BootstrapController::class)->middleware('throttle:60,1');
