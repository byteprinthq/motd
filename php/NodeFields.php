<?php

declare(strict_types=1);

namespace ServerList;

use Pterodactyl\Extensions\Fields;

/** On the page of a node: not for the servers here. */
final class NodeFields extends Fields
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['off' => ['nullable', 'boolean']];
    }
}
