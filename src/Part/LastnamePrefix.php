<?php

namespace Iliaal\NameParser\Part;

/**
 * a surname particle ("van", "de", "St.") renders in the dictionary form
 * supplied at map time, rather than being camelcased like a plain surname
 */
class LastnamePrefix extends Lastname
{
    use PreNormalized;
}
