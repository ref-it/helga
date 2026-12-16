<?php

use App\Livewire\Subscription\Create;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\SendEmailVerification;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['captcha.disable' => true]);
    Notification::fake();
});

function signUpAnonymously(Shift $shift, string $email): Testable
{
    return Livewire::test(Create::class, ['plan' => $shift->plan, 'shift' => $shift])
        ->set('name', 'Jane Doe')
        ->set('email', $email)
        ->set('captcha', 'anything')
        ->call('save');
}

test('one address can only be sent a handful of sign-up emails per hour', function (): void {
    $plan = createPlanWithShift()->plan;

    foreach (range(1, 5) as $i) {
        signUpAnonymously(createShiftForPlan($plan), 'victim@example.com')->assertHasNoErrors();
    }

    $shift = createShiftForPlan($plan);
    // neither another spelling nor another plan gets around it
    signUpAnonymously($shift, 'Victim@Example.com')->assertHasErrors('email');
    signUpAnonymously(createPlanWithShift(), 'victim@example.com')->assertHasErrors('email');

    expect($shift->subscriptions()->count())->toBe(0);
    Notification::assertSentTimes(SendEmailVerification::class, 5);

    // other addresses are not affected, and the limit wears off
    signUpAnonymously($shift, 'other@example.com')->assertHasNoErrors();
    $this->travel(61)->minutes();
    $later = createShiftForPlan($plan);
    $later->update(['end' => now()->addHours(2)]);
    signUpAnonymously($later, 'victim@example.com')->assertHasNoErrors();
});

test('one ip can only sign up a limited number of times per hour', function (): void {
    config(['app.signup_limit_per_ip' => 2]);
    $shift = createPlanWithShift();
    $shift->update(['team_size' => 10]);

    signUpAnonymously($shift, 'a@example.com')->assertHasNoErrors();
    signUpAnonymously($shift, 'b@example.com')->assertHasNoErrors();
    signUpAnonymously($shift, 'c@example.com')->assertHasErrors('email');

    expect($shift->subscriptions()->count())->toBe(2);
});

test('the limit per ip can be switched off', function (): void {
    config(['app.signup_limit_per_ip' => 0]);

    signUpAnonymously(createPlanWithShift(), 'a@example.com')->assertHasNoErrors();
});

test('an address cannot take a second slot of the same shift', function (): void {
    $shift = createPlanWithShift();

    signUpAnonymously($shift, 'jane@example.com')->assertHasNoErrors();
    signUpAnonymously($shift, 'JANE@example.com')->assertHasErrors('email');

    expect($shift->subscriptions()->count())->toBe(1);
    Notification::assertSentTimes(SendEmailVerification::class, 1);
});

test('a logged-in visitor cannot take a second slot of the same shift', function (): void {
    $shift = createPlanWithShift();
    $user = User::factory()->create();

    foreach (range(1, 2) as $i) {
        Livewire::actingAs($user)->test(Create::class, ['plan' => $shift->plan, 'shift' => $shift])->call('save');
    }

    expect($shift->subscriptions()->count())->toBe(1);
});

test('a combined sign-up skips the shifts the address is already on', function (): void {
    $joined = createPlanWithShift();
    $new = createShiftForPlan($joined->plan);
    signUpAnonymously($joined, 'jane@example.com');

    Livewire::withQueryParams(['shifts' => [$joined->id, $new->id]])
        ->test(Create::class, ['plan' => $joined->plan])
        ->set('name', 'Jane Doe')
        ->set('email', 'jane@example.com')
        ->set('captcha', 'anything')
        ->call('save')
        ->assertHasNoErrors();

    expect($joined->subscriptions()->count())->toBe(1)
        ->and($new->subscriptions()->count())->toBe(1);
});
