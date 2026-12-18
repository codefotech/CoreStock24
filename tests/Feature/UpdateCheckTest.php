<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Settings;
use App\Services\UpdateCheck;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The update check sends only what the settings page shows, can be turned off, and never breaks the app. */
class UpdateCheckTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://updates.example.test/corestock24/check.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['corestock.update_check_url' => self::URL, 'corestock.version' => '1.0.0']);
    }

    private function admin(): User
    {
        return User::where('email', 'admin@corestock24.test')->firstOrFail();
    }

    public function test_it_sends_only_technical_facts_and_records_a_newer_version(): void
    {
        Http::fake([self::URL => Http::response(['latest_version' => '1.2.0', 'release_url' => 'https://example.test/r', 'security' => true, 'message' => 'Fix'])]);

        $this->assertTrue(UpdateCheck::run());

        Http::assertSent(function (Request $request) {
            return $request->url() === self::URL
                && array_keys($request->data()) === ['product', 'install_id', 'version', 'php', 'laravel', 'database', 'language']
                && $request['install_id'] === Settings::get('install_id');
        });
        $this->assertSame(['version' => '1.2.0', 'url' => 'https://example.test/r', 'security' => true, 'message' => 'Fix'], UpdateCheck::available());

        $this->actingAs($this->admin())->get('/')->assertSee('Security update: CoreStock24 1.2.0 is available.');
        $this->actingAs(User::where('email', 'cashier@corestock24.test')->first())->get('/')->assertDontSee('1.2.0 is available');
    }

    public function test_the_install_id_stays_the_same_between_checks(): void
    {
        Http::fake([self::URL => Http::response(['latest_version' => '1.0.0'])]);
        UpdateCheck::run();
        UpdateCheck::run();

        $ids = Http::recorded()->map(fn ($pair) => $pair[0]['install_id'])->unique();
        $this->assertCount(1, $ids);
        $this->assertNull(UpdateCheck::available(), 'same version is not an update');
    }

    public function test_contact_details_are_sent_only_after_opting_in(): void
    {
        Http::fake([self::URL => Http::response(['latest_version' => '1.0.0'])]);
        Settings::set('registration_email', 'owner@example.test');
        UpdateCheck::run();
        Http::assertSent(fn (Request $r) => ! isset($r['registration']));

        $this->actingAs($this->admin())->put(route('settings.update'), $this->settingsForm(['registration_enabled' => '1', 'registration_email' => '']))
            ->assertSessionHasErrors('registration_email');

        $this->put(route('settings.update'), $this->settingsForm(['registration_enabled' => '1', 'registration_company' => 'Acme', 'registration_email' => 'owner@example.test']))
            ->assertSessionHasNoErrors();
        UpdateCheck::run();
        Http::assertSent(fn (Request $r) => ($r['registration'] ?? null) === ['company' => 'Acme', 'email' => 'owner@example.test']);
    }

    public function test_turning_it_off_sends_nothing(): void
    {
        Http::fake();
        Settings::set('update_check_enabled', '0');
        $this->assertFalse(UpdateCheck::run());
        $this->artisan('corestock:check-updates')->expectsOutput('The update check is turned off. Nothing was sent.')->assertSuccessful();

        Settings::set('update_check_enabled', '1');
        config(['corestock.update_check_url' => '']);     // server owner switched it off
        $this->assertFalse(UpdateCheck::run());
        Http::assertNothingSent();
    }

    public function test_a_failing_server_is_recorded_and_the_app_keeps_working(): void
    {
        Http::fake([self::URL => Http::response('oops', 500)]);

        $this->assertFalse(UpdateCheck::run());
        $this->assertSame('HTTP 500', Settings::get('update_error'));
        $this->actingAs($this->admin())->get(route('settings.index', ['tab' => 'updates']))->assertOk()->assertSee('The last check failed');
        $this->post(route('settings.check-updates'))->assertRedirect()->assertSessionHas('error');
    }

    public function test_the_source_code_link_is_on_every_page(): void
    {
        $this->get(route('login'))->assertSee(config('corestock.source_url'));
        $this->actingAs($this->admin())->get('/')->assertSee(config('corestock.source_url'))->assertSee('AGPL-3.0');
    }

    /** The settings form posts every tab at once; start from the current values. */
    private function settingsForm(array $changes): array
    {
        $form = array_intersect_key(Settings::all(), config('corestock.settings'));

        return array_merge($form, ['tab' => 'updates'], $changes);
    }
}
