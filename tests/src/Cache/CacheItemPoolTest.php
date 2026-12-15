<?php

declare(strict_types=1);

/**
 * Derafu: Twig - Twig Environment, Extensions and Lint Tools for PHP.
 *
 * Copyright (c) 2025 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsTwig\Cache;

use Derafu\Twig\Cache\CacheItemPool;
use Derafu\Twig\Support\ProjectDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The cache in files is, by default, in the `var/cache` of the project.
 */
#[CoversClass(CacheItemPool::class)]
#[UsesClass(ProjectDirectory::class)]
final class CacheItemPoolTest extends TestCase
{
    public function testByDefaultItsFilesAreInTheVarCacheOfTheProject(): void
    {
        // A namespace of its own, so a directory that another run left does
        // not answer for this one.
        $namespace = 'derafu_twig_test_' . bin2hex(random_bytes(4));
        $directory = ProjectDirectory::path() . '/var/cache/' . $namespace;
        $pool = new CacheItemPool($namespace);

        try {
            $item = $pool->getItem('key');
            $item->set('value');
            $this->assertTrue($pool->save($item));

            $this->assertSame('value', (new CacheItemPool($namespace))->getItem('key')->get());
            $this->assertDirectoryExists($directory);
        } finally {
            $pool->clear();
            if (is_dir($directory)) {
                $this->removeDirectory($directory);
            }
        }
    }

    public function testTheDirectoryCanBeGiven(): void
    {
        $directory = sys_get_temp_dir() . '/derafu-twig-pool-' . bin2hex(random_bytes(4));
        $pool = new CacheItemPool('own', 3600, $directory);

        try {
            $item = $pool->getItem('key');
            $item->set('value');
            $pool->save($item);

            $this->assertDirectoryExists($directory . '/own');
        } finally {
            $pool->clear();
            $this->removeDirectory($directory);
        }
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? $this->removeDirectory($entry) : unlink($entry);
        }
        rmdir($directory);
    }
}
