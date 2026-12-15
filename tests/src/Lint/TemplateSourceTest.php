<?php

declare(strict_types=1);

/**
 * Derafu: Twig - Twig Environment, Extensions and Lint Tools for PHP.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsTwig\Lint;

use Derafu\TestsTwig\Fixture\ComponentsTwig;
use Derafu\Twig\Cache\CacheItemPool;
use Derafu\Twig\Extension\TranslationExtension;
use Derafu\Twig\Lint\TemplateSource;
use Derafu\Twig\Node\TransDefaultDomainNode;
use Derafu\Twig\Node\TransNode;
use Derafu\Twig\NodeVisitor\TranslationDefaultDomainNodeVisitor;
use Derafu\Twig\Provider\DefaultExtensionProvider;
use Derafu\Twig\Provider\DirectoryComponentProvider;
use Derafu\Twig\Service\ComponentRegistrar;
use Derafu\Twig\Service\TwigCreator;
use Derafu\Twig\Service\TwigService;
use Derafu\Twig\Support\ProjectDirectory;
use Derafu\Twig\TokenParser\TransDefaultDomainTokenParser;
use Derafu\Twig\TokenParser\TransTokenParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;

/**
 * A template is read with the lines of its file, also when the environment
 * writes its code again before Twig parses it: the `<twig:...>` tags of the
 * components of several lines become one line.
 */
