<?php

use App\Livewire\Plan\Edit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
});

test('the owner can upload a logo', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->set('newLogo', UploadedFile::fake()->image('logo.png'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('plan.manage', $plan));

    $plan->refresh();
    expect($plan->logo)->not->toBeNull();
    Storage::disk('public')->assertExists($plan->logo);
    expect($plan->logoUrl())->toContain($plan->logo);
});

test('an svg logo is accepted', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->set('newLogo', UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path d="M0 0h10v10z" fill="#f00"/></svg>',
        ))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('plan.manage', $plan));

    $plan->refresh();
    expect($plan->logo)->not->toBeNull();
    Storage::disk('public')->assertExists($plan->logo);
    expect($plan->logo)->toEndWith('.svg')
        ->and(Storage::disk('public')->get($plan->logo))->toContain('M0 0h10v10z', '#f00');
});

function maliciousSvg(): string
{
    return <<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" onload="alert(1)">
            <script>alert(2)</script>
            <foreignObject><iframe src="https://evil.example/"></iframe></foreignObject>
            <a xlink:href="javascript:alert(3)"><path d="M0 0h10v10z" onclick="alert(4)"/></a>
            <image href="https://evil.example/track.png" width="1" height="1"/>
        </svg>
        SVG;
}

test('active content is stripped from an uploaded svg logo', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->set('newLogo', UploadedFile::fake()->createWithContent('logo.svg', maliciousSvg()))
        ->call('save')
        ->assertHasNoErrors();

    expect(Storage::disk('public')->get($plan->fresh()->logo))
        ->toContain('M0 0h10v10z')
        ->not->toContain('alert')
        ->not->toContain('javascript:')
        ->not->toContain('foreignObject')
        ->not->toContain('evil.example');
});

test('an unreadable svg is rejected and the old logo is kept', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);
    $plan->update(['logo' => 'plan-logos/old.png']);
    Storage::disk('public')->put('plan-logos/old.png', 'fake-content');

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->set('newLogo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><g></svg>'))
        ->call('save')
        ->assertHasErrors('newLogo');

    expect($plan->fresh()->logo)->toBe('plan-logos/old.png')
        ->and(Storage::disk('public')->files('plan-logos'))->toBe(['plan-logos/old.png']);
});

test('the command sanitizes svg logos that are already stored', function (): void {
    Storage::disk('public')->put('plan-logos/old.svg', maliciousSvg());
    Storage::disk('public')->put('plan-logos/old.png', 'fake-content');

    $this->artisan('schichtplan:sanitize-logos')->assertSuccessful();

    expect(Storage::disk('public')->get('plan-logos/old.svg'))
        ->toContain('M0 0h10v10z')
        ->not->toContain('alert')
        ->and(Storage::disk('public')->get('plan-logos/old.png'))->toBe('fake-content');
});

test('uploading a new logo replaces and deletes the old one', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);
    $plan->update(['logo' => 'plan-logos/old.png']);
    Storage::disk('public')->put('plan-logos/old.png', 'fake-content');

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->set('newLogo', UploadedFile::fake()->image('new.png'))
        ->call('save')
        ->assertHasNoErrors();

    $plan->refresh();
    Storage::disk('public')->assertMissing('plan-logos/old.png');
    Storage::disk('public')->assertExists($plan->logo);
    expect($plan->logo)->not->toBe('plan-logos/old.png');
});

test('the owner can remove an existing logo without uploading a new one', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);
    $plan->update(['logo' => 'plan-logos/existing.png']);
    Storage::disk('public')->put('plan-logos/existing.png', 'fake-content');

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->assertSet('existingLogo', 'plan-logos/existing.png')
        ->call('removeLogo')
        ->call('save')
        ->assertHasNoErrors();

    $plan->refresh();
    expect($plan->logo)->toBeNull();
    Storage::disk('public')->assertMissing('plan-logos/existing.png');
});

test('a non-image file is rejected', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);

    Livewire::actingAs($owner)->test(Edit::class, ['plan' => $plan])
        ->set('newLogo', UploadedFile::fake()->create('logo.pdf', 100))
        ->call('save')
        ->assertHasErrors(['newLogo' => 'image']);

    expect($plan->fresh()->logo)->toBeNull();
});

test('the uploaded logo is shown on the public show page', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);
    $plan->update(['published' => true, 'active' => true, 'logo' => 'plan-logos/shown.png']);
    Storage::disk('public')->put('plan-logos/shown.png', 'fake-content');

    $this->get(route('plan.show', $plan))
        ->assertOk()
        ->assertSee($plan->logoUrl(), escape: false);
});

test('a plan without a logo does not render an image on the show page', function (): void {
    $owner = User::factory()->create();
    $plan = createOwnedPlan($owner);
    $plan->update(['published' => true, 'active' => true]);

    $response = $this->get(route('plan.show', $plan));

    // the plan's logo carries the plan title as alt text - the site brand
    // image in the sidebar (an instance's own public/logo.svg) does not count
    $response->assertOk();
    expect($response->getContent())->not->toContain('alt="'.e($plan->title).'"');
});
