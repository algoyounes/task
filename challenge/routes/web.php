<?php

use App\Http\Controllers\ShowProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/profiles/{username}', ShowProfileController::class);
