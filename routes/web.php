<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\Sso\Button\SignInButton;
use UAMSWeb\Aether\Sso\SignIn\StartSignIn;

// Register nothing while single sign-on is off
if (config('aether-sso.enabled') !== true) {
    return;
}

// Start a sign-in; the sign-in button on the front end and the Control Panel login page leads here
Route::get('sso/login', StartSignIn::class)->name(SignInButton::ROUTE);
