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
use Symfony\UX\TwigComponent\Attribute\PreMount;

/**
 * A component whose public properties are variables of its template, with the
 * value that the component gives them.
 */
#[AsTwigComponent('test-exposed', exposePublicProps: true)]
final class ExposedComponent
{
    public string $name = '';

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    #[PreMount]
    public function upperName(array $data): array
    {
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = strtoupper($data['name']);
        }

        return $data;
    }
}
