<?php

namespace Iliaal\NameParser\Comparison;

enum Reason: string
{
    case Nickname = 'nickname';
    case FirstInitial = 'first_initial';
    case MiddleInitial = 'middle_initial';
    case MiddleMissing = 'middle_missing';
    case MiddleName = 'middle_name';
    case KnownByMiddleName = 'known_by_middle_name';
    case FirstName = 'first_name';
    case Surname = 'surname';
    case SurnamePart = 'surname_part';
    case SurnameOrder = 'surname_order';
    case WordPlacement = 'word_placement';
    case Spelling = 'spelling';
    case Suffix = 'suffix';
    case SuffixMissing = 'suffix_missing';
    case MissingPart = 'missing_part';
    case DifferentScripts = 'different_scripts';
    case Unreadable = 'unreadable';
}
