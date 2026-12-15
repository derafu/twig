<?php

declare(strict_types=1);

/**
 * Derafu: Twig - Twig Environment, Extensions and Lint Tools for PHP.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsTwig\Fixture;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * A component that does not say its name and has a value of its own, so its
 * template shows whether it is this class or only its template.
 */
#[AsTwigComponent]
final class LabelledComponent
{
    public string $label = 'From the class';
}
