<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('application defaults to Indonesian locale and BPR Agra Dhana brand name', function () {
    expect(config('app.name'))->toBe('BPR Agra Dhana');
    expect(config('app.locale'))->toBe('id');
});

test('document shell renders Indonesian lang attribute and light mode without external font tags or dark scripts', function () {
    $response = get(route('login'));

    $response->assertOk();

    $html = (string) $response->getContent();

    expect($html)->toContain('<html lang="id"');
    expect($html)->toContain('color-scheme: light');
    expect($html)->not->toContain("classList.add('dark')");
    expect($html)->not->toContain('fonts.bunny.net');
});

test('handle appearance always shares light mode regardless of dark cookie', function () {
    $response = $this->withCookie('appearance', 'dark')->get(route('login'));

    $response->assertOk();
    $response->assertViewHas('appearance', 'light');
});

test('appearance settings policy page enforces staff roles and renders read only light policy', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $admin = User::factory()->admin()->create();
    $kiosk = User::factory()->lobbyDevice()->create();

    actingAs($superAdmin)
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page->component('settings/Appearance'),
        );

    actingAs($admin)
        ->get(route('appearance.edit'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page->component('settings/Appearance'),
        );

    actingAs($kiosk)
        ->get(route('appearance.edit'))
        ->assertForbidden();
});

test('bundled fonts, light tokens, and clean source scans hold for slice 1', function () {
    $expectedFonts = [
        'inter-400.woff2',
        'inter-500.woff2',
        'inter-600.woff2',
        'inter-700.woff2',
        'montserrat-700.woff2',
        'montserrat-800.woff2',
        'archivo-black-400.woff2',
        'OFL-Inter.txt',
        'OFL-Montserrat.txt',
        'OFL-ArchivoBlack.txt',
    ];

    foreach ($expectedFonts as $fontFile) {
        expect(File::exists(resource_path("fonts/{$fontFile}")))->toBeTrue();
    }

    $appCss = File::get(resource_path('css/app.css'));
    expect($appCss)->toContain('@utility bg-brand-gradient');
    expect($appCss)->toContain('--brand-red: #c8000a');
    expect($appCss)->toContain('@media (prefers-reduced-motion: reduce)');
    expect($appCss)->not->toContain('@custom-variant dark');
    expect($appCss)->not->toContain('.dark {');
    expect($appCss)->not->toContain('Instrument Sans');

    $blade = File::get(resource_path('views/app.blade.php'));
    expect($blade)->not->toContain('@fonts');
    expect($blade)->not->toContain('html.dark');

    $viteConfig = File::get(base_path('vite.config.ts'));
    expect($viteConfig)->not->toContain('bunny');
    expect($viteConfig)->not->toContain('Instrument Sans');

    $appearanceVue = File::get(resource_path('js/pages/settings/Appearance.vue'));
    expect($appearanceVue)->toContain('Tema Terang');
    expect($appearanceVue)->toContain('Aplikasi ini selalu menggunakan tema terang. Tidak ada pilihan tema gelap atau sistem.');
    expect($appearanceVue)->not->toContain('AppearanceTabs');

    expect(File::exists(resource_path('js/components/AppearanceTabs.vue')))->toBeFalse();

    $jsFiles = File::allFiles(resource_path('js'));

    foreach ($jsFiles as $file) {
        expect($file->getContents())->not->toContain('dark:');
    }
});
