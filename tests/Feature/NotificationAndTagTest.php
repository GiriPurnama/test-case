<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Tag;
use App\Models\TestCase as TestCaseModel;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationAndTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_can_be_filtered_by_unread(): void
    {
        $user = User::factory()->create();

        AppNotification::create([
            'user_id' => $user->id,
            'type' => 'status',
            'title' => 'Alpha belum',
            'read_at' => null,
        ]);

        AppNotification::create([
            'user_id' => $user->id,
            'type' => 'status',
            'title' => 'Beta sudah',
            'read_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('Alpha belum')
            ->assertDontSee('Beta sudah');
    }

    public function test_notification_can_be_deleted_only_by_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $notification = AppNotification::create([
            'user_id' => $owner->id,
            'type' => 'status',
            'title' => 'Hapus saya',
        ]);

        $this->actingAs($other)
            ->delete(route('notifications.destroy', $notification))
            ->assertForbidden();

        $this->actingAs($owner)
            ->delete(route('notifications.destroy', $notification))
            ->assertRedirect();

        $this->assertDatabaseMissing('app_notifications', ['id' => $notification->id]);
    }

    public function test_read_notifications_can_be_bulk_deleted(): void
    {
        $user = User::factory()->create();

        AppNotification::create(['user_id' => $user->id, 'type' => 'status', 'title' => 'Read', 'read_at' => now()]);
        AppNotification::create(['user_id' => $user->id, 'type' => 'status', 'title' => 'Unread', 'read_at' => null]);

        $this->actingAs($user)
            ->post(route('notifications.delete-read'))
            ->assertRedirect();

        $this->assertSame(1, AppNotification::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('app_notifications', ['user_id' => $user->id, 'title' => 'Unread']);
    }

    public function test_tag_can_be_created_from_tag_screen(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('tags.store'), ['name' => 'regression', 'color' => '#ff0000'])
            ->assertRedirect();

        $this->assertDatabaseHas('tags', ['name' => 'regression']);
    }

    public function test_merging_tag_moves_findings_too(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $finding = UatFinding::create([
            'test_case_id' => $case->id,
            'title' => 'Temuan',
            'severity' => 'rendah',
            'priority' => 'low',
            'status' => 'terbuka',
        ]);

        $source = Tag::create(['name' => 'lama']);
        $target = Tag::create(['name' => 'baru']);
        $source->findings()->attach($finding->id);

        $this->actingAs($user)
            ->post(route('tags.merge', $source), ['target_id' => $target->id])
            ->assertRedirect();

        $this->assertTrue($finding->fresh()->tags->contains($target));
        $this->assertDatabaseMissing('tags', ['id' => $source->id]);
    }

    public function test_finding_tags_and_watchers_can_be_synced(): void
    {
        $user = User::factory()->create();
        $watcher = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $finding = UatFinding::create([
            'test_case_id' => $case->id,
            'title' => 'Temuan sync',
            'severity' => 'rendah',
            'priority' => 'low',
            'status' => 'terbuka',
        ]);
        $tag = Tag::create(['name' => 'ui']);

        $this->actingAs($user)
            ->post(route('findings.tags.sync', $finding), ['tag_ids' => [$tag->id]])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('findings.watchers.sync', $finding), ['watcher_ids' => [$watcher->id]])
            ->assertRedirect();

        $this->assertTrue($finding->fresh()->tags->contains($tag));
        $this->assertTrue($finding->fresh()->watchers->contains($watcher));
    }

    public function test_analytics_shows_developer_and_cycle_metrics(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $case = TestCaseModel::factory()->create();
        $developer = User::factory()->create(['role' => User::ROLE_DEVELOPER]);

        UatFinding::create([
            'test_case_id' => $case->id,
            'title' => 'Temuan metrik',
            'severity' => 'tinggi',
            'priority' => 'high',
            'status' => 'selesai',
            'assignee_id' => $developer->id,
            'closed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('findings.analytics'))
            ->assertOk()
            ->assertSee('Beban per Developer')
            ->assertSee('Retest Pass')
            ->assertSee('Defect Density');
    }
}
