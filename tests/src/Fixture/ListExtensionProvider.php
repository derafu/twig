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

use Derafu\Twig\Contract\ExtensionProviderInterface;
use Twig\Extension\ExtensionInterface;

/**
 * Provider of the extensions of a list that can change, which only gives them
 * to an environment without the extra extensions of Twig.
 */
final class ListExtensionProvider implements ExtensionProviderInterface
{
    /** @var list<ExtensionInterface> */
    public array $extensions = [];

    public function getExtensions(array $options = []): iterable
    {
        return ($options['extra'] ?? null) === false ? $this->extensions : [];
    }
}
