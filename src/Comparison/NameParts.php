<?php

namespace Iliaal\NameParser\Comparison;

use Iliaal\NameParser\Name;
use Iliaal\NameParser\Part\GivenNamePart;

final readonly class NameParts
{
    public function __construct(
        public string $given,
        public string $surname,
        public string $middle = '',
        public string $suffix = '',
        public string $nickname = '',
    ) {}

    public static function fromName(Name $name): self
    {
        $given = '';
        $mids = [];
        foreach ($name->getParts() as $part) {
            if (! $part instanceof GivenNamePart) {
                continue;
            }

            $normalized = $part->normalize();
            if ($normalized === '') {
                continue;
            }

            if ($given === '') {
                $given = $normalized;
            } else {
                $mids[] = $normalized;
            }
        }

        return new self(
            $given,
            $name->getLastname(),
            implode(' ', $mids),
            $name->getSuffix(),
            $name->getNickname(),
        );
    }
}
