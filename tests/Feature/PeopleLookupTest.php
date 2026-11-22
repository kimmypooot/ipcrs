<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PeopleLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['services.imis.employees_url' => 'http://imis.test/api/v1/ipcrs/employees', 'services.imis.employees_token' => 'tok']);
        Http::fake(['imis.test/*' => Http::response(['data' => [
            ['id' => 501, 'name' => 'Maria Santos', 'username' => 'msantos', 'email' => 'm@csc.gov.ph', 'position' => 'Director IV', 'office_name' => 'Regional Office', 'office_code' => 'RO'],
            ['id' => 502, 'name' => 'Mario Local', 'username' => 'mlocal', 'email' => null, 'position' => 'Aide', 'office_name' => 'Samar Field Office', 'office_code' => 'SAM'],
        ]])]);
    }

    public function test_the_search_finds_local_people_and_imis_employees_who_have_never_signed_in(): void
    {
        User::factory()->create(['name' => 'Mario Local', 'imis_user_id' => 502, 'username' => 'mlocal']);

        $data = $this->actingAs(User::factory()->create())->getJson(route('lookup.people', ['q' => 'mari']))->assertOk()->json('data');

        $byName = collect($data)->keyBy('name');
        $this->assertNotNull($byName['Mario Local']['user_id'], 'someone who has signed in is a local account');
        $this->assertNull($byName['Maria Santos']['user_id']);
        $this->assertSame(501, $byName['Maria Santos']['imis_id']);
        $this->assertCount(2, $data, 'a person IMIS lists who is also local appears once');
    }

    public function test_picking_an_imis_employee_gives_them_an_account_their_first_sign_in_adopts(): void
    {
        $response = $this->actingAs(User::factory()->create())->postJson(route('lookup.adopt'), ['imis_id' => 501])->assertOk();

        $user = User::where('imis_user_id', 501)->sole();
        $this->assertSame($user->id, $response->json('user_id'));
        $this->assertSame(UserRole::Staff, $user->role);
        $this->assertSame('Regional Office', $user->office);

        $this->actingAs(User::factory()->create())->postJson(route('lookup.adopt'), ['imis_id' => 501])->assertOk();
        $this->assertSame(1, User::where('imis_user_id', 501)->count());
    }

    public function test_an_employee_imis_does_not_list_cannot_be_adopted(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('lookup.adopt'), ['imis_id' => 999])->assertNotFound();
    }

    public function test_short_searches_return_nothing(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('lookup.people', ['q' => 'm']))->assertJson(['data' => []]);
    }
}
