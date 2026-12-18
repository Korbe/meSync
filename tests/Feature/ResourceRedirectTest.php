<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResourceRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_address_of_a_record_goes_to_its_edit_page(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/offers/9')->assertRedirect('/offers/9/edit');
        $this->get('/offers/9/')->assertRedirect('/offers/9/edit');
        $this->get('/invoices/3')->assertRedirect('/invoices/3/edit');
        $this->get('/offers/create')->assertOk();
    }

    public function test_a_stale_csrf_token_on_the_login_page_goes_back_instead_of_the_error_page(): void
    {
        // The CSRF check is off in tests: switch it on
        $this->app->instance('env', 'local');

        $this->from('/login')->withHeaders(['X-Inertia' => 'true'])
            ->post(route('login'), ['_token' => 'stale', 'email' => 'a@b.at', 'password' => 'x'])
            ->assertRedirect('/login')->assertSessionHas('status');

        // Logging out with a dead session: just to the login
        $this->post(route('logout'), ['_token' => 'stale'])->assertRedirect(route('login'));

        // App pages keep the 419: the session popup takes over and keeps the entries
        $this->actingAs(User::factory()->create())->withHeaders(['X-Inertia' => 'true'])
            ->post('/customers', ['_token' => 'stale'])->assertStatus(419);
    }
}
