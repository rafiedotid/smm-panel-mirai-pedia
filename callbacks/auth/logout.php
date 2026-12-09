<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (Auth::check()) {
    logUser((int) Auth::id(), 'logout');
}
Auth::logout();
redirect('/auth/login.php');