<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The public home page: visitors see it, with Log in */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_see_the_home_page(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Run your classes')
            ->assertSee('QR attendance')
            ->assertSee(route('login'))
            ->assertSee('Rs 0.70')
            ->assertDontSee('Get the Android app');

        config(['services.nexora.play_url' => 'https://play.google.com/store/apps/details?id=lk.nexorait.nexora_tutor']);
        $this->get('/')->assertSee('Get the Android app');
    }
}
