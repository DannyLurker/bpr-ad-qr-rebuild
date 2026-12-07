<?php

use function Pest\Laravel\call;

test('closed authentication endpoints are not found', function (string $method, string $uri) {
    call($method, $uri)->assertNotFound();
})->with([
    'registration screen' => ['GET', '/register'],
    'registration store' => ['POST', '/register'],
    'forgot password screen' => ['GET', '/forgot-password'],
    'forgot password store' => ['POST', '/forgot-password'],
    'reset password screen' => ['GET', '/reset-password/example-token'],
    'reset password store' => ['POST', '/reset-password'],
    'email verification notice' => ['GET', '/email/verify'],
    'email verification link' => ['GET', '/email/verify/1/example-hash'],
    'email verification notification' => ['POST', '/email/verification-notification'],
]);
