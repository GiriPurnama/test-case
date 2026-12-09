<?php

namespace Tests\Feature;

use App\Models\SavedFilter;
use App\Models\Tag;
use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedFilterAndTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_filter_can_be_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('saved-filters.store'), [
            'name' => 'Login gagal',
            'module' => 'Login',
            'result' => 'Failed',
        ])->assertRedirect();

        $saved = SavedFilter::firstOrFail();

        $this->assertSame('Login gagal', $saved->name);
        $this->assertSame('Login', $saved->payload['module']);
        $this->assertSame('Failed', $saved->payload['result']);
    }

    public function test_saved_filter_is_visible_on_the_test_case_list(): void
    {
        $user = User::factory()->create();
        SavedFilter::create([
            'user_id' => $user->id,
            'name' => 'Filter Favorit',
            'payload' => ['module' => 'Login'],
        ]);

        $this->actingAs($user)
            ->get(route('test-cases.index'))
            ->assertOk()
            ->assertSee('Filter Favorit');
    }

    public function test_saved_filter_can_be_deleted_by_its_owner(): void
    {
        $user = User::factory()->create();
        $saved = SavedFilter::create(['user_id' => $user->id, 'name' => 'Hapus Ini', 'payload' => []]);

        $this->actingAs($user)->delete(route('saved-filters.destroy', $saved))->assertRedirect();

        $this->assertDatabaseMissing('saved_filters', ['id' => $saved->id]);
    }

    public function test_saved_filter_of_another_user_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $saved = SavedFilter::create(['user_id' => $other->id, 'name' => 'Milik Orang Lain', 'payload' => []]);

        $this->actingAs($user)->delete(route('saved-filters.destroy', $saved))->assertForbidden();

        $this->assertDatabaseHas('saved_filters', ['id' => $saved->id]);
    }

    public function test_tag_can_be_attached_to_a_test_case(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)->post(route('test-cases.tags.store', $case), [
            'name' => 'regression',
        ])->assertRedirect();

        $this->assertDatabaseHas('tags', ['name' => 'regression']);
        $this->assertTrue($case->fresh()->tags->contains('name', 'regression'));
    }

    public function test_tag_can_be_detached(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $tag = Tag::create(['name' => 'smoke']);
        $case->tags()->attach($tag->id);

        $this->actingAs($user)->delete(route('test-cases.tags.destroy', [$case, $tag]))->assertRedirect();

        $this->assertFalse($case->fresh()->tags->contains($tag));
    }

    public function test_test_case_list_can_be_filtered_by_tag(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create(['name' => 'regression']);

        $tagged = TestCaseModel::factory()->create(['test_id' => 'TAGGED-01']);
        $tagged->tags()->attach($tag->id);
        TestCaseModel::factory()->create(['test_id' => 'UNTAGGED-01']);

        $this->actingAs($user)
            ->get(route('test-cases.index', ['tag' => 'regression']))
            ->assertOk()
            ->assertSee('TAGGED-01')
            ->assertDontSee('UNTAGGED-01');
    }
}
