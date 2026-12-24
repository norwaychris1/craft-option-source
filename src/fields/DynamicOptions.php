<?php

namespace urgesta\optionsource\fields;

use Craft;
use craft\base\ElementInterface;
use craft\fields\data\MultiOptionsFieldData;
use craft\fields\data\OptionData;
use craft\helpers\Cp;
use craft\helpers\Html;
use urgesta\optionsource\services\OptionParser;
use urgesta\optionsource\services\OptionSource;

/**
 * Shared by the four field types. The options come from a Twig snippet in the field's settings,
 * not from a table of options.
 *
 * - The snippet is rendered once a request (once per entry if "perElement" is on).
 * - A saved value that is no longer in the list is kept and shown with a note, never dropped on save.
 * - If the snippet fails, an admin sees the error and everyone else sees an empty field. The saved
 *   values are posted back unchanged, so saving the entry loses nothing.
 */
trait DynamicOptions
{
    /** @var string The Twig snippet that prints the options */
    public string $optionsTwig = '';

    /** @var bool Whether the snippet depends on the entry being edited (it then gets an `element` variable) */
    public bool $perElement = false;

    /** @var string Values selected on a new entry, one per line (or comma separated). Only values in the list count. */
    public string $defaultSelection = '';

    private ?ElementInterface $osElement = null;

    /** @var array{options: array, error: ?string}|null */
    private ?array $osResult = null;

    public function settingsAttributes(): array
    {
        $attributes = array_diff(parent::settingsAttributes(), ['options', 'customOptions']);
        $attributes[] = 'optionsTwig';
        $attributes[] = 'perElement';
        $attributes[] = 'defaultSelection';
        return array_values($attributes);
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = ['optionsTwig', 'required'];
        $rules[] = ['optionsTwig', 'validateOptionsTwig'];
        $rules[] = ['perElement', 'boolean'];
        $rules[] = ['defaultSelection', 'string'];
        return $rules;
    }

    /** Refuses a snippet that is not valid Twig, so the mistake shows on the settings page. */
    public function validateOptionsTwig(): void
    {
        try {
            $twig = Craft::$app->getView()->getTwig();
            $twig->parse($twig->tokenize(new \Twig\Source($this->optionsTwig, 'options')));
        } catch (\Throwable $e) {
            $this->addError('optionsTwig', Craft::t('urgesta-option-source', 'This is not valid Twig: {message}', ['message' => $e->getMessage()]));
        }
    }

    public function getSettingsHtml(): ?string
    {
        $view = Craft::$app->getView();
        // Craft puts every id in the settings form under a namespace, so the script must use the same ids.
        $btnId = json_encode($view->namespaceInputId('os-preview-btn'));
        $outId = json_encode($view->namespaceInputId('os-preview-out'));
        $twigId = json_encode($view->namespaceInputId('options-twig'));
        $html = Cp::textareaFieldHtml([
            'label' => Craft::t('urgesta-option-source', 'Options (Twig)'),
            'instructions' => Craft::t('urgesta-option-source', 'Print the options as JSON, or one per line as "Label | value". The snippet runs once a request.'),
            'id' => 'options-twig',
            'name' => 'optionsTwig',
            'value' => $this->optionsTwig,
            'rows' => 10,
            'class' => ['code'],
            'required' => true,
            'errors' => $this->getErrors('optionsTwig'),
        ]);

        // Live preview: runs the snippet as written in the box, without saving, and lists what it returns.
        $html .= Html::tag('div',
            Html::button(Craft::t('urgesta-option-source', 'Preview the options'), ['type' => 'button', 'id' => 'os-preview-btn', 'class' => 'btn small']) .
            Html::tag('div', '', ['id' => 'os-preview-out', 'class' => 'os-preview', 'aria-live' => 'polite']),
            ['class' => 'field']
        );
        $url = json_encode(\craft\helpers\UrlHelper::actionUrl('urgesta-option-source/preview/run'));
        $view->registerJs(<<<JS
(function () {
  var btn = document.getElementById($btnId);
  if (!btn) return;
  btn.addEventListener('click', function () {
    var out = document.getElementById($outId);
    out.textContent = '...';
    Craft.sendActionRequest('POST', $url, {data: {twig: document.getElementById($twigId).value}})
      .then(function (r) {
        var d = r.data;
        out.textContent = '';
        if (d.error) { var e = document.createElement('p'); e.className = 'error'; e.textContent = d.error; out.appendChild(e); return; }
        var p = document.createElement('p');
        p.textContent = d.options.length + (d.options.length === 1 ? ' option' : ' options');
        out.appendChild(p);
        var ul = document.createElement('ul');
        d.options.slice(0, 50).forEach(function (o) { var li = document.createElement('li'); li.textContent = o.label + ' (' + o.value + ')'; ul.appendChild(li); });
        out.appendChild(ul);
      })
      .catch(function (err) { out.textContent = (err.response && err.response.data && err.response.data.message) || 'The preview failed.'; });
  });
})();
JS);

        $html .= Cp::textareaFieldHtml([
            'label' => Craft::t('urgesta-option-source', 'Default value'),
            'instructions' => Craft::t('urgesta-option-source', 'Values selected on a new entry, one per line. Values that are not in the list are ignored.'),
            'id' => 'default-selection',
            'name' => 'defaultSelection',
            'value' => $this->defaultSelection,
            'rows' => 2,
            'class' => ['code'],
        ]);

        return $html . Cp::lightswitchFieldHtml([
            'label' => Craft::t('urgesta-option-source', 'The options depend on the entry'),
            'instructions' => Craft::t('urgesta-option-source', 'Switch this on to get an `element` variable in the snippet. The snippet then runs once for each entry.'),
            'id' => 'per-element',
            'name' => 'perElement',
            'on' => $this->perElement,
        ]);
    }

