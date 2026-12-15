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
 * A component with two methods before the mount, which change the same value.
 */
#[AsTwigComponent('test-honorific')]
final class HonorificComponent
{
    public string $name = '';

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    #[PreMount]
    public function trimName(array $data): array
    {
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    #[PreMount]
    public function addTitle(array $data): array
    {
        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = 'Dr. ' . $data['name'];
        }

        return $data;
    }
}
