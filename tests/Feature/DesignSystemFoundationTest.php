<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\withCookie;

test('application defaults to Indonesian locale and BPR Agra Dhana brand name', function () {
    expect(config('app.name'))->toBe('BPR Agra Dhana');
    expect(config('app.locale'))->toBe('id');
});

// Covers AC-2 and AC-3.
test('both env examples keep the Indonesian locale and brand name for builds', function () {
    $envFiles = ['.env.example', '.env.docker.example'];

    foreach ($envFiles as $envFile) {
        $contents = File::get(base_path($envFile));

        expect($contents)
            ->toContain('APP_NAME="BPR Agra Dhana"')
            ->toContain('APP_LOCALE=id')
            ->toContain('VITE_APP_NAME="${APP_NAME}"')
            ->not->toContain('STITCH_API_KEY');
    }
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
    $response = withCookie('appearance', 'dark')->get(route('login'));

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

// Covers AC-1.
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

    $woff2Fonts = [
        'inter-400.woff2',
        'inter-500.woff2',
        'inter-600.woff2',
        'inter-700.woff2',
        'montserrat-700.woff2',
        'montserrat-800.woff2',
        'archivo-black-400.woff2',
    ];

    $appCss = File::get(resource_path('css/app.css'));

    expect(substr_count($appCss, '@font-face'))->toBe(count($woff2Fonts));

    foreach ($woff2Fonts as $woff2Font) {
        expect($appCss)->toContain("url('../fonts/{$woff2Font}') format('woff2')");
    }

    expect($appCss)
        ->toContain('--font-sans: Inter, ui-sans-serif, system-ui, sans-serif')
        ->toContain("--font-display: Archivo Black, 'Arial Black', sans-serif")
        ->toContain('--font-label: Montserrat, Inter, sans-serif')
        ->toContain('@utility bg-brand-gradient');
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

    from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'email' => 'Email atau kata sandi yang Anda masukkan tidak sesuai.',
        ]);

    assertGuest();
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

// Covers AC-6.
test('auth, settings, and shared components keep the pinned Indonesian copy', function (string $componentPath, array $pinnedCopy) {
    $component = File::get(resource_path("js/{$componentPath}"));

    foreach ($pinnedCopy as $copy) {
        expect($component)->toContain($copy);
    }
})->with([
    'login page' => [
        'pages/auth/Login.vue',
        [
            'Masuk ke akun Anda',
            'Masukkan email dan kata sandi Anda untuk melanjutkan.',
            'Kata Sandi',
            'Ingat saya',
            'Masuk',
        ],
    ],
    'confirm password page' => [
        'pages/auth/ConfirmPassword.vue',
        [
            'Konfirmasi Kata Sandi',
            'Area aplikasi ini dilindungi. Konfirmasi kata sandi Anda sebelum melanjutkan.',
            'Kata Sandi',
        ],
    ],
    'two factor challenge page' => [
        'pages/auth/TwoFactorChallenge.vue',
        [
            'Autentikasi Dua Faktor',
            'Kode Pemulihan',
            'Kode Autentikasi',
            'Konfirmasi akses ke akun Anda dengan memasukkan salah satu kode pemulihan darurat.',
            'Masukkan kode autentikasi dari aplikasi autentikator Anda.',
            'Masukkan kode pemulihan',
            'masuk menggunakan kode autentikasi',
            'masuk menggunakan kode pemulihan',
        ],
    ],
    'profile settings page' => [
        'pages/settings/Profile.vue',
        [
            'Pengaturan Profil',
            'Perbarui nama tampilan akun Anda.',
            'Nama lengkap',
            'Simpan',
        ],
    ],
    'security settings page' => [
        'pages/settings/Security.vue',
        [
            'Pengaturan Keamanan',
            'Perbarui Kata Sandi',
            'Gunakan kata sandi yang panjang dan acak agar akun Anda tetap aman.',
            'Kata Sandi Saat Ini',
            'Kata Sandi Baru',
            'Konfirmasi Kata Sandi Baru',
            'Simpan',
        ],
    ],
    'manage two factor component' => [
        'components/ManageTwoFactor.vue',
        [
            'Autentikasi Dua Faktor',
            'Kelola pengaturan autentikasi dua faktor akun Anda.',
            'Saat autentikasi dua faktor aktif, Anda akan diminta memasukkan',
            'Lanjutkan pengaturan',
            'Aktifkan 2FA',
            'Nonaktifkan 2FA',
            'Anda akan diminta memasukkan PIN acak yang aman ketika masuk.',
            'PIN dapat diambil dari aplikasi TOTP di',
        ],
    ],
    'two factor setup modal' => [
        'components/TwoFactorSetupModal.vue',
        [
            'Autentikasi dua faktor aktif',
            'Autentikasi dua faktor kini aktif. Pindai kode QR atau masukkan kunci pengaturan di aplikasi autentikator Anda.',
            'Verifikasi kode autentikasi',
            'Masukkan 6 digit kode dari aplikasi autentikator Anda',
            'Aktifkan autentikasi dua faktor',
            'Untuk menyelesaikan aktivasi, pindai kode QR atau masukkan kunci pengaturan di aplikasi autentikator Anda.',
            'atau masukkan kode secara manual',
            'Salin kode pengaturan',
            'Kode pengaturan disalin',
            'Kembali',
            'Konfirmasi',
        ],
    ],
    'two factor recovery codes component' => [
        'components/TwoFactorRecoveryCodes.vue',
        [
            'Kode pemulihan',
            'Kode pemulihan membantu Anda mengakses kembali akun bila',
            'perangkat 2FA hilang. Simpan di pengelola kata sandi yang aman.',
            'Sembunyikan',
            'Tampilkan',
            'Buat ulang kode',
            'Setiap kode pemulihan hanya dapat dipakai sekali dan',
            'akan dihapus setelah digunakan. Jika perlu kode baru,',
        ],
    ],
    'shared alert error component' => [
        'components/AlertError.vue',
        [
            'Terjadi kesalahan.',
        ],
    ],
]);

