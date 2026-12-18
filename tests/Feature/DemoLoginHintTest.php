<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The login page shows the demo account only on demo or development sites, and only while its default password works. */
class DemoLoginHintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
    }

    public function test_a_real_installation_never_shows_it(): void
    {
        config(['corestock.demo' => false]);

        $this->get(route('login'))->assertOk()->assertDontSee('Demo login')->assertDontSee('admin@corestock24.test');
    }

    public function test_a_demo_site_shows_it_until_the_password_is_changed(): void
    {
        config(['corestock.demo' => true]);
        $this->get(route('login'))->assertSee('Demo login')->assertSee('admin@corestock24.test');

        User::where('email', 'admin@corestock24.test')->update(['password' => bcrypt('a-new-secret-password')]);
        $this->get(route('login'))->assertDontSee('Demo login');
    }
}