    protected function defaultValue(): array|string|null
    {
        $values = OptionParser::defaultValues($this->defaultSelection, $this->options());
        if (static::$multi) {
            return $values;
        }
        return $values[0] ?? null;
    }

    /** @return string[] The values the list allows right now */
    private function allowedValues(): array
    {
        return array_map(static fn(array $o): string => (string)$o['value'], $this->options());
    }

    public function getContentGqlMutationArgumentType(): array|\GraphQL\Type\Definition\Type
    {
        $values = array_map(static fn(string $v): string => '“' . $v . '”', $this->allowedValues());
        return [
            'name' => $this->handle,
            'type' => static::$multi ? \GraphQL\Type\Definition\Type::listOf(\GraphQL\Type\Definition\Type::string()) : \GraphQL\Type\Definition\Type::string(),
            'description' => implode("\n\n", array_filter([
                $this->instructions,
                Craft::t('app', 'The allowed values are [{values}]', ['values' => implode(', ', $values)]),
            ])),
        ];
    }

    public function getInputSchema(): array
    {
        $item = ['type' => 'string'];
        $values = $this->allowedValues();
        if ($values !== []) {
            $item['enum'] = $values;
        }
        return static::$multi ? ['type' => 'array', 'items' => $item] : $item;
    }

    /** The answer for the entry in hand: options and an error message (or null). */
    protected function dynamicResult(): array
    {
        $element = $this->osElement;
        $key = '';
        $vars = ['field' => $this];
        if ($this->perElement) {
            $vars['element'] = $element;
            $key = $element ? ($element->id ?? 'new') . '-' . ($element->siteId ?? '') : 'none';
        }
        return $this->osResult = (new OptionSource())->resolve($this->optionsTwig, $vars, $key);
    }

    protected function options(): array
    {
        return $this->dynamicResult()['options'];
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        $this->osElement = $element;
        return parent::normalizeValue($value, $element);
    }

    public function getStaticHtml(mixed $value, ?ElementInterface $element = null): string
    {
        $this->osElement = $element;
        return parent::getStaticHtml($value, $element);
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $this->osElement = $element;
        $result = $this->dynamicResult();
        if ($result['error'] !== null) {
            return $this->errorInputHtml($value, $result['error']);
        }
        return $this->renderDynamicInput($value, $element, $inline);
    }

    /** The normal input. The dropdown replaces this to keep a saved value that has left the list. */
    protected function renderDynamicInput(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        return parent::inputHtml($value, $element, $inline);
    }

