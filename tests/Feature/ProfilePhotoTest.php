<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\PcrForm;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['services.imis.employees_url' => 'http://imis.test/api/v1/ipcrs/employees', 'services.imis.employees_token' => 'tok']);
    }

    /**
     * @param  list<array<string, mixed>>  $employees
     */
    private function imisLists(array $employees): void
    {
        Http::fake(['imis.test/*' => Http::response(['data' => $employees])]);
    }

    public function test_the_sync_gives_people_who_never_signed_in_their_photo_and_current_details(): void
    {
        $stub = User::factory()->create(['imis_user_id' => 501, 'name' => 'Old Name', 'position' => 'Aide', 'office' => null, 'photo_url' => null, 'role' => UserRole::UnitHead]);
        $unlinked = User::factory()->create(['imis_user_id' => null, 'photo_url' => null]);
        $this->imisLists([
            ['id' => 501, 'name' => 'Maria Santos', 'username' => 'msantos', 'email' => null, 'position' => 'Director IV', 'office_name' => 'Regional Office', 'office_code' => 'RO', 'photo_url' => 'http://imis.test/storage/profile-photos/maria.jpg'],
        ]);

        $this->artisan('ipcrs:sync-people')->expectsOutputToContain('Updated 1 people (1 photos)')->assertSuccessful();

        $stub->refresh();
        $this->assertSame('http://imis.test/storage/profile-photos/maria.jpg', $stub->photo_url);
        $this->assertSame('Maria Santos', $stub->name);
        $this->assertSame('Regional Office', $stub->office);
        $this->assertSame(UserRole::UnitHead, $stub->role, 'a role is granted at sign-in, never by the sync');
        $this->assertNull($unlinked->refresh()->photo_url);
    }

    public function test_the_sync_keeps_an_existing_photo_when_imis_has_none_and_ignores_unusable_urls(): void
    {
        $user = User::factory()->create(['imis_user_id' => 7, 'photo_url' => 'http://imis.test/keep.jpg']);
        $other = User::factory()->create(['imis_user_id' => 8, 'photo_url' => null]);
        $this->imisLists([
            ['id' => 7, 'name' => $user->name, 'username' => 'a', 'position' => $user->position, 'office_name' => $user->office, 'office_code' => $user->office_code, 'photo_url' => null],
            ['id' => 8, 'name' => $other->name, 'username' => 'b', 'position' => $other->position, 'office_name' => $other->office, 'office_code' => $other->office_code, 'photo_url' => 'javascript:alert(1)'],
        ]);

        $this->artisan('ipcrs:sync-people')->assertSuccessful();

        $this->assertSame('http://imis.test/keep.jpg', $user->refresh()->photo_url);
        $this->assertNull($other->refresh()->photo_url);
    }

    public function test_the_sync_changes_nothing_when_imis_cannot_be_read(): void
    {
        $user = User::factory()->create(['imis_user_id' => 7, 'name' => 'Keep Me']);
        Http::fake(['imis.test/*' => Http::response('down', 500)]);

        $this->artisan('ipcrs:sync-people')->assertFailed();

        $this->assertSame('Keep Me', $user->refresh()->name);
    }

    public function test_a_person_picked_from_imis_gets_their_photo(): void
    {
        $this->imisLists([
            ['id' => 501, 'name' => 'Maria Santos', 'username' => 'msantos', 'email' => null, 'position' => 'Director IV', 'office_name' => 'Regional Office', 'office_code' => 'RO', 'photo_url' => 'http://imis.test/storage/profile-photos/maria.jpg'],
        ]);

        $search = $this->actingAs(User::factory()->create())->getJson(route('lookup.people', ['q' => 'maria']))->json('data');
        $this->assertSame('http://imis.test/storage/profile-photos/maria.jpg', $search[0]['photo_url']);

        $this->actingAs(User::factory()->create())->postJson(route('lookup.adopt'), ['imis_id' => 501])->assertOk();
        $this->assertSame('http://imis.test/storage/profile-photos/maria.jpg', User::where('imis_user_id', 501)->value('photo_url'));
    }

    public function test_the_forms_list_and_page_carry_the_owners_photo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::factory()->create(['photo_url' => 'http://imis.test/storage/profile-photos/ana.jpg']);
        $form = PcrForm::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->management()->create())->get(route('forms.index', 'monitor'))
            ->assertInertia(fn ($page) => $page->where('forms.data.0.owner.photo_url', 'http://imis.test/storage/profile-photos/ana.jpg'));

        $this->actingAs($owner)->get(route('forms.show', $form))
            ->assertInertia(fn ($page) => $page->where('form.owner.photo_url', 'http://imis.test/storage/profile-photos/ana.jpg'));
    }
}
