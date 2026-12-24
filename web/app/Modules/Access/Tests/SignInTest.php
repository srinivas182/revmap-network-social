<?php

declare(strict_types=1);

use App\Models\User;

it('lets staff in and keeps a record', function (): void {
    $user = User::factory()->staff()->create(['email' => 'team@example.test', 'password' => 'a-long-password']);

    $this->post('/admin/sign-in', ['email' => 'Team@Example.test', 'password' => 'a-long-password'])->assertRedirect('/admin');

    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('audit_log', ['action' => 'staff.signed-in', 'user_id' => $user->id]);
});

it('gives the same answer for a wrong password and a member who is not staff', function (): void {
    User::factory()->create(['email' => 'member@example.test', 'password' => 'a-long-password']);
    User::factory()->staff()->create(['email' => 'team@example.test', 'password' => 'a-long-password']);
    $message = ['email' => 'That email and password do not match.'];

    $this->post('/admin/sign-in', ['email' => 'member@example.test', 'password' => 'a-long-password'])->assertSessionHasErrors($message);
    $this->post('/admin/sign-in', ['email' => 'team@example.test', 'password' => 'wrong'])->assertSessionHasErrors($message);
    $this->assertGuest();
});

it('stops guessing after five tries', function (): void {
    $try = fn () => $this->post('/admin/sign-in', ['email' => 'team@example.test', 'password' => 'wrong']);

    foreach (range(1, 5) as $ignored) {
        $try();
    }

    $try()->assertSessionHasErrors(['email' => 'Too many tries. Please wait 5 minutes and try again.']);
});

it('keeps visitors and members out of every Admin page', function (string $page): void {
    $this->get($page)->assertRedirect('/admin/sign-in');
    $this->actingAs(User::factory()->create())->get($page)->assertNotFound();
    $this->actingAs(staff())->get($page)->assertOk();
})->with(['/admin', '/admin/integrations', '/admin/integrations/stripe', '/admin/modules', '/admin/health', '/admin/backups', '/admin/activity', '/admin/design-guide']);

it('signs out', function (): void {
    $this->actingAs(staff())->post('/sign-out')->assertRedirect('/');
    $this->assertGuest();
});

it('adds a staff account without showing the password', function (): void {
    $this->artisan('platform:staff', ['email' => 'New@Example.test'])
        ->expectsQuestion('Choose a password (12 characters or more)', 'a-long-password')
        ->assertSuccessful();

    expect(User::query()->where('email', 'new@example.test')->first()?->is_staff)->toBeTrue();
});
