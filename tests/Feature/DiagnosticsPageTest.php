<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders the Super Admin diagnostics page without writing an audit row', function () {
    actingAs(User::factory()->superAdmin()->create());

    $response = get(route('diagnostics.index'));

    $response
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('diagnostics/Index')
        );

    expect(ActivityLog::query()->count())->toBe(0);
});

it('redirects guests and forced password accounts before rendering diagnostics', function () {
    get(route('diagnostics.index'))->assertRedirect(route('login'));

    actingAs(User::factory()->superAdmin()->mustChangePassword()->create());
    get(route('diagnostics.index'))->assertRedirect(route('password.force-change'));

    expect(ActivityLog::query()->count())->toBe(0);
});

it('forbids Admin and lobby device accounts from the diagnostics page', function () {
    actingAs(User::factory()->admin()->create());
    get(route('diagnostics.index'))->assertForbidden();

    actingAsLobbyDevice();
    get(route('diagnostics.index'))->assertForbidden();

    expect(ActivityLog::query()->count())->toBe(0);
});

it('shows the diagnostics navigation item only in the Super Admin branch', function () {
    $sidebar = File::get(resource_path('js/components/AppSidebar.vue'));
    $superAdminBranchStart = strpos($sidebar, '...(isSuperAdmin.value');
    expect($superAdminBranchStart)->not->toBeFalse();

    $superAdminBranchEnd = strpos($sidebar, ': []),', $superAdminBranchStart);
    expect($superAdminBranchEnd)->not->toBeFalse();

    $superAdminBranch = substr(
        $sidebar,
        $superAdminBranchStart,
        $superAdminBranchEnd - $superAdminBranchStart,
    );

    expect($superAdminBranch)
        ->toContain("title: 'Diagnostik'")
        ->toContain('href: diagnosticsIndex()')
        ->toContain('icon: Activity');
});
