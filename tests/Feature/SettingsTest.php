<?php

namespace Tests\Feature;

use App\Activity;
use App\Models\User;
use App\Role;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    private const URL = '/api/admin/settings';

    private User $admin;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $password = bin2hex(random_bytes(20));
        $this->admin = User::factory()->create(['is_active' => true, 'role' => Role::Administrator, 'password' => $password]);
        $this->data = ['workspace_name' => 'Operations desk', 'notice' => 'Planned maintenance', 'report_days' => 14, 'activity_page_size' => 10,
            'revision' => 0, 'current_password' => $password];
    }

    public function test_only_active_administrators_can_manage_settings(): void
    {
        $this->getJson('/api/workspace')->assertUnauthorized();
        $this->putJson(self::URL, $this->data)->assertUnauthorized();
        foreach ([Role::NetworkAdministrator, Role::Support] as $role) {
            $this->actingAs(User::factory()->create(['is_active' => true, 'role' => $role]))->getJson(self::URL)->assertForbidden();
            $this->putJson(self::URL, $this->data)->assertForbidden();
            $this->getJson('/api/workspace')->assertExactJson(['workspace_name' => 'Network operations', 'notice' => null]);
        }
        $this->assertDatabaseHas('system_settings', ['revision' => 0]);
    }

    public function test_settings_control_reports_and_audit_page_size_and_reject_stale_edits(): void
    {
        $this->travelTo(now()->parse('2026-12-14 11:00:00 UTC'));
        $this->actingAs($this->admin)->getJson(self::URL)->assertJsonPath('report_days', 7)->assertJsonPath('activity_page_size', 25);
        $this->putJson(self::URL, $this->data)->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('updated_by', $this->admin->id)
            ->assertDontSee($this->data['current_password'])->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/reports')->assertJsonPath('from', '2026-12-01');
        $this->getJson('/api/reports?from=2026-12-07&to=2026-12-08')->assertJsonPath('from', '2026-12-07');
        $this->putJson(self::URL, ['workspace_name' => 'stale'] + $this->data)->assertConflict();
        $this->assertDatabaseHas('system_settings', ['workspace_name' => 'Operations desk', 'revision' => 1]);
        $this->getJson('/api/admin/activity?area=settings&outcome=success')->assertJsonPath('total', 1)->assertDontSee('Planned maintenance');
        for ($i = 0; $i < 10; $i++) {
            Activity::append(null, 'session', 'login', null, 401);
        }
        $this->getJson('/api/admin/activity')->assertJsonCount(10, 'items')->assertJsonPath('pages', 2);
    }

    public function test_does_not_accept_secrets_unsafe_input_or_environment_overrides(): void
    {
        $this->actingAs($this->admin);
        foreach ([['report_days' => 93], ['activity_page_size' => 1000], ['notice' => '<script>'], ['workspace_name' => ' '],
            ['notice' => 'Bearer abc'], ['APP_KEY' => 'invalid'], ['monitoring_live' => true]] as $invalid) {
            $this->putJson(self::URL, $invalid + $this->data)->assertUnprocessable();
        }
        $this->putJson(self::URL, ['current_password' => 'incorrect'] + $this->data)->assertForbidden();
        $this->assertDatabaseHas('system_settings', ['revision' => 0]);
    }

    public function test_settings_update_requires_a_matching_audit_entry(): void
    {
        $this->actingAs($this->admin);
        DB::statement("CREATE TRIGGER settings_audit_failure BEFORE INSERT ON activity_logs BEGIN SELECT RAISE(ABORT,'test'); END");
        $this->putJson(self::URL, $this->data)->assertServerError();
        $this->assertDatabaseHas('system_settings', ['revision' => 0, 'workspace_name' => 'Network operations', 'report_days' => 7]);
        $this->assertDatabaseCount('activity_logs', 0);
    }
}
