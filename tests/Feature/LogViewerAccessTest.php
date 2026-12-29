<?php

use App\Models\Permission;
use App\Models\PermissionCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

uses(TestCase::class);

// Several migrations are MySQL-only, so migrate only what Spatie's gate check reads
beforeEach(function () {
    $this->artisan('migrate', ['--path' => 'database/migrations/2025_06_20_223844_create_permission_tables.php']);
});

// Unsaved user: a recent last_seen_at keeps the UpdateLastSeen middleware from writing
function logViewerUser(bool $superAdmin): User
{
    return (new User)->forceFill([
        'id' => (string) Str::uuid(),
        'is_super_admin' => $superAdmin,
        'last_seen_at' => now(),
    ]);
}

it('blocks guests from the log viewer', function () {
    $this->get('/log-viewer')->assertForbidden();
    $this->getJson('/log-viewer/api/files')->assertForbidden();
});

it('blocks regular users from the log viewer', function () {
    $user = logViewerUser(superAdmin: false);

    $this->actingAs($user)->get('/log-viewer')->assertForbidden();
    $this->actingAs($user)->getJson('/log-viewer/api/files')->assertForbidden();
});

it('lets super admins open the log viewer', function () {
    $admin = logViewerUser(superAdmin: true);

    $this->actingAs($admin)->get('/log-viewer')->assertOk();
    $this->actingAs($admin)->getJson('/log-viewer/api/files')->assertOk();
});

it('lets users with manage-error-logs view but not delete logs', function () {
    // Quietly: the activity log table is not migrated here
    $category = PermissionCategory::withoutEvents(fn () => PermissionCategory::forceCreate([
        'id' => (string) Str::uuid(),
        'name' => 'System Settings',
    ]));
    $permission = Permission::withoutEvents(fn () => Permission::forceCreate([
        'id' => (string) Str::uuid(),
        'name' => 'manage-error-logs',
        'guard_name' => 'web',
        'category_id' => $category->id,
    ]));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = logViewerUser(superAdmin: false);
    $user->setRelation('roles', new Collection);
    $user->setRelation('permissions', new Collection([$permission]));

    $this->actingAs($user)->get('/log-viewer')->assertOk();
    $this->actingAs($user)->getJson('/log-viewer/api/files')->assertOk();
    expect(Gate::forUser($user)->allows('viewLogViewer'))->toBeTrue();
    expect(Gate::forUser($user)->allows('deleteLogFile'))->toBeFalse();
    expect(Gate::forUser($user)->allows('deleteLogFolder'))->toBeFalse();
});

it('gives the inline script a CSP nonce so an enforced policy does not block the page', function () {
    config(['security.csp.enabled' => true, 'security.csp.report_only' => false]);

    $response = $this->actingAs(logViewerUser(superAdmin: true))->get('/log-viewer')->assertOk();

    preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $matches);

    expect($matches[1] ?? '')->not->toBeEmpty();
    $response->assertSee('<script nonce="'.$matches[1].'">', false);
});
