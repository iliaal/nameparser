<?php

namespace Iliaal\NameParser\Comparison;

final class NameComparator
{
    private readonly GivenNameComparer $givenComparer;

    /**
     * @param  iterable<array{string, string}>  $nicknames
     */
    public function __construct(iterable $nicknames = [])
    {
        $this->givenComparer = new GivenNameComparer($nicknames);
    }

    public function compare(NameParts $a, NameParts $b): Comparison
    {
        if (! NameFolder::isReadable($a) || ! NameFolder::isReadable($b)) {
            return new Comparison(Agreement::Unknown, [Reason::Unreadable]);
        }

        $foldedA = NameFolder::foldName($a);
        $foldedB = NameFolder::foldName($b);
        if ($foldedA === null || $foldedB === null) {
            return new Comparison(Agreement::Unknown, [Reason::MissingPart]);
        }

        if (NameFolder::hasDifferentScripts($foldedA, $foldedB)) {
            return new Comparison(Agreement::Unknown, [Reason::DifferentScripts]);
        }

        $surname = SurnameComparer::compare($foldedA->surname, $foldedB->surname);
        $given = $this->givenComparer->compare($foldedA, $foldedB);
        $suffix = SuffixComparer::compare($foldedA->suffix, $foldedB->suffix);

        if (
            $surname->agreement !== Agreement::Same
            && (! $given->has(Reason::MiddleName) || self::areFieldsSwapped($foldedA, $foldedB))
            && SurnameComparer::sameWordMultiset(
                [...$foldedA->given, ...$foldedA->surname],
                [...$foldedB->given, ...$foldedB->surname],
            )
        ) {
            $surname = new Comparison(Agreement::Possible, [Reason::WordPlacement]);
            $given = new Comparison(Agreement::Same);
        }

        return self::combine($surname, $given, $suffix);
    }

    private static function areFieldsSwapped(FoldedName $a, FoldedName $b): bool
    {
        return FoldedWord::sequencesEqual($a->given, $b->surname)
            && FoldedWord::sequencesEqual($a->surname, $b->given);
    }

    private static function combine(Comparison ...$parts): Comparison
    {
        $agreement = Agreement::Same;
        foreach ($parts as $part) {
            if ($part->agreement === Agreement::Different) {
                $agreement = Agreement::Different;
                break;
            }

            if ($part->agreement === Agreement::Possible) {
                $agreement = Agreement::Possible;
            }
        }

        $selected = [];
        foreach ($parts as $part) {
            if ($agreement === Agreement::Different && $part->agreement !== Agreement::Different) {
                continue;
            }

            foreach ($part->reasons as $reason) {
                $selected[$reason->value] = true;
            }
        }

        $reasons = [];
        foreach (Reason::cases() as $reason) {
            if (isset($selected[$reason->value])) {
                $reasons[] = $reason;
            }
        }

        return new Comparison($agreement, $reasons);
    }
}
