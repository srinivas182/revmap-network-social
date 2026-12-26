<?php

declare(strict_types=1);

it('collects numbers and jobs from every module', function (): void {
    $this->actingAs(staff())->get('/admin')->assertOk()->assertInertia(fn ($page) => $page
        ->component('overview/index')
        ->has('kpis', 10)
        ->has('changes', 14)
        ->where('switches.team', 1)
        ->where('tasks.0.title', 'Set up Stripe'));
});
