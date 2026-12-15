<?php

declare(strict_types=1);

/**
 * Derafu: Twig - Twig Environment, Extensions and Lint Tools for PHP.
 *
 * Copyright (c) 2025 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsTwig\Service;

use ArrayIterator;
use Derafu\TestsTwig\Fixture\Component\AlertComponent;
use Derafu\TestsTwig\Fixture\Component\GreetingComponent;
use Derafu\TestsTwig\Fixture\HonorificComponent;
use Derafu\TestsTwig\Fixture\LabelledComponent;
use Derafu\TestsTwig\Fixture\ListExtensionProvider;
use Derafu\TestsTwig\Fixture\ListTemplatePathProvider;
use Derafu\Twig\Cache\CacheItemPool;
use Derafu\Twig\Extension\MarkdownExtension;
use Derafu\Twig\Extension\TranslationExtension;
use Derafu\Twig\Extension\TwigExtension;
use Derafu\Twig\NodeVisitor\TranslationDefaultDomainNodeVisitor;
use Derafu\Twig\Provider\ArrayComponentProvider;
use Derafu\Twig\Provider\DefaultExtensionProvider;
use Derafu\Twig\Service\ComponentRegistrar;
use Derafu\Twig\Service\TwigCreator;
use Derafu\Twig\Support\ProjectDirectory;
use Derafu\Twig\TokenParser\TransDefaultDomainTokenParser;
use Derafu\Twig\TokenParser\TransTokenParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\UX\TwigComponent\Twig\ComponentExtension;
use Twig\Environment;
use Twig\Extra\CssInliner\CssInlinerExtension;
use Twig\Extra\Inky\InkyExtension;
use Twig\Extra\Intl\IntlExtension;
use Twig\Extra\String\StringExtension;
use Twig\Loader\FilesystemLoader;

/**
 * Creates the Twig environment from its options.
 */
#[CoversClass(TwigCreator::class)]
#[UsesClass(TranslationExtension::class)]
#[UsesClass(MarkdownExtension::class)]
#[UsesClass(TwigExtension::class)]
#[UsesClass(ComponentRegistrar::class)]
#[UsesClass(CacheItemPool::class)]
#[UsesClass(ProjectDirectory::class)]
#[UsesClass(ArrayComponentProvider::class)]
#[UsesClass(DefaultExtensionProvider::class)]
#[UsesClass(TranslationDefaultDomainNodeVisitor::class)]
#[UsesClass(TransDefaultDomainTokenParser::class)]
#[UsesClass(TransTokenParser::class)]
final class TwigCreatorTest extends TestCase
{
    /**
     * @return array<string>
     */
    private function paths(Environment $twig): array
    {
        $loader = $twig->getLoader();
        $this->assertInstanceOf(FilesystemLoader::class, $loader);

        return $loader->getPaths();
    }

    public function testTheOptionsOfTheConstructorAreTheOnesOfEveryEnvironmentUnlessTheyAreChanged(): void
    {
        $creator = new TwigCreator(['paths' => __DIR__, 'extra' => false]);

        $this->assertSame([__DIR__], $this->paths($creator->create()));
        $this->assertSame([dirname(__DIR__)], $this->paths($creator->create(['paths' => dirname(__DIR__)])));
        $this->assertSame([__DIR__, dirname(__DIR__)], $this->paths($creator->create(['paths' => [__DIR__, dirname(__DIR__)]])));
        $this->assertFalse($creator->create()->hasExtension(MarkdownExtension::class));
    }

    public function testWithoutPathsThereAreNoneWhenTheProjectHasNoTemplates(): void
    {
        $twig = (new TwigCreator())->create(['extra' => false]);

        $this->assertSame([], $this->paths($twig));
    }

