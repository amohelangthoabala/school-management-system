<?php

namespace App\Actions\People;

use App\Models\Guardian;

/**
 * A parent from the form's answers: finds or creates their login (one per
 * person, see CreateGuardian) and keeps what they wrote about themselves
 * (chief, work, other numbers…) without overwriting what's already known.
 */
class SaveParentAnswers
{
    public function __construct(private CreateGuardian $createGuardian) {}

    /**
     * @param  array<string, string>  $answers  the form's answers by key
     * @param  string  $prefix  "guardian" or "guardian2"
     */
    public function handle(array $answers, string $prefix): Guardian
    {
        $guardian = $this->createGuardian->handle([
            'name' => $answers["{$prefix}_name"],
            'phone' => $answers["{$prefix}_phone"],
            'email' => $answers["{$prefix}_email"] ?? null,
            'occupation' => $answers["{$prefix}_occupation"] ?? null,
        ]);

        $extra = collect(['reach', 'alt_phone', 'chief', 'chief_phone', 'postal_address', 'employer', 'work_phone', 'contact_method'])
            ->mapWithKeys(fn ($key) => [$key => $answers["{$prefix}_{$key}"] ?? null])
            ->filter()
            ->all();

        $guardian->fill([
            'national_id' => $guardian->national_id ?: ($answers["{$prefix}_id_number"] ?? null),
            'address' => $guardian->address ?: ($answers["{$prefix}_address"] ?? null),
            'occupation' => $guardian->occupation ?: ($answers["{$prefix}_occupation"] ?? null),
            'details' => [...($guardian->details ?? []), ...$extra],
        ])->save();

        return $guardian;
    }
}
