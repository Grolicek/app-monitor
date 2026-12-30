<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::fallback(fn () => view('app'))
    ->where('fallbackPlaceholder', '^(?!(?:api|auth|build|export|up|user)(?:/|$)).*$');