    protected function translatedOptions(bool $encode = false, mixed $value = null, ?ElementInterface $element = null): array
    {
        $options = parent::translatedOptions($encode, $value, $element);
        foreach (OptionParser::staleOptions($this->options(), self::savedValues($value), [self::class, 'staleLabel']) as $stale) {
            $options[] = [
                'label' => $stale['label'],
                // Craft's own encodeValue() leaves a value that is not among the options as plain text, so this matches.
                'value' => $stale['value'],
                'color' => null,
                'icon' => null,
            ];
        }
        return $options;
    }

    public static function staleLabel(string $value): string
    {
        return Craft::t('urgesta-option-source', '{value} (no longer in the list)', ['value' => $value]);
    }

    /**
     * Craft refuses to save an entry whose option value is not in the list. Here a value that the entry
     * already had when it was last saved is allowed through, so an entry whose list has changed can still be
     * edited and the old value is kept. A value that is new and not in the list is still refused.
     */
    public function getElementValidationRules(): array
    {
        return [
            [
                function (ElementInterface $element) {
                    $current = self::invalidValues($element->getFieldValue($this->handle));
                    if ($current === []) {
                        return;
                    }
                    $kept = [];
                    if ($element->id) {
                        $original = Craft::$app->getElements()->getElementById((int)$element->id, get_class($element), $element->siteId);
                        if ($original) {
                            $kept = self::invalidValues($original->getFieldValue($this->handle));
                        }
                    }
                    if (array_diff($current, $kept) !== []) {
                        $element->addError($this->handle, Craft::t('yii', '{attribute} is invalid.', [
                            'attribute' => Craft::t('site', $this->name),
                        ]));
                    }
                },
            ],
        ];
    }

    /**
     * Craft drops a saved value that is not among the options when it saves a list field (checkboxes and
     * multi-select), unless custom options are on. Here such values are written back, so they are kept.
     */
    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        $serialized = parent::serializeValue($value, $element);
        if ($value instanceof MultiOptionsFieldData) {
            $extra = self::invalidValues($value);
            if ($extra !== []) {
                $serialized = array_merge((array)$serialized, $extra);
            }
        }
        return $serialized;
    }

    /** @return string[] Values of a normalized field value that are not among the options */
    protected static function invalidValues(mixed $value): array
    {
        $items = $value instanceof MultiOptionsFieldData ? iterator_to_array($value) : [$value];
        $values = [];
        foreach ($items as $item) {
            if ($item instanceof OptionData && !$item->valid && $item->value !== null && $item->value !== '') {
                $values[] = (string)$item->value;
            }
        }
        return $values;
    }

    /** @return string[] The saved values of a normalized field value */
    protected static function savedValues(mixed $value): array
    {
        $items = $value instanceof MultiOptionsFieldData ? iterator_to_array($value) : [$value];
        $values = [];
        foreach ($items as $item) {
            if ($item instanceof OptionData && $item->value !== null && $item->value !== '') {
                $values[] = (string)$item->value;
            }
        }
        return $values;
    }

    /**
     * The error line an admin sees. The message can hold text from the snippet's output or from
     * content an author wrote (an entry title, say), so it is always encoded.
     */
    public static function adminErrorHtml(string $error): string
    {
        return Html::tag('p', Html::encode(Craft::t('urgesta-option-source', 'The options snippet failed: {message}', ['message' => $error])), ['class' => 'error']);
    }

    /**
     * What the field shows when the snippet failed: the error for admins, nothing for authors,
     * and the saved values as hidden inputs so a save keeps them.
     */
    protected function errorInputHtml(mixed $value, string $error): string
    {
        $html = '';
        $user = Craft::$app->getUser();
        if ($user->getIsAdmin()) {
            $html .= self::adminErrorHtml($error);
        }

        $saved = self::savedValues($value);
        if ($this instanceof \craft\fields\Dropdown || $this instanceof \craft\fields\RadioButtons) {
            $html .= Html::hiddenInput($this->handle, $saved[0] ?? '__blank__');
        } else {
            $html .= Html::hiddenInput($this->handle, '');
            foreach ($saved as $v) {
                $html .= Html::hiddenInput($this->handle . '[]', $v);
            }
        }
        return $html;
    }
}
