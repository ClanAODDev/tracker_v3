<?php

use App\Http\Controllers\AwardImageController;
use Illuminate\Support\Facades\Route;

Route::controller(AwardImageController::class)
    ->where(['identifier' => '[0-9]+(-[^/]+)?'])
    ->group(function () {
        Route::get('members/{identifier}/my-awards.png', 'awards');
        Route::get('members/{identifier}/my-awards-transparent.png', 'transparent');
        Route::get('members/{identifier}/my-awards-cluster.png', 'cluster');
    });