// Covers AC-6.
test('framework auth, password, and validation messages resolve in Indonesian', function () {
    expect(__('auth.failed'))->toBe('Email atau kata sandi yang Anda masukkan tidak sesuai.');
    expect(__('auth.password'))->toBe('Kata sandi yang Anda masukkan salah.');
    expect(__('validation.required', ['attribute' => 'nama']))->toBe('Kolom nama wajib diisi.');
    expect(__('validation.confirmed', ['attribute' => 'kata sandi']))->toBe('Konfirmasi kata sandi tidak cocok.');
    expect(__('validation.current_password'))->toBe('Kata sandi yang Anda masukkan salah.');
    expect(__('validation.attributes.name'))->toBe('nama');
    expect(__('passwords.reset'))->toBe('Kata sandi Anda telah diatur ulang.');
    expect(__('passwords.token'))->toBe('Token pengaturan ulang kata sandi tidak valid.');
    expect(__('messages.profile.updated'))->toBe('Profil berhasil diperbarui.');
    expect(__('messages.password.updated'))->toBe('Kata sandi berhasil diperbarui.');
    expect(__('The provided password was incorrect.'))->toBe('Kata sandi yang Anda masukkan salah.');
    expect(__('The provided two factor authentication code was invalid.'))->toBe('Kode autentikasi dua faktor yang Anda masukkan tidak valid.');
    expect(__('The provided two factor recovery code was invalid.'))->toBe('Kode pemulihan dua faktor yang Anda masukkan tidak valid.');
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

// Covers AC-5.
test('kiosk page renders its own content while KioskLayout owns the chrome', function () {
    $kiosk = actingAsLobbyDevice();

    actingAs($kiosk)
        ->get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('kiosk/ReceiptGenerator')
                ->where('kiosk.heartbeat_seconds', config('bpr.kiosk.heartbeat_seconds'))
                ->where('kiosk.exit_clicks', config('bpr.kiosk.exit_clicks'))
                ->where('kiosk.exit_click_window_ms', config('bpr.kiosk.exit_click_window_ms')),
        );

    $receiptGeneratorVue = File::get(resource_path('js/pages/kiosk/ReceiptGenerator.vue'));
    $receiptGeneratorComposable = File::get(resource_path('js/composables/useKioskReceiptGenerator.ts'));
    $kioskEntryPanelVue = File::get(resource_path('js/components/kiosk/KioskEntryPanel.vue'));
    $kioskVerifiedSummaryVue = File::get(resource_path('js/components/kiosk/KioskVerifiedSummary.vue'));

    expect($receiptGeneratorVue)
        ->toContain('useKioskReceiptGenerator')
        ->toContain('Kios Layanan Slip Transaksi')
        ->toContain('KioskEntryPanel')
        ->toContain('KioskVerifiedSummary');

    expect($kioskEntryPanelVue)->toContain('Pindai QR nasabah');
    expect($kioskVerifiedSummaryVue)->toContain('Ringkasan nasabah');

    expect($receiptGeneratorComposable)->toContain('Verifikasi PIN');
    expect($receiptGeneratorVue)->not->toContain('AppLayout');
    expect($receiptGeneratorVue)->not->toContain('AppSidebar');
    expect($receiptGeneratorVue)->not->toContain('KioskLayout');
    expect($receiptGeneratorVue)->not->toContain('kiosk-logout-button');

    $kioskLayoutVue = File::get(resource_path('js/layouts/KioskLayout.vue'));

    expect($kioskLayoutVue)
        ->toContain('AppLogo')
        ->toContain('KioskFullscreenGate')
        ->toContain('KioskSessionEndedOverlay')
        ->toContain('KioskExitHotspot')
        ->toContain('KioskExitDialog')
        ->toContain('useKioskHeartbeat')
        ->toContain(':inert="!isFullscreen || sessionEnded"')
        ->toContain('id="status"')
        ->toContain('pointer-events-none')
        ->toContain('bottom-0 left-0 z-40')
        ->toContain('Terminal layanan nasabah');
    expect($kioskLayoutVue)
        ->toMatch('/<header\b[^>]*select-none/')
        ->toMatch('/<footer\b[^>]*select-none/');
    expect($kioskLayoutVue)->not->toMatch('/<main\b[^>]*select-none/');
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
        ->not->toContain('outline-offset')
        ->toContain('cursor: pointer')
        ->toContain('cursor: not-allowed');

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
        ->toContain('group-data-[collapsible=icon]:size-8!')
        ->toContain('default: "h-11 text-sm"');

    $sidebarTriggerVue = File::get(resource_path('js/components/ui/sidebar/SidebarTrigger.vue'));

    expect($sidebarTriggerVue)
        ->toContain('h-11 w-11')
        ->toContain('Buka atau tutup sidebar');

    $dropdownMenuItemVue = File::get(resource_path('js/components/ui/dropdown-menu/DropdownMenuItem.vue'));

    expect($dropdownMenuItemVue)->toContain('min-h-11');

    $breadcrumbVue = File::get(resource_path('js/components/ui/breadcrumb/Breadcrumb.vue'));

    expect($breadcrumbVue)->toContain('Navigasi halaman');

    $breadcrumbLinkVue = File::get(resource_path('js/components/ui/breadcrumb/BreadcrumbLink.vue'));

    expect($breadcrumbLinkVue)->toContain('min-h-11 min-w-11');

    foreach (
        [
            'js/components/ui/dialog/DialogContent.vue',
            'js/components/ui/dialog/DialogScrollContent.vue',
            'js/components/ui/sheet/SheetContent.vue',
        ] as $overlayPath
    ) {
        $overlay = File::get(resource_path($overlayPath));

        expect($overlay)
            ->toContain('min-h-11 min-w-11')
            ->toContain('Tutup');
    }

    $inputErrorVue = File::get(resource_path('js/components/InputError.vue'));

    expect($inputErrorVue)
        ->toContain('text-danger')
        ->not->toContain('text-red-600');

    $spinnerVue = File::get(resource_path('js/components/ui/spinner/Spinner.vue'));

    expect($spinnerVue)->toContain('Memuat');
});

test('shared sidebar and scroll dialog screen reader labels are Indonesian', function () {
    $sidebarVue = File::get(resource_path('js/components/ui/sidebar/Sidebar.vue'));

    expect($sidebarVue)
        ->toContain('Panel navigasi')
        ->toContain('Menampilkan navigasi seluler.')
        ->not->toContain('Displays the mobile sidebar.');

    $dialogScrollContentVue = File::get(resource_path('js/components/ui/dialog/DialogScrollContent.vue'));

    expect($dialogScrollContentVue)
        ->toContain('>Tutup<')
        ->not->toContain('>Close<');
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
        'Displays the mobile sidebar.',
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
