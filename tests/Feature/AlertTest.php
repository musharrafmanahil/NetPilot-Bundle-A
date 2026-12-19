<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\MonitoringCheck;
use App\Models\User;
use App\Role;
use Tests\TestCase;

class AlertTest extends TestCase
{
    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', $this->app['db']->connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $this->device = Device::create(['name' => 'Lab', 'device_type_id' => DeviceType::first()->id]);
    }

    private function record(string $status, string $address = ''): void
    {
        Alert::evaluate(MonitoringCheck::create([
            'device_id' => $this->device->id,
            'checked_at' => now(),
            'source' => $address ? 'local' : 'simulated',
            'address' => $address,
            'status' => $status,
        ]));
    }

    public function test_activity_records_only_recognized_alert_transitions(): void
    {
        $actor = User::factory()->create(['is_active' => true, 'role' => Role::NetworkAdministrator]);
        $this->actingAs($actor);
        $this->record('offline');
        $this->patchJson('/api/alerts/1', ['action' => 'approve'])->assertUnprocessable();
        $this->assertDatabaseHas('activity_logs', ['area' => 'alerts', 'action' => 'update', 'status' => 422]);
        foreach (['acknowledged' => 'acknowledge', 'resolved' => 'resolve'] as $state => $action) {
            $this->patchJson('/api/alerts/1', compact('state'))->assertNoContent();
            $this->assertDatabaseHas('activity_logs', [
                'area' => 'alerts', 'action' => $action, 'actor_id' => $actor->id, 'target_id' => 1, 'status' => 204,
            ]);
        }
    }

    public function test_lifecycle_and_series_isolation(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'role' => Role::NetworkAdministrator]));
        $this->record('offline');
        $this->getJson('/api/alerts')->assertJsonPath('alerts.data.0.severity', 'warning');
        $this->patchJson('/api/alerts/1', ['state' => 'acknowledged'])->assertNoContent();
        $this->record('offline');
        $this->record('offline');
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseCount('alert_notifications', 2);
        $this->getJson('/api/alerts?search=Lab&source=simulated&severity=critical&state=acknowledged')
            ->assertJsonPath('alerts.total', 1)->assertJsonPath('active', 0);
        $this->record('offline', '10.0.0.1');
        $this->record('online', '10.0.0.2');
        $this->record('online');
        $this->record('online');
        $this->assertDatabaseHas('alerts', ['source' => 'local', 'state' => 'active']);
        $this->assertDatabaseHas('alerts', ['source' => 'simulated', 'state' => 'resolved', 'severity' => 'informational']);
        $this->assertDatabaseCount('alert_notifications', 4);
        $this->patchJson('/api/alerts/1', ['state' => 'acknowledged'])->assertConflict();
        $this->patchJson('/api/alerts/2', ['state' => 'resolved'])->assertNoContent();
        $this->record('offline');
        $this->assertDatabaseCount('alerts', 3);
        $this->getJson('/api/alerts?search=missing')->assertJsonPath('alerts.total', 0);
        $this->getJson('/api/alerts?page=2')->assertJsonCount(0, 'alerts.data');
    }

    public function test_authorization_validation_and_read_isolation(): void
    {
        $this->getJson('/api/alerts')->assertUnauthorized();
        $this->getJson('/api/notifications')->assertUnauthorized();
        $admin = User::factory()->create(['is_active' => true, 'role' => Role::Administrator]);
        $support = User::factory()->create(['is_active' => true, 'role' => Role::Support]);
        $this->actingAs($admin);
        $this->record('offline');
        $this->record('online');
        $id = $this->getJson('/api/notifications')->assertJsonPath('unread', 2)->json('notifications.data.0.id');
        $this->patchJson('/api/alerts/1', ['state' => 'active'])->assertUnprocessable();
        foreach (['severity=high', 'state=done', 'source=tcp', 'page=-1', 'search[]=x', 'user_id=2'] as $query) {
            $this->getJson('/api/alerts?'.$query)->assertUnprocessable();
        }
        $this->actingAs($support);
        $this->patchJson('/api/alerts/1', ['state' => 'resolved'])->assertForbidden();
        $this->patchJson('/api/notifications/read/'.$id)->assertNotFound();
        $this->patchJson('/api/notifications/read', ['user_id' => $admin->id])->assertUnprocessable();
        $this->patchJson('/api/notifications/read')->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonPath('unread', 0);
        $this->actingAs($admin);
        $this->getJson('/api/notifications')->assertJsonPath('unread', 2);
        $this->patchJson('/api/notifications/read/'.$id)->assertNoContent();
        $this->getJson('/api/notifications/unread')->assertJsonPath('unread', 1);
        $this->actingAs(User::factory()->create(['is_active' => false]));
        $this->getJson('/api/notifications')->assertUnauthorized();
    }
}