    public function testWithoutPathsTheTemplatesOfTheProjectAreTheOnesThatAreUsed(): void
    {
        $templates = ProjectDirectory::path() . '/templates';
        if (file_exists($templates)) {
            $this->markTestSkipped('The project has its own templates directory.');
        }

        mkdir($templates);
        try {
            $twig = (new TwigCreator())->create(['extra' => false]);

            $this->assertSame([$templates], $this->paths($twig));
        } finally {
            rmdir($templates);
        }
    }

    public function testTheExtraExtensionsAreThereWhenTheyAreInstalled(): void
    {
        $twig = (new TwigCreator())->create(['paths' => __DIR__]);

        foreach ([
            MarkdownExtension::class,
            CssInlinerExtension::class,
            IntlExtension::class,
            StringExtension::class,
            InkyExtension::class,
        ] as $extension) {
            $this->assertTrue($twig->hasExtension($extension), $extension);
        }
    }

    public function testTheExtensionsThatAreGivenAreAdded(): void
    {
        $twig = (new TwigCreator())->create(['paths' => __DIR__, 'extra' => false, 'extensions' => [new TwigExtension()]]);

        $this->assertTrue($twig->hasExtension(TwigExtension::class));
        $this->assertTrue($twig->hasExtension(TranslationExtension::class));
    }

    private static function templates(): string
    {
        return dirname(__DIR__, 2) . '/fixtures/templates';
    }

    public function testTheComponentsAreRegisteredByTheRegistrar(): void
    {
        $twig = (new TwigCreator([], new ComponentRegistrar(new ArrayAdapter())))
            ->create(['paths' => self::templates(), 'extra' => false, 'components' => [AlertComponent::class]]);

        $this->assertSame(
            '<div class="alert alert-warning">Hi</div>',
            trim($twig->createTemplate('<twig:test-alert content="Hi" type="warning" />')->render())
        );
    }

    public function testWithoutComponentsTheRegistrarIsNotUsed(): void
    {
        $twig = (new TwigCreator([], new ComponentRegistrar(new ArrayAdapter())))
            ->create(['paths' => self::templates(), 'extra' => false]);

        $this->assertFalse($twig->hasExtension(ComponentExtension::class));
    }

    public function testComponentProvidersAreCombinedWithExplicitComponents(): void
    {
        $creator = new TwigCreator(
            ['paths' => self::templates(), 'extra' => false, 'components' => new ArrayComponentProvider([AlertComponent::class])],
            new ComponentRegistrar(new ArrayAdapter()),
            componentProviders: [new ArrayComponentProvider([GreetingComponent::class])]
        );

        $html = $creator->create()->createTemplate('<twig:test-alert content="Hi" type="info" /><twig:test-greeting name="world" />')->render();

        $this->assertStringContainsString('<div class="alert alert-info">Hi</div>', $html);
        $this->assertStringContainsString('<p>Hello WORLD</p>', $html);
    }

    public function testExtensionProvidersAreDeferredAndReceiveTheEnvironmentOptions(): void
    {
        $extension = new TwigExtension();
        $provider = new ListExtensionProvider();
        $creator = new TwigCreator(['extra' => false], extensionProviders: [$provider]);
        // Given after the creator exists: it is read when the environment is created.
        $provider->extensions[] = $extension;

        self::assertSame($extension, $creator->create()->getExtension(TwigExtension::class));
        // The provider receives the options: with the extra extensions it gives none.
        self::assertFalse((new TwigCreator(['extra' => true], extensionProviders: [$provider]))->create()->hasExtension(TwigExtension::class));
    }

    public function testWithAnExtensionProviderTheDefaultExtensionsAreNotAdded(): void
    {
        $twig = (new TwigCreator(['extra' => false], extensionProviders: [new ListExtensionProvider()]))->create();

        self::assertFalse($twig->hasExtension(TranslationExtension::class));
        self::assertTrue((new TwigCreator(['extra' => false]))->create()->hasExtension(TranslationExtension::class));
    }

