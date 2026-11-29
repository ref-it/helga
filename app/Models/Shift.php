<?php

namespace App\Models;

use App\Support\DescriptionSanitizer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property-read Plan $plan
 */
#[Fillable([
    'type',
    'title',
    'group',
    'description',
    'start',
    'end',
    'team_size',
    'requires_health_certificate',
    'requires_clothing_size',
    'unsubscribe_lock_hours',
])]
class Shift extends Model
{
    /**
     * Mirrors the DB column default so that shifts created without an
     * explicit value (CSV import, tests) already have a usable in-memory
     * value - Eloquent doesn't re-read column defaults after an insert.
     */
    protected $attributes = [
        'unsubscribe_lock_hours' => 24,
    ];

    protected function casts(): array
    {
        return [
            'requires_health_certificate' => 'boolean',
            'requires_clothing_size' => 'boolean',
            'description' => DescriptionSanitizer::CAST,
        ];
    }

    /**
     * Export shifts
     *
     * The category goes into the csv as its name, not as the ShiftCategory
     * id that `type` actually holds - that id belongs to this plan and means
     * nothing in the plan the file gets imported into, and a name is what
     * someone hand-editing the file can reasonably type. The import resolves
     * it back to an id.
     *
     * @param  Collection<array-key, string>  $categoryNames  ShiftCategory id => name
     * @return list<mixed>
     */
    public function export(Collection $categoryNames): array
    {
        return [
            'shift', '', $categoryNames[$this->type] ?? $this->type, $this->title, $this->description,
            $this->start, $this->end, $this->team_size, $this->requires_health_certificate,
            $this->requires_clothing_size,
        ];
    }

    /**
     * {@inheritDoc}
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        // Empty types
        if (empty($this->type)) {
            $this->type = '';
        }

        return parent::save($options);
    }

    /**
     * Shift belongs to a plan
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Shift can have many subscriptions
     *
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Whether the given user already has a subscription for this shift.
     * Subscribing stays anonymous, so this matches on the user's email -
     * the only identity a subscription and a logged-in user share.
     */
    public function isSubscribedBy(?User $user): bool
    {
        return $user instanceof User && $this->subscriptions->contains('email', $user->email);
    }

    /**
     * Whether the shift's period is over - nobody can sign themselves up
     * for it any more (an organiser adding someone by hand is not affected).
     */
    public function hasEnded(): bool
    {
        return strtotime((string) $this->end) < time();
    }

    /**
     * Whether the given visitor can still sign up for this shift - the shift
     * must not be over, a slot must be free and they must not be on it
     * already.
     *
     * This reads the loaded `subscriptions` relation so that rendering a
     * whole plan costs no extra query per shift; the sign-up form itself
     * re-checks the occupancy against the database before creating
     * anything.
     */
    public function isOpenFor(?User $user): bool
    {
        return ! $this->hasEnded()
            && $this->subscriptions->count() < $this->team_size
            && ! $this->isSubscribedBy($user);
    }

    /**
     * Whether a subscriber may currently remove themselves from this shift -
     * the plan must allow self-unsubscription, and this shift's own
     * unsubscribe lock window (hours before start) must not have begun yet.
     */
    public function selfUnsubscribeAllowed(): bool
    {
        return $this->plan->allow_unsubscribe
            && strtotime($this->start) > strtotime("+{$this->unsubscribe_lock_hours} hours");
    }
}
