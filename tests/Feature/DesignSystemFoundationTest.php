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

test('invalid login returns the pinned Indonesian authentication failure message', function () {
    $user = User::factory()->create();

    $this->from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'email' => 'Email atau kata sandi yang Anda masukkan tidak sesuai.',
        ]);

    $this->assertGuest();
});

test('profile update validation returns the pinned Indonesian message', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), ['name' => ''])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors([
            'name' => 'Kolom nama wajib diisi.',
        ]);
});

test('dashboard renders the Beranda component with the pinned readiness copy', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page->component('Dashboard'),
        );

    $dashboardVue = File::get(resource_path('js/pages/Dashboard.vue'));

    expect($dashboardVue)
        ->toContain('Beranda')
        ->toContain('Selamat datang,')
        ->toContain('Anda masuk sebagai')
        ->toContain('Siap melayani transaksi nasabah.');
    expect($dashboardVue)->not->toContain('console.log');
    expect($dashboardVue)->not->toContain('PlaceholderPattern');
});

test('kiosk page renders its own content while KioskLayout owns the chrome', function () {
    $kiosk = User::factory()->lobbyDevice()->create();

    actingAs($kiosk)
        ->get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page->component('kiosk/ReceiptGenerator'),
        );

    $receiptGeneratorVue = File::get(resource_path('js/pages/kiosk/ReceiptGenerator.vue'));

    expect($receiptGeneratorVue)
        ->toContain('Kios Layanan Slip Transaksi')
        ->toContain('Cetak Slip Transaksi')
        ->toContain('Mode Kios Aktif')
        ->toContain('Verifikasi PIN');
    expect($receiptGeneratorVue)->not->toContain('AppLayout');
    expect($receiptGeneratorVue)->not->toContain('AppSidebar');
    expect($receiptGeneratorVue)->not->toContain('KioskLayout');
    expect($receiptGeneratorVue)->not->toContain('kiosk-logout-button');

    $kioskLayoutVue = File::get(resource_path('js/layouts/KioskLayout.vue'));

    expect($kioskLayoutVue)
        ->toContain('AppLogo')
        ->toContain('data-test="kiosk-logout-button"')
        ->toContain('TODO(feature-9)')
        ->toContain('router.flushAll()')
        ->toContain('method="post"')
        ->toContain('min-h-14 min-w-14')
        ->toContain('id="status"')
        ->toContain('pointer-events-none')
        ->toContain('Terminal layanan nasabah');
    expect($kioskLayoutVue)->not->toContain('AppLayout');
    expect($kioskLayoutVue)->not->toContain('AppSidebar');
    expect($kioskLayoutVue)->not->toContain('UserMenuContent');
    expect($kioskLayoutVue)->not->toContain('settings/');

    $layoutResolverTs = File::get(resource_path('js/lib/layoutResolver.ts'));

    expect($layoutResolverTs)->toContain('KioskLayout');
});

test('brand identity, sidebar, and settings navigation match the Indonesian shell contract', function () {
    $appLogoIconVue = File::get(resource_path('js/components/AppLogoIcon.vue'));

    expect($appLogoIconVue)
        ->toContain('stroke="currentColor"')
        ->toContain('aria-hidden="true"')
        ->toContain('focusable="false"');

    $appLogoVue = File::get(resource_path('js/components/AppLogo.vue'));

    expect($appLogoVue)
        ->toContain('BPR Agra Dhana')
        ->toContain('font-display');

    $appTs = File::get(resource_path('js/app.ts'));

    expect($appTs)
        ->toContain('BPR Agra Dhana')
        ->toContain('#C8000A');

    $appSidebarVue = File::get(resource_path('js/components/AppSidebar.vue'));

    expect($appSidebarVue)
        ->toContain("title: 'Beranda'")
        ->toContain("title: 'Pengaturan'")
        ->toContain('dashboard()')
        ->toContain('editProfile()');
    expect($appSidebarVue)->not->toContain('Repository');
    expect($appSidebarVue)->not->toContain('Documentation');

    $navMainVue = File::get(resource_path('js/components/NavMain.vue'));
    expect($navMainVue)->toContain('Menu');

    $settingsLayoutVue = File::get(resource_path('js/layouts/settings/Layout.vue'));

    expect($settingsLayoutVue)
        ->toContain("title: 'Profil'")
        ->toContain("title: 'Keamanan'")
        ->toContain('aria-label="Pengaturan"')
        ->toContain('Kelola profil dan keamanan akun Anda')
        ->toContain('min-h-11 w-full justify-start');
    expect($settingsLayoutVue)->not->toContain('Tampilan');

    $authSimpleLayoutVue = File::get(resource_path('js/layouts/auth/AuthSimpleLayout.vue'));

    expect($authSimpleLayoutVue)
        ->toContain('AppLogo')
        ->toContain('max-w-sm')
        ->toContain('Layanan internal BPR Agra Dhana');

    $userMenuContentVue = File::get(resource_path('js/components/UserMenuContent.vue'));

    expect($userMenuContentVue)
        ->toContain('Pengaturan')
        ->toContain('Keluar')
        ->toContain('data-test="logout-button"');

    $appSidebarHeaderVue = File::get(resource_path('js/components/AppSidebarHeader.vue'));

    expect($appSidebarHeaderVue)->toContain('Breadcrumbs');
});