    public function testAnEmptyCollectionOfComponentsRegistersNothing(): void
    {
        $twig = (new TwigCreator([], new ComponentRegistrar(new ArrayAdapter())))
            ->create(['paths' => self::templates(), 'extra' => false, 'components' => new ArrayIterator([])]);

        self::assertFalse($twig->hasExtension(ComponentExtension::class));
    }

    public function testEveryComponentThatIsGivenAndProvidedIsRegistered(): void
    {
        $creator = new TwigCreator(
            ['paths' => self::templates(), 'extra' => false, 'components' => [AlertComponent::class, LabelledComponent::class]],
            new ComponentRegistrar(new ArrayAdapter()),
            componentProviders: [new ArrayComponentProvider([GreetingComponent::class, HonorificComponent::class])]
        );

        $html = $creator->create()->createTemplate(
            '<twig:test-alert content="Hi" /><twig:labelledcomponent /><twig:test-greeting name="a" /><twig:test-honorific name="b" />'
        )->render();

        foreach (['<div class="alert alert-info">Hi</div>', '<b>From the class</b>', '<p>Hello A</p>', '<p>Dr. b|b</p>'] as $part) {
            self::assertStringContainsString($part, $html);
        }
    }

    public function testTheRegistrarThatIsGivenIsTheOneThatIsUsed(): void
    {
        $cache = new ArrayAdapter();
        $options = ['paths' => self::templates(), 'extra' => false, 'components' => [AlertComponent::class]];
        (new TwigCreator([], new ComponentRegistrar($cache)))->create($options);
        // The configuration that the cache of the registrar has is the one that
        // is used: here it has another template for the component.
        $item = $cache->getItem('derafu_twig_components_config_' . hash('sha256', AlertComponent::class));
        $config = $item->get();
        self::assertIsArray($config);
        self::assertIsArray($config['test-alert']);
        $config['test-alert']['template'] = 'components/test-alert-alt.html.twig';
        $cache->save($item->set($config));

        $twig = (new TwigCreator([], new ComponentRegistrar($cache)))->create($options);

        self::assertSame('<aside class="alert-alt">Hi</aside>', trim($twig->createTemplate('<twig:test-alert content="Hi" />')->render()));
    }

    public function testWithoutPathsTheTemplatesOfTheProjectAreUsed(): void
    {
        $templates = ProjectDirectory::path() . '/templates';

        self::assertSame(is_dir($templates) ? [$templates] : [], $this->paths((new TwigCreator())->create(['extra' => false])));
    }

    public function testARepeatedPathIsUsedOnce(): void
    {
        $twig = (new TwigCreator())->create(['paths' => [__DIR__, __DIR__, dirname(__DIR__)], 'extra' => false]);

        self::assertSame([__DIR__, dirname(__DIR__)], $this->paths($twig));
    }

    public function testExplicitExtensionsTakePrecedenceOverProviderExtensions(): void
    {
        $explicit = new TranslationExtension();
        $creator = new TwigCreator(['extra' => false, 'extensions' => [$explicit]]);
        self::assertSame($explicit, $creator->create()->getExtension(TranslationExtension::class));
    }

    public function testPathProvidersAreDeferredUntilTheEnvironmentIsCreated(): void
    {
        $provider = new ListTemplatePathProvider();
        $creator = new TwigCreator(['extra' => false], templatePathProvider: $provider);
        $provider->paths = [__DIR__];

        self::assertSame([__DIR__], $this->paths($creator->create()));
    }

    public function testExplicitPathsPrecedeContributedPathsWithoutRepeatingThem(): void
    {
        $provider = new ListTemplatePathProvider();
        $provider->paths = [__DIR__, dirname(__DIR__)];
        $creator = new TwigCreator(['extra' => false], templatePathProvider: $provider);
        self::assertSame([dirname(__DIR__), __DIR__], $this->paths($creator->create(['paths' => dirname(__DIR__)])));
    }
}