#[CoversClass(TemplateSource::class)]
#[UsesClass(TwigCreator::class)]
#[UsesClass(TwigService::class)]
#[UsesClass(ProjectDirectory::class)]
#[UsesClass(ComponentRegistrar::class)]
#[UsesClass(DirectoryComponentProvider::class)]
#[UsesClass(CacheItemPool::class)]
#[UsesClass(TranslationExtension::class)]
#[UsesClass(TranslationDefaultDomainNodeVisitor::class)]
#[UsesClass(TransDefaultDomainTokenParser::class)]
#[UsesClass(TransTokenParser::class)]
#[UsesClass(TransDefaultDomainNode::class)]
#[UsesClass(TransNode::class)]
#[UsesClass(DefaultExtensionProvider::class)]
final class TemplateSourceTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            foreach (scandir($directory) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    unlink($directory . '/' . $entry);
                }
            }
            rmdir($directory);
        }
    }

    /**
     * An environment with components, so the code is written again.
     */
    private function environment(string $source): Environment
    {
        $directory = sys_get_temp_dir() . '/derafu-twig-source-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $this->directories[] = $directory;
        file_put_contents($directory . '/t.html.twig', $source);

        return (ComponentsTwig::service([
            'extra' => false,
            'paths' => [$directory, ComponentsTwig::TEMPLATES],
        ]))->getTwig();
    }

    private function plain(string $source): Environment
    {
        $twig = new Environment(new ArrayLoader(['t.html.twig' => $source]));
        $twig->addExtension(new TranslationExtension());

        return $twig;
    }

    public function testWithoutComponentsTheLinesAreTheSame(): void
    {
        $template = TemplateSource::load($this->plain("a\n\n{{ b }}\nc"), 't.html.twig');

        $this->assertSame([1, 2, 3, 4], array_map($template->line(...), [1, 2, 3, 4]));
        $this->assertSame('{{ b }}', $template->text(3));
        $this->assertSame('t.html.twig', $template->name);
        $this->assertSame('t.html.twig', $template->file);
    }

    public function testATagOfSeveralLinesIsTheLineWhereItStarts(): void
    {
        $template = TemplateSource::load($this->environment(
            "<p>one</p>\n"                       // 1
            . "<twig:test-alert\n"              // 2
            . "    content=\"A\"\n"              // 3
            . "    type=\"info\"\n"              // 4
            . "/>\n"                             // 5
            . "<p>two</p>\n"                     // 6
            . "{{ three }}\n"                    // 7
            . "<twig:test-alert\n"              // 8
            . "    content=\"B\"\n"              // 9
            . "/>\n"                             // 10
            . "{{ four }}"                       // 11
        ), 't.html.twig');

        // Twig counts `<p>two</p>` as line 3, `{{ three }}` as 4 and `{{ four }}` as
        // 6, because each tag is one line.
        $this->assertSame(
            [1 => 1, 2 => 2, 3 => 6, 4 => 7, 5 => 8, 6 => 11],
            array_combine([1, 2, 3, 4, 5, 6], array_map($template->line(...), [1, 2, 3, 4, 5, 6]))
        );
    }

    /**
     * @param list<int> $lines
     * @return array<int, int>
     */
    private function lines(TemplateSource $template, array $lines): array
    {
        return array_combine($lines, array_map($template->line(...), $lines));
    }

    public function testTheLinesAreTheSameWhateverTheEndOfLineOfTheFile(): void
    {
        $lines = ['<p>one</p>', '<twig:test-alert', '    content="A"', '/>', '<p>two</p>'];

        foreach (["\n", "\r\n", "\r"] as $end) {
            $template = TemplateSource::load($this->environment(implode($end, $lines)), 't.html.twig');

            $this->assertSame([1 => 1, 2 => 2, 3 => 5], $this->lines($template, [1, 2, 3]), json_encode($end) ?: '');
            $this->assertSame('<p>two</p>', $template->text(3));
        }
    }

    public function testARepeatedLineIsMatchedWithTheOneAfterTheTag(): void
    {
        $template = TemplateSource::load($this->environment(
            "<p>same</p>\n"                     // 1
            . "<twig:test-alert\n"              // 2
            . "    content=\"A\"\n"              // 3
            . "/>\n"                             // 4
            . "<p>same</p>\n"                   // 5
            . "<p>other</p>\n"                  // 6
            . "<p>same</p>"                     // 7
        ), 't.html.twig');

        $this->assertSame([1 => 1, 2 => 2, 3 => 5, 4 => 6, 5 => 7], $this->lines($template, [1, 2, 3, 4, 5]));
    }

    public function testALineOfAComponentThatIsAlsoInTheRestOfTheFileIsNotTakenForIt(): void
    {
        $template = TemplateSource::load($this->environment(
            "<img\n"                             // 1
            . "    content=\"A\"\n"              // 2
            . "/>\n"                             // 3
            . "<twig:test-alert\n"              // 4
            . "    content=\"A\"\n"              // 5
            . "/>\n"                             // 6
            . "<img\n"                           // 7
            . "    content=\"A\"\n"              // 8
            . "/>\n"                             // 9
            . "<p>end</p>"                      // 10
        ), 't.html.twig');

        $this->assertSame(
            [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 7, 6 => 8, 7 => 9, 8 => 10],
            $this->lines($template, [1, 2, 3, 4, 5, 6, 7, 8])
        );
    }

    public function testATagAtTheStartAndAtTheEndOfTheFile(): void
    {
        $template = TemplateSource::load($this->environment(
            "<twig:test-alert\n"                // 1
            . "    content=\"A\"\n"              // 2
            . "/>\n"                             // 3
            . "  <p>middle</p>  \n"             // 4
            . "<twig:test-alert\n"              // 5
            . "    content=\"B\"\n"              // 6
            . "/>"                              // 7
        ), 't.html.twig');

        $this->assertSame([1 => 1, 2 => 4, 3 => 5], $this->lines($template, [1, 2, 3]));
        $this->assertSame('<p>middle</p>', $template->text(2));
        // A line that Twig does not have is itself.
        $this->assertSame(9, $template->line(9));
        $this->assertSame('', $template->text(9));
    }

    public function testTheTextOfALineIsTheOneThatTwigParsed(): void
    {
        $template = TemplateSource::load($this->environment(
            "<twig:test-alert\n    content=\"A\"\n/>\n{{ 'Close'|trans }}"
        ), 't.html.twig');

        $this->assertStringContainsString("{{ 'Close'|trans }}", $template->text(2));
    }

    public function testItGivesTheFileOfTheTemplate(): void
    {
        $directory = (string) realpath(ComponentsTwig::TEMPLATES);
        $twig = (new TwigCreator())->create(['extra' => false, 'paths' => [$directory]]);

        $template = TemplateSource::load($twig, 'components/test-alert.html.twig');

        $this->assertSame($directory . '/components/test-alert.html.twig', $template->file);
    }

    public function testATemplateThatCanNotBeParsedIsNotHidden(): void
    {
        $this->expectException(SyntaxError::class);

        TemplateSource::load($this->plain('{% trans %}{{ not_plain }}{% endtrans %}'), 't.html.twig');
    }

    public function testATemplateTooLargeToAlignKeepsTheLinesThatTwigGives(): void
    {
        // The tag of three lines is one line for Twig, so the line after it is the
        // second one: the fourth of the file when the lines are aligned.
        $source = "<twig:test-alert\n    content=\"A\"\n/>\n" . str_repeat("<p>x</p>\n", 2100);
        $small = TemplateSource::load($this->environment("<twig:test-alert\n    content=\"A\"\n/>\n<p>x</p>\n"), 't.html.twig');

        $this->assertSame(4, $small->line(2));
        // With too many lines to compare, the lines are the ones of Twig.
        $this->assertSame(2, TemplateSource::load($this->environment($source), 't.html.twig')->line(2));
    }
}
