<?php

declare(strict_types=1);

/**
 * Derafu: Twig - Twig Environment, Extensions and Lint Tools for PHP.
 *
 * Copyright (c) 2025 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsTwig\Extension;

use Derafu\Translation\Exception\Core\TranslatableRuntimeException;
use Derafu\Translation\TranslatableMessage;
use Derafu\Twig\Exception\TwigException;
use Derafu\Twig\Extension\TranslationExtension;
use Derafu\Twig\Node\TransDefaultDomainNode;
use Derafu\Twig\Node\TransNode;
use Derafu\Twig\NodeVisitor\TranslationDefaultDomainNodeVisitor;
use Derafu\Twig\TokenParser\TransDefaultDomainTokenParser;
use Derafu\Twig\TokenParser\TransTokenParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Twig\Compiler;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader as TwigArrayLoader;
use Twig\Markup;
use Twig\Node\Expression\ConstantExpression;

#[CoversClass(TranslationExtension::class)]
#[UsesClass(TwigException::class)]
#[CoversClass(TransDefaultDomainNode::class)]
#[CoversClass(TransDefaultDomainTokenParser::class)]
#[CoversClass(TranslationDefaultDomainNodeVisitor::class)]
#[CoversClass(TransNode::class)]
#[CoversClass(TransTokenParser::class)]
class TranslationExtensionTest extends TestCase
{
    private function createTranslator(): Translator
    {
        $translator = new Translator('es');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource(
            'array',
            ['Hello {name}!' => 'Hola {name}!'],
            'es',
            'messages+intl-icu'
        );
        $translator->addResource(
            'array',
            ['Bye {name}!' => 'Chau {name}!'],
            'es',
            'other+intl-icu'
        );
        $translator->addResource(
            'array',
            ['Save' => 'Guardar'],
            'es',
            'messages+intl-icu'
        );
        $translator->addResource(
            'array',
            ['Hello {name}!' => 'Bonjour {name}!'],
            'fr',
            'messages+intl-icu'
        );

        return $translator;
    }

    /**
     * @param array<string,mixed> $context
     */
    private function render(string $template, array $context, TranslationExtension $extension): string
    {
        $twig = new Environment(new TwigArrayLoader(['t.html.twig' => $template]));
        $twig->addExtension($extension);

        return $twig->render('t.html.twig', $context);
    }

    public function testTransFilterWithTranslator(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{{ 'Hello {name}!'|trans({'name': who}, 'messages+intl-icu') }}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hola Juan!', $html);
    }

    public function testTransFilterFallsBackToIcuWithoutTranslator(): void
    {
        $extension = new TranslationExtension();

        $html = $this->render(
            "{{ 'Hello {name}!'|trans({'name': who}) }}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hello Juan!', $html);
    }

    public function testTFunctionCreatesTranslatableMessage(): void
    {
        $extension = new TranslationExtension(null, null, 'en');

        $translatable = $extension->createTranslatable('Hello {name}!', ['name' => 'Juan']);

        $this->assertInstanceOf(TranslatableMessage::class, $translatable);
        $this->assertSame('Hello Juan!', (string) $translatable);
    }

    public function testDefaultDomainTagAppliesToFollowingTransCalls(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans_default_domain 'messages+intl-icu' %}"
            . "{{ 'Hello {name}!'|trans({'name': who}) }}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hola Juan!', $html);
    }

    public function testExplicitDomainOverridesDefaultDomainTag(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans_default_domain 'messages+intl-icu' %}"
            . "{{ 'Bye {name}!'|trans({'name': who}, 'other+intl-icu') }}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Chau Juan!', $html);
    }

    public function testDefaultDomainTagIsScopedToItsBlock(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $template = "{% trans_default_domain 'messages+intl-icu' %}"
            . '{% block inner %}'
            . "{% trans_default_domain 'other+intl-icu' %}"
            . "{{ 'Bye {name}!'|trans({'name': who}) }}"
            . '{% endblock %}'
            . "|{{ 'Hello {name}!'|trans({'name': who}) }}";

        $html = $this->render($template, ['who' => 'Juan'], $extension);

        $this->assertSame('Chau Juan!|Hola Juan!', $html);
    }

    public function testDefaultDomainTagAcceptsADynamicExpression(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            '{% trans_default_domain domainVariable %}'
            . "{{ 'Hello {name}!'|trans({'name': who}) }}",
            ['who' => 'Juan', 'domainVariable' => 'messages+intl-icu'],
            $extension
        );

        $this->assertSame('Hola Juan!', $html);
    }

    public function testDefaultDomainTagEvaluatesADynamicExpressionOnlyOnce(): void
    {
        $extension = new TranslationExtension($this->createTranslator());
        $counter = new class () {
            public int $count = 0;

            public function domain(): string
            {
                $this->count++;

                return 'messages+intl-icu';
            }
        };

        $html = $this->render(
            '{% trans_default_domain counter.domain() %}'
            . "{{ 'Hello {name}!'|trans({'name': who}) }}"
            . "{{ 'Hello {name}!'|trans({'name': who}) }}",
            ['who' => 'Juan', 'counter' => $counter],
            $extension
        );

        $this->assertSame('Hola Juan!Hola Juan!', $html);
        $this->assertSame(1, $counter->count);
    }

    public function testTransTagWithExplicitWithAndDomain(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans with {'name': who} from 'messages+intl-icu' %}Hello {name}!{% endtrans %}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hola Juan!', $html);
    }

    public function testTransTagWithoutWithOrDomain(): void
    {
        $extension = new TranslationExtension($this->createTranslator(), 'messages+intl-icu');

        $html = $this->render('{% trans %}Save{% endtrans %}', [], $extension);

        $this->assertSame('Guardar', $html);
    }

    public function testTransTagFallsBackToIcuWithoutTranslator(): void
    {
        $extension = new TranslationExtension();

        $html = $this->render(
            "{% trans with {'name': who} %}Hello {name}!{% endtrans %}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hello Juan!', $html);
    }

    public function testTransTagInheritsDefaultDomainTag(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans_default_domain 'messages+intl-icu' %}"
            . "{% trans with {'name': who} %}Hello {name}!{% endtrans %}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hola Juan!', $html);
    }

    public function testTransTagTakesADefaultDomainThatIsNotTheFirstOne(): void
    {
        $html = $this->render(
            "{% trans_default_domain 'other+intl-icu' %}{% trans with {'name': who} %}Bye {name}!{% endtrans %}",
            ['who' => 'Juan'],
            new TranslationExtension($this->createTranslator())
        );

        $this->assertSame('Chau Juan!', $html);
    }

    public function testADynamicDefaultDomainIsUsedByTheFilterWithAndWithoutArguments(): void
    {
        $html = $this->render(
            "{% trans_default_domain domain %}{{ 'Bye {name}!'|trans({'name': who}) }}|{{ 'Bye {name}!'|trans }}",
            ['who' => 'Juan', 'domain' => 'other+intl-icu'],
            new TranslationExtension($this->createTranslator())
        );

        $this->assertSame('Chau Juan!|Chau {name}!', $html);
    }

    public function testABlockInheritsTheDefaultDomainAndKeepsItsOwnToItself(): void
    {
        $extension = new TranslationExtension($this->createTranslator());
        $bye = "{{ 'Bye {name}!'|trans({'name': 'Ana'}) }}";

        $this->assertSame(
            'Chau Ana!',
            $this->render("{% trans_default_domain 'other+intl-icu' %}{% block a %}$bye{% endblock %}", [], $extension)
        );
        $this->assertSame(
            'Chau Ana!|Bye Ana!',
            $this->render("{% block a %}{% trans_default_domain 'other+intl-icu' %}$bye{% endblock %}|$bye", [], $extension)
        );
    }

    public function testAnIncludedTemplateDoesNotChangeTheDynamicDefaultDomainOfTheOneThatIncludesIt(): void
    {
        $twig = new Environment(new TwigArrayLoader([
            'page.html.twig' => "{% trans_default_domain pageDomain %}{% include 'part.html.twig' %}|{{ 'Bye {name}!'|trans({'name': 'Ana'}) }}",
            'part.html.twig' => "{% trans_default_domain partDomain %}{{ 'Bye {name}!'|trans({'name': 'Ana'}) }}",
        ]));
        $twig->addExtension(new TranslationExtension($this->createTranslator()));

        $this->assertSame(
            'Bye Ana!|Chau Ana!',
            $twig->render('page.html.twig', ['pageDomain' => 'other+intl-icu', 'partDomain' => 'messages+intl-icu'])
        );
    }

    public function testTheDefaultDomainOfABlockDoesNotReachTheNextBlock(): void
    {
        $bye = "{{ 'Bye {name}!'|trans({'name': 'Ana'}) }}";

        $this->assertSame('Chau Ana!|Bye Ana!', $this->render(
            "{% block a %}{% trans_default_domain 'other+intl-icu' %}$bye{% endblock %}|{% block b %}$bye{% endblock %}",
            [],
            new TranslationExtension($this->createTranslator())
        ));
    }

    public function testTheLocaleAndTheDomainThatAreGivenTakePrecedenceOverTheOnesOfTheExtension(): void
    {
        $extension = new TranslationExtension($this->createTranslator(), 'messages+intl-icu', 'es');

        $this->assertSame('Bonjour Ana!', $extension->trans('Hello {name}!', ['name' => 'Ana'], null, 'fr'));
        $this->assertSame('Chau Ana!', $extension->trans('Bye {name}!', ['name' => 'Ana'], 'other+intl-icu'));
        $this->assertSame('Bonjour Ana!', $extension->trans(new TranslatableMessage('Hello {name}!', ['name' => 'Ana'], 'messages+intl-icu'), [], null, 'fr'));
        $translatable = $extension->createTranslatable('Hello {name}!', [], 'other+intl-icu', 'fr');
        $this->assertSame(['other+intl-icu', 'fr'], [$translatable->getDomain(), $translatable->getDefaultLocale()]);
    }

    public function testTheLocaleOfTheExtensionIsUsedWhenTheCallDoesNotGiveOne(): void
    {
        $extension = new TranslationExtension($this->createTranslator(), 'messages+intl-icu', 'fr');

        $this->assertSame('Bonjour Ana!', $extension->trans('Hello {name}!', ['name' => 'Ana']));
        $this->assertSame('Bonjour Ana!', $extension->trans(new TranslatableMessage('Hello {name}!', ['name' => 'Ana'], 'messages+intl-icu')));
    }

    public function testATranslatableValueWithoutDomainDoesNotTakeTheDomainOfTheExtension(): void
    {
        $extension = new TranslationExtension($this->createTranslator(), 'other+intl-icu');

        $this->assertSame('Guardar', $extension->trans(new TranslatableMessage('Save')));
    }

    public function testTheLocaleOfTheExtensionWinsOverTheOneThatATranslatableValueUsesToBeFormatted(): void
    {
        $extension = new TranslationExtension($this->createTranslator(), null, 'fr');

        $this->assertSame('Bonjour Ana!', $extension->trans(new TranslatableMessage('Hello {name}!', ['name' => 'Ana'], 'messages+intl-icu', 'en')));
    }

    public function testAnErrorInsideTheTransTagIsReportedOnItsLine(): void
    {
        $twig = new Environment(new TwigArrayLoader(['t.html.twig' => "a\nb\n{% trans with {'name': missing.name} %}Hi{% endtrans %}"]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($this->createTranslator()));

        try {
            $twig->render('t.html.twig');
            $this->fail('A variable that does not exist must fail.');
        } catch (RuntimeError $error) {
            $this->assertSame(3, $error->getTemplateLine());
        }
    }

    public function testTransTagWithLocale(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans with {'name': who} from 'messages+intl-icu' into 'fr' %}Hello {name}!{% endtrans %}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Bonjour Juan!', $html);
    }

    public function testTransTagRejectsInterpolatedBody(): void
    {
        $extension = new TranslationExtension();
        $twig = new Environment(new TwigArrayLoader([
            'bad.html.twig' => '{% trans %}Hello {{ who }}!{% endtrans %}',
        ]));
        $twig->addExtension($extension);

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage(
            'The message inside a "trans" tag must be plain text: interpolating a Twig expression would make the '
            . 'translation id vary at runtime and never match an entry in the translation catalogue. Pass values '
            . 'through "with" instead, e.g. {% trans with {\'name\': user.name} %}Hello {name}!{% endtrans %} in "bad.html.twig" at line 1.'
        );

        $twig->render('bad.html.twig', ['who' => 'Juan']);
    }

    public function testATranslatableValueIsTranslatedWithItsOwnDomain(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            '{{ message|trans }}|{{ other|trans }}',
            [
                'message' => new TranslatableMessage('Save'),
                'other' => new TranslatableMessage('Bye {name}!', ['name' => 'Ana'], 'other+intl-icu'),
            ],
            $extension
        );

        $this->assertSame('Guardar|Chau Ana!', $html);
    }

    public function testWhatTFunctionMadeIsTranslatedWithTheDomainOfTheFunction(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{{ t('Save')|trans }}|{{ t('Bye {name}!', {'name': 'Ana'}, 'other+intl-icu')|trans }}",
            [],
            $extension
        );

        $this->assertSame('Guardar|Chau Ana!', $html);
    }

    public function testTheDomainOfTheTemplateDoesNotChangeTheOneOfATranslatableValue(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans_default_domain 'other+intl-icu' %}{{ message|trans }}|{{ 'Bye {name}!'|trans({'name': 'Ana'}) }}",
            ['message' => new TranslatableMessage('Save')],
            $extension
        );

        $this->assertSame('Guardar|Chau Ana!', $html);
    }

    public function testTheLocaleIsUsedForATranslatableValue(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{{ message|trans({}, null, 'fr') }}",
            ['message' => new TranslatableMessage('Hello {name}!', ['name' => 'Juan'])],
            $extension
        );

        $this->assertSame('Bonjour Juan!', $html);
    }

    public function testATranslatableValueWithoutATranslatorIsItsText(): void
    {
        $extension = new TranslationExtension();

        $html = $this->render(
            "{{ message|trans }}|{{ t('Hello {name}!', {'name': 'Ana'})|trans }}",
            ['message' => new TranslatableMessage('Save')],
            $extension
        );

        $this->assertSame('Save|Hello Ana!', $html);
    }

    /**
     * A translatable exception is translated like any translatable value, and
     * without a translator it is its message: never the dump that PHP makes of an
     * exception, with its file, line and trace.
     */
    public function testATranslatableExceptionIsItsMessageAndNeverItsDump(): void
    {
        $exception = new TranslatableRuntimeException(['Cannot read {file}.', 'file' => 'a.txt']);

        $withoutTranslator = $this->render('{{ error|trans }}', ['error' => $exception], new TranslationExtension());
        $this->assertSame('Cannot read a.txt.', $withoutTranslator);

        $translator = new Translator('es');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['Cannot read {file}.' => 'No se puede leer {file}.'], 'es', 'errors+intl-icu');
        $withTranslator = $this->render('{{ error|trans }}', ['error' => $exception], new TranslationExtension($translator));
        $this->assertSame('No se puede leer a.txt.', $withTranslator);
    }

    public function testNothingAndAnEmptyTextAreAnEmptyText(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $this->assertSame('', $extension->trans(null));
        $this->assertSame('', $extension->trans(''));
        $this->assertSame('[]', $this->render("[{{ nothing|trans }}{{ ''|trans }}]", ['nothing' => null], $extension));
    }

    public function testATextThatIsStringableIsTranslatedAsText(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render('{{ text|trans }}', ['text' => new Markup('Save', 'UTF-8')], $extension);

        $this->assertSame('Guardar', $html);
    }

    public function testParametersCanNotBeGivenForATranslatableValue(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $this->expectException(TwigException::class);

        $extension->trans(new TranslatableMessage('Save'), ['name' => 'Ana']);
    }

    public function testTheErrorOfTheParametersOfATranslatableValueIsReportedByTheTemplate(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        try {
            $this->render("{{ message|trans({'name': 'Ana'}) }}", ['message' => new TranslatableMessage('Save')], $extension);
            $this->fail('The parameters of a translatable value were accepted.');
        } catch (RuntimeError $e) {
            $this->assertInstanceOf(TwigException::class, $e->getPrevious());
        }
    }

    /**
     * What is a parameter of a text, and is translatable, is accepted: it is a
     * message inside the message, and it is translated too.
     */
    public function testATranslatableValueIsAcceptedAsAParameterOfAText(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{{ 'Hello {name}!'|trans({'name': name}, 'messages+intl-icu') }}",
            ['name' => new TranslatableMessage('Save')],
            $extension
        );

        $this->assertSame('Hola Guardar!', $html);
    }

    public function testTheDefaultDomainGoesInAFilterThatUsesNamedArguments(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans_default_domain 'other+intl-icu' %}{{ 'Bye {name}!'|trans(parameters: {'name': who}) }}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Chau Juan!', $html);
    }

    public function testTheDomainThatIsGivenByNameIsNotChangedByTheDefaultOne(): void
    {
        $extension = new TranslationExtension($this->createTranslator());

        $html = $this->render(
            "{% trans_default_domain 'other+intl-icu' %}{{ 'Hello {name}!'|trans(parameters: {'name': who}, domain: 'messages+intl-icu') }}",
            ['who' => 'Juan'],
            $extension
        );

        $this->assertSame('Hola Juan!', $html);
    }

    public function testTransTagRejectsAKeywordThatDoesNotExist(): void
    {
        $twig = new Environment(new TwigArrayLoader([
            'bad.html.twig' => '{% trans onto %}Hello{% endtrans %}',
        ]));
        $twig->addExtension(new TranslationExtension());

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Twig was looking for the "with", "from", or "into" keyword');

        $twig->render('bad.html.twig');
    }

    public function testTheMarkerOfTheDefaultDomainCompilesToNothing(): void
    {
        $twig = new Environment(new TwigArrayLoader());
        $compiler = new Compiler($twig);

        $source = $compiler->compile(new TransDefaultDomainNode(new ConstantExpression('domain', 1), 1))->getSource();

        $this->assertSame('', $source);
    }
}
