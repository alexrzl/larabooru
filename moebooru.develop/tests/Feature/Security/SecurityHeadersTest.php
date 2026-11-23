<?php

use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Dev-Фаза 9.3 — заголовки безопасности (CSP, HSTS, X-Frame-Options …).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('security headers are present on web responses', function () {
    $response = $this->get('/login')->assertOk();

    expect($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('Permissions-Policy'))->toContain('camera=()');
});

test('the csp covers the main directives', function () {
    $csp = (string) $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain("frame-ancestors 'self'")
        ->and($csp)->toContain("img-src 'self' data: blob:")
        ->and($csp)->toContain("form-action 'self'");
});

test('hsts is only sent over https in production', function () {
    // testing-окружение: HSTS не отправляем даже по HTTPS.
    $secure = $this->withServerVariables(['HTTPS' => 'on'])->get('/login')->assertOk();
    expect($secure->headers->get('Strict-Transport-Security'))->toBeNull();

    // http-запрос — заголовка нет.
    expect($this->get('/login')->assertOk()->headers->get('Strict-Transport-Security'))->toBeNull();
});

test('csp can be switched to report-only mode', function () {
    config(['security.csp.report_only' => true]);

    $response = $this->get('/login')->assertOk();

    expect($response->headers->get('Content-Security-Policy-Report-Only'))->not->toBeNull()
        ->and($response->headers->get('Content-Security-Policy'))->toBeNull();
});
