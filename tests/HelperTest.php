<?php

use PHPUnit\Framework\TestCase;
use Simp\Multiform\lib\Helper;
use Simp\Multiform\lib\field\File;
use Simp\Multiform\lib\field\Select;
use Simp\Multiform\lib\field\Textarea;
use Simp\Multiform\lib\field\Text;
use Simp\Multiform\lib\form\Form;
use Simp\Multiform\lib\wrapper\FormStateSessionStore;
use Simp\Multiform\lib\wrapper\MultiStepFormWrapper;

final class HelperTest extends TestCase
{
    public function testEscapeHandlesNullBooleansAndHtmlSpecialCharacters(): void
    {
        self::assertSame('', Helper::escape(null));
        self::assertSame('true', Helper::escape(true));
        self::assertSame('&lt;Hi &amp; &quot;you&quot;&#039;&gt;', Helper::escape('<Hi & "you"\'>'));
    }

    public function testEscapeRejectsNonStringableValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Helper::escape(['unsafe']);
    }

    public function testRenderAttributesEscapesValuesAndUsesBooleanAttributeSyntax(): void
    {
        self::assertSame(
            ' disabled aria-disabled="false" title="A &amp; B"',
            Helper::renderAttributes([
                'disabled' => true,
                'aria-disabled' => false,
                'title' => 'A & B',
            ])
        );
    }

    public function testRenderAttributesRejectsInvalidNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Helper::renderAttributes(['bad name' => 'value']);
    }

    public function testRenderOptionsSupportsAssociativeAndListOptions(): void
    {
        self::assertSame(
            '<option value="mw">Malawi</option><option value="zm" selected>Zambia</option>',
            Helper::renderOptions(['mw' => 'Malawi', 'zm' => 'Zambia'], 'zm')
        );
        self::assertSame(
            '<option value="Red">Red</option><option value="Blue" selected>Blue</option>',
            Helper::renderOptions(['Red', 'Blue'], 'Blue')
        );
    }

    public function testCreateFieldCreatesAndConfiguresFieldFromSettings(): void
    {
        $field = Helper::createField([
            'type' => 'text',
            'label' => 'Full name',
            'html_class' => ['input', 'wide'],
            'required' => true,
        ]);

        self::assertInstanceOf(Text::class, $field);
        self::assertSame('Full name', $field->getLabel());
        self::assertSame(['input', 'wide'], $field->getHtmlClass());
        self::assertTrue($field->isRequired());
    }

    public function testRenderFieldPreservesAttributesProvidedToCreateField(): void
    {
        $field = Helper::createField([
            'type' => 'text',
            'attributes' => ['title' => 'My title example'],
        ]);

        self::assertStringContainsString('title="My title example"', Helper::renderField($field));
    }

    public function testCreateFieldSupportsDashedFieldTypes(): void
    {
        $field = Helper::createField(['type' => 'datetime-local']);

        self::assertSame('datetime-local', $field->getType());
    }

    public function testCreateFieldRejectsUnsupportedType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Helper::createField(['type' => 'unsupported']);
    }

    public function testCreateFieldRejectsUnsupportedSettings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Helper::createField(['type' => 'text', 'unknown' => 'value']);
    }

    public function testCreateFormBuildsBasicFormFromFieldObjectsAndSettings(): void
    {
        $existingField = new Text();
        $form = Helper::createForm(
            ['id' => 'contact', 'method' => 'POST', 'action' => '/submit'],
            [
                'existing' => $existingField,
                ['type' => 'email', 'name' => 'email', 'required' => true],
            ]
        );

        self::assertInstanceOf(Form::class, $form);
        self::assertSame('contact', $form->getAttribute('id'));
        self::assertSame('post', $form->getMethod());
        self::assertSame('/submit', $form->getAction());
        self::assertSame($existingField, $form->getField('existing'));
        self::assertSame('email', $form->getField('email')->getType());
        self::assertTrue($form->getField('email')->isRequired());
    }

    public function testCreateFormBuildsMultiStepFormFromGroupedFields(): void
    {
        $store = new class implements FormStateSessionStore {
            public function load(string $key): array
            {
                return [];
            }

            public function save(string $key, array $values): void
            {
            }

            public function clear(string $key): void
            {
            }
        };
        $existingField = new Text();
        $form = Helper::createForm(
            [
                'type' => 'multi-step',
                'store' => $store,
                'styles' => 'plain',
                'method' => 'GET',
                'id' => 'wizard',
                'step_parameter' => 'current_step',
            ],
            [
                'Details' => [$existingField, ['type' => 'email', 'name' => 'email']],
                ['title' => 'Finish', 'fields' => [['type' => 'submit']], 'icon' => '✓'],
            ]
        );

        self::assertInstanceOf(MultiStepFormWrapper::class, $form);
        $steps = $form->getSteps();
        self::assertCount(2, $steps);
        self::assertSame('Details', $steps[0]['title']);
        self::assertSame($existingField, $steps[0]['fields'][0]);
        self::assertSame('email', $steps[0]['fields'][1]->getType());
        self::assertSame('Finish', $steps[1]['title']);
        self::assertSame('✓', $steps[1]['icon']);
        $markup = $form->render('wizard-flow');
        self::assertStringContainsString('<form method="get" id="wizard"', $markup);
        self::assertStringContainsString('name="current_step"', $markup);
    }

    public function testCreateFormRequiresMultiStepStorage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Helper::createForm(['type' => 'multi-step'], ['Details' => []]);
    }

    public function testRenderFieldEscapesTextAndPreservesExplicitDatalistListAttribute(): void
    {
        $field = new Text();
        $field->setLabel('Search');
        $field->setHtmlId('search');
        $field->setAttribute('list', 'suggestions');

        self::assertSame(
            '<label for="search">Search</label><input list="suggestions" id="search" type="text" name="text" value="&lt;script&gt;" autocomplete="off" />',
            Helper::renderField($field, ['text' => '<script>'])
        );
    }

    public function testRenderFieldRendersTextareaAndSelectedOptions(): void
    {
        $textarea = new Textarea();
        $textarea->setHtmlId('bio');
        $select = new Select();
        $select->setList(['mw' => 'Malawi', 'zm' => 'Zambia']);

        self::assertStringContainsString('>&lt;hello&gt;</textarea>', Helper::renderField($textarea, ['textarea' => '<hello>']));
        self::assertStringContainsString('<option value="zm" selected>Zambia</option>', Helper::renderField($select, ['select' => 'zm']));
    }

    public function testFileInputDoesNotRenderSubmittedValue(): void
    {
        $field = new File();

        $markup = Helper::renderField($field, ['file' => '/tmp/private.txt']);

        self::assertStringContainsString('type="file"', $markup);
        self::assertStringNotContainsString('/tmp/private.txt', $markup);
    }
}
