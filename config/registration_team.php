<?php

declare(strict_types=1);

function burnout_registration_team_name(?string $name): ?string
{
    $name = trim($name ?? '');
    if (preg_match('/^[\s\p{Z}.,*\-]*$/u', $name) === 1
        || preg_match('/^sin[\s\p{Z}]+equipo$/iu', $name) === 1) {
        return null;
    }

    return $name;
}
