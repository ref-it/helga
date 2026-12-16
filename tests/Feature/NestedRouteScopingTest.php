<?php

use App\Livewire\Shift\Edit;
use App\Models\ShiftCategory;
use App\Models\User;
use Livewire\Livewire;

/*
 * Managing a shift must not open up whichever plan the URL happens to name
 * next to it.
 */

beforeEach(function (): void {
    $this->attacker = User::factory()->create();
    $this->foreignPlan = createOwnedPlan(User::factory()->create());
    ShiftCategory::create(['name' => 'Foreign category', 'plan_id' => $this->foreignPlan->id]);

    $this->ownShift = createShiftForPlan(createOwnedPlan($this->attacker));
    $this->ownSubscription = $this->ownShift->subscriptions()->create([
        'name' => 'Helper',
        'email' => 'helper@example.com',
        'phone' => '',
        'comment' => '',
        'notification' => false,
        'locale' => 'en',
    ]);
});

test('management pages reject a shift or subscription of another plan', function (string $method, string $route): void {
    $parameters = ['plan' => $this->foreignPlan, 'shift' => $this->ownShift];
    if (str_contains($route, 'subscription.')) {
        $parameters['subscription'] = $this->ownSubscription;
    }

    $this->actingAs($this->attacker)
        ->call($method, route($route, $parameters))
        ->assertNotFound();

    expect($this->ownShift->fresh())->not->toBeNull()
        ->and($this->ownSubscription->fresh())->not->toBeNull();
})->with([
    ['GET', 'plan.shift.edit'],
    ['DELETE', 'plan.shift.destroy'],
    ['GET', 'plan.shift.subscription.edit'],
    ['DELETE', 'plan.shift.subscription.destroy'],
]);

test('a subscription is only reachable through its own shift', function (): void {
    $otherShift = createShiftForPlan($this->ownShift->plan);

    $this->actingAs($this->attacker)->get(route('plan.shift.subscription.edit', [
        'plan' => $this->ownShift->plan,
        'shift' => $otherShift,
        'subscription' => $this->ownSubscription,
    ]))->assertNotFound();
});

test('management pages still open for matching plan, shift and subscription', function (): void {
    $parameters = ['plan' => $this->ownShift->plan, 'shift' => $this->ownShift];

    $this->actingAs($this->attacker);
    $this->get(route('plan.shift.edit', $parameters))->assertOk();
    $this->get(route('plan.shift.subscriptions', $parameters))->assertOk();
    $this->get(route('plan.shift.subscription.edit', [...$parameters, 'subscription' => $this->ownSubscription]))->assertOk();
});

test('a category cannot be added to a plan the user does not manage', function (): void {
    Livewire::actingAs($this->attacker)
        ->test(Edit::class, ['plan' => $this->foreignPlan, 'shift' => $this->ownShift])
        ->set('searchCategory', 'Injected')
        ->call('createCategory')
        ->assertForbidden();

    expect($this->foreignPlan->shiftCategories()->pluck('name')->all())->toBe(['Foreign category']);
});
