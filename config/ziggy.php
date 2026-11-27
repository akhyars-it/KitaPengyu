<?php

/*
| Ziggy route groups for the @routes directive in resources/views/app.blade.php.
|
| Guests get only the routes the public pages use, so signed-out visitors
| never receive the names and URLs of member or admin routes. Signed-in users
| get every route.
|
| The route list is written into the HTML only on a full page load. Signing in
| or out therefore answers Inertia with Inertia::location() (login, register,
| logout, account deletion), which forces a full reload so the page always
| carries the list that matches the new auth state. Google sign-in already
| returns through a full-page redirect from Google.
*/

return [
    'groups' => [
        'guest' => [
            'login',
            'register',
            'password.request',
            'password.email',
            'password.reset',
            'password.store',
            'auth.google',
        ],
        'auth' => ['*'],
    ],
];
