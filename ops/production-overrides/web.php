<?php

use Illuminate\Support\Facades\Route;
use Inovector\Mixpost\Util;

if (Util::corePath()) {
    Route::get('/', fn () => config('app.name') === 'X Social'
        ? redirect()->route('mixpost.login')
        : view('home'));
}
