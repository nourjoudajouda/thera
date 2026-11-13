<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

require __DIR__.'/doctor.php';
require __DIR__.'/facility.php';
require __DIR__.'/admin.php';
