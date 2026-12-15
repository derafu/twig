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

use Derafu\Twig\Contract\TemplatePathProviderInterface;

/** Provider of the template paths of a list that can change. */
final class ListTemplatePathProvider implements TemplatePathProviderInterface
{
    /** @var list<string> */
    public array $paths = [];

    public function getPaths(): array
    {
        return $this->paths;
    }
}
