<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Validation\Rule;
use Pterodactyl\Extensions\Fields;

/** On the page of an egg: do its servers get this? */
final class EggFields extends Fields
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Empty: found out from the egg itself.
        return ['use' => ['nullable', Rule::in(['yes', 'no'])]];
    }
}