test('touch targets, password toggle, and focus overrides satisfy the accessibility contract', function () {
    $appCss = File::get(resource_path('css/app.css'));

    expect($appCss)
        ->toContain('outline: 2px solid var(--color-brand-orange) !important')
        ->toContain('outline-offset: 2px !important');

    $passwordInputVue = File::get(resource_path('js/components/PasswordInput.vue'));

    expect($passwordInputVue)
        ->toContain('Tampilkan kata sandi')
        ->toContain('Sembunyikan kata sandi')
        ->toContain('min-h-11 min-w-11');
    expect($passwordInputVue)->not->toContain('tabindex="-1"');

    $buttonIndexTs = File::get(resource_path('js/components/ui/button/index.ts'));

    expect($buttonIndexTs)
        ->toContain('"default": "h-11 px-4 py-2 has-[>svg]:px-3"')
        ->toContain('"icon": "size-11"');

    $inputVue = File::get(resource_path('js/components/ui/input/Input.vue'));

    expect($inputVue)->toContain('border-input h-11 w-full');

    $sidebarIndexTs = File::get(resource_path('js/components/ui/sidebar/index.ts'));

    expect($sidebarIndexTs)
        ->toContain('group-data-[collapsible=icon]:size-11!')
        ->toContain('default: "h-11 text-sm"');

    $sidebarTriggerVue = File::get(resource_path('js/components/ui/sidebar/SidebarTrigger.vue'));

    expect($sidebarTriggerVue)
        ->toContain('h-11 w-11')
        ->toContain('Buka atau tutup sidebar');

    $dropdownMenuItemVue = File::get(resource_path('js/components/ui/dropdown-menu/DropdownMenuItem.vue'));

    expect($dropdownMenuItemVue)->toContain('min-h-11');

    $breadcrumbVue = File::get(resource_path('js/components/ui/breadcrumb/Breadcrumb.vue'));

    expect($breadcrumbVue)->toContain('Navigasi halaman');

    $spinnerVue = File::get(resource_path('js/components/ui/spinner/Spinner.vue'));

    expect($spinnerVue)->toContain('Memuat');
});

test('removed starter kit files and English leftovers stay gone for slices 2 to 4', function () {
    expect(File::exists(resource_path('js/components/NavFooter.vue')))->toBeFalse();
    expect(File::exists(resource_path('js/components/AppHeader.vue')))->toBeFalse();
    expect(File::exists(resource_path('js/layouts/app/AppHeaderLayout.vue')))->toBeFalse();

    $englishLeftovers = [
        'header-actions',
        'Tampilan',
        'Repository',
        'Documentation',
        'AppHeader',
        'NavFooter',
    ];

    foreach (File::allFiles(resource_path('js')) as $file) {
        if (str_ends_with($file->getFilename(), '.test.ts')) {
            continue;
        }

        $contents = $file->getContents();

        foreach ($englishLeftovers as $leftover) {
            expect($contents)->not->toContain($leftover);
        }
    }
});
