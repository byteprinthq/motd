<?php

declare(strict_types=1);

namespace ServerList;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Something cannot be done. The word has a sentence in resources/lang, "stops". */
final class Refused extends RuntimeException
{
    /** @param array<string, string|int> $names what the sentence names */
    public function __construct(public readonly string $word, public readonly array $names = [], public readonly int $status = 422)
    {
        parent::__construct($word);
    }

    public function sentence(): string
    {
        // Who can do something about it reads what; everybody else, whom to ask.
        $word = in_array($this->word, ['no_ports', 'no_port'], true) && request()->user()?->root_admin ? "{$this->word}_".(isset($this->names['ports']) ? 'page' : 'owner') : $this->word;

        return (string) trans("ext-motd::ui.stops.$word", $this->names);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $this->word, 'status' => (string) $this->status, 'detail' => $this->sentence()]]], $this->status);
    }

    public function report(): bool
    {
        return true;
    }
}
