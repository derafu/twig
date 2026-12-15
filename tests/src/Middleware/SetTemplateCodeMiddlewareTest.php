<?php

declare(strict_types=1);

/**
 * Derafu: Twig - Twig Environment, Extensions and Lint Tools for PHP.
 *
 * Copyright (c) 2025 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsTwig\Middleware;

use Derafu\Translation\Contract\TranslatableInterface;
use Derafu\Twig\Exception\TwigException;
use Derafu\Twig\Middleware\SetTemplateCodeMiddleware;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Throwable;

/**
 * The source of the template of the pages of the components goes in the request.
 */
#[CoversClass(SetTemplateCodeMiddleware::class)]
final class SetTemplateCodeMiddlewareTest extends TestCase
{
    private string $root;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/derafu-twig-middleware-' . bin2hex(random_bytes(4));
        $this->projectDir = $this->root . '/project';
        mkdir($this->projectDir . '/templates/pages/components', 0777, true);
        mkdir($this->root . '/outside');
        file_put_contents($this->projectDir . '/templates/pages/components/button.html.twig', '<button />');
        file_put_contents($this->projectDir . '/templates/pages/about.html.twig', '<p>About</p>');
        file_put_contents($this->root . '/outside/private.html.twig', 'PRIVATE');
        mkdir($this->projectDir . '/templates/pages/components-private');
        file_put_contents($this->projectDir . '/templates/pages/components-private/secret.html.twig', 'SECRET');
    }

    protected function tearDown(): void
    {
        foreach ([
            '/project/templates/pages/components/button.html.twig',
            '/project/templates/pages/about.html.twig',
            '/outside/private.html.twig',
            '/project/templates/pages/components-private/secret.html.twig',
        ] as $file) {
            unlink($this->root . $file);
        }
        foreach (['/project/templates/pages/components', '/project/templates/pages/components-private', '/project/templates/pages', '/project/templates', '/project', '/outside', ''] as $directory) {
            rmdir($this->root . $directory);
        }
    }

    private function process(string $path, mixed $projectDir = null): string
    {
        $middleware = new SetTemplateCodeMiddleware(new ParameterBag(['kernel.project_dir' => $projectDir ?? $this->projectDir]));
        $request = (new Psr17Factory())->createServerRequest('GET', 'http://localhost' . $path);

        return (string) $middleware->process($request, new TemplateSourceHandler())->getBody();
    }

    public function testTheSourceOfTheTemplateOfAComponentPageGoesInTheRequest(): void
    {
        $this->assertSame(
            "{# derafu_twig:templates/pages/components/button.html.twig #}\n\n<button />",
            $this->process('/components/button')
        );
    }

    /** @return array<string, array{string}> */
    public static function pathsWithoutASource(): array
    {
        return [
            'a page that is not of a component' => ['/about'],
            'a component that does not exist' => ['/components/missing'],
            'a page out of the components' => ['/components/../about'],
            'a file out of the project' => ['/components/../../../../outside/private'],
            'a directory whose name starts like the one of the components' => ['/components/../components-private/secret'],
        ];
    }

    #[DataProvider('pathsWithoutASource')]
    public function testARequestThatIsNotOfAComponentThatExistsGoesOnWithoutTheSource(string $path): void
    {
        $this->assertSame(TemplateSourceHandler::NONE, $this->process($path));
    }

    public function testAProjectDirectoryThatIsNotAStringIsATranslatableError(): void
    {
        $exception = null;
        try {
            $this->process('/components/button', ['not', 'a', 'string']);
        } catch (Throwable $e) {
            $exception = $e;
        }

        $this->assertInstanceOf(TwigException::class, $exception);
        $this->assertInstanceOf(TranslatableInterface::class, $exception);
        $this->assertSame('The parameter kernel.project_dir must be a string.', $exception->getMessage());
    }
}

/** Handler that answers with the source of the template that the request has. */
final class TemplateSourceHandler implements RequestHandlerInterface
{
    public const string NONE = '(no source)';

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $source = $request->getAttribute(SetTemplateCodeMiddleware::TEMPLATE_ATTRIBUTE);

        return new Response(200, [], is_string($source) ? $source : self::NONE);
    }
}
