<?php

namespace Iliaal\NameParser\Comparison;

final readonly class Comparison
{
    /**
     * @param  list<Reason>  $reasons
     */
    public function __construct(
        public Agreement $agreement,
        public array $reasons = [],
    ) {}

    public function has(Reason $reason): bool
    {
        return in_array($reason, $this->reasons, true);
    }
}
