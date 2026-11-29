<?php

namespace App\Livewire\Plan;

use App\Models\Plan;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Component;

class Create extends Component
{
    #[Validate('required|string')]
    public string $title = '';

    #[Validate('required|string|max:10000')]
    public string $description = '';

    #[Validate('nullable|email|max:200')]
    public string $contact_email = '';

    #[Validate('nullable|regex:/[0-9\s]{10,15}/')]
    public string $contact_phone = '';

    public bool $allow_unsubscribe = false;

    public bool $show_subscriber_names = false;

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'contact_email.email' => __('plan.contactEmailInvalid'),
            'contact_phone.regex' => __('plan.contactPhoneRegex'),
        ];
    }

    public function render(): View
    {
        return view('livewire.plan.create')->title(__('plan.heading'));
    }

    public function save(): RedirectResponse
    {
        // route requires auth:oidc - only logged-in users reach this
        $this->validate();

        $user = Auth::user();
        abort_if($user === null, 403);

        $plan = Plan::create([
            'user_id' => $user->id,
            'title' => $this->title,
            'description' => $this->description,
            'owner_email' => $user->email,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'allow_unsubscribe' => $this->allow_unsubscribe,
            'show_subscriber_names' => $this->show_subscriber_names,
        ]);

        // redirect with success message
        Flux::toast(variant: 'success', text: __('plan.successfullyCreated'));

        return to_route('plan.manage', $plan);
    }
}
