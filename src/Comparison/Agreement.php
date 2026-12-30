<?php

namespace Iliaal\NameParser\Comparison;

enum Agreement: string
{
    case Same = 'same';
    case Possible = 'possible';
    case Different = 'different';
    case Unknown = 'unknown';
}
