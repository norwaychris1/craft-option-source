<?php

namespace urgesta\optionsource\fields;

use Craft;
use craft\base\ElementInterface;
use craft\fields\Dropdown;
use craft\helpers\Cp;

/** A Dropdown whose options come from a Twig snippet. */
class OptionSourceDropdown extends Dropdown
{
    use DynamicOptions;

    public static function displayName(): string
    {
        return Craft::t('urgesta-option-source', 'Dropdown (Twig)');
    }

    /**
     * Craft shows a blank when the saved value is not valid. Here the saved value stays selected,
     * marked as no longer in the list, so saving the entry does not drop it.
     */
    protected function renderDynamicInput(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $saved = self::savedValues($value);
        if ($value->valid || $saved === []) {
            return parent::inputHtml($value, $element, $inline);
        }

        $options = $this->translatedOptions(true, $value, $element);
        foreach ($options as &$option) {
            if (isset($option['value']) && $option['value'] === '') {
                $option['value'] = '__blank__';
            }
        }
        unset($option);

        return Cp::selectizeHtml([
            'id' => $this->getInputId(),
            'describedBy' => $this->describedBy,
            'name' => $this->handle,
            'value' => $saved[0],
            'options' => $options,
        ]);
    }
}
