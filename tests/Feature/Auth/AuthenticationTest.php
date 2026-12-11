<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

test('guests are sent from the entry page to login', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});

test('internal users authenticate and return to their intended monitor page', function () {
    $user = User::factory()->internal()->create();

    $this->get(route('monitor.overview'))->assertRedirect(route('login'));

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('monitor.overview', absolute: false));
});

test('invalid logins receive a generic credential error', function () {
    $user = User::factory()->internal()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors('email');
});

test('authenticated internal users are sent from the entry page to the monitor', function () {
    $this->actingAs(User::factory()->internal()->create())->get(route('home'))->assertRedirect(route('monitor.overview'));
});

test('accounts without internal access receive forbidden from monitor routes', function () {
    $this->actingAs(User::factory()->create())->get(route('monitor.overview'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('monitor.overview'), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
    ])->assertForbidden();
});

test('public registration and password recovery routes are unavailable', function () {
    $this->get('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', ['email' => 'test@example.com'])->assertNotFound();
    $this->get('/reset-password/example-token')->assertNotFound();
});

test('users can logout to the login page', function () {
    $user = User::factory()->internal()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('login'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->internal()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});
