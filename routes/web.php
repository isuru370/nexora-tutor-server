<?php

use Illuminate\Support\Facades\Route;

// Teacher web panel (Blade + Tailwind CSS) comes after the mobile MVP.
Route::get('/', fn () => view('welcome'));
