<?php

namespace Iliaal\NameParser\Comparison;

/**
 * @internal
 */
final readonly class FoldedName
{
    /**
     * @param  list<FoldedWord>  $middle
     * @param  list<FoldedWord>  $given
     * @param  list<FoldedWord>  $surname
     * @param  list<FoldedWord>  $nickname
     * @param  list<string>  $suffix
     */
    public function __construct(
        public FoldedWord $first,
        public array $middle,
        public array $given,
        public array $surname,
        public array $nickname,
        public array $suffix,
        public string $text,
    ) {}
}
