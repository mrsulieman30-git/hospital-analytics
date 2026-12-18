<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_quick_switch_is_hidden_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';

        $this->post('/quick-switch', [
            'email' => 'muse@kaafihospitals.org',
        ])->assertNotFound();

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive.staff@kaafihospitals.org',
            'password' => 'password123',
            'is_active' => false,
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_page_does_not_expose_seeded_credentials(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('11111111', false)
            ->assertDontSee('fillAdmin', false);
    }
}
