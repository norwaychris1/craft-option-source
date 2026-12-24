<?php

namespace urgesta\optionsource\fields;

use Craft;
use craft\fields\MultiSelect;

/** A MultiSelect whose options come from a Twig snippet. */
class OptionSourceMultiSelect extends MultiSelect
{
    use DynamicOptions;

    public static function displayName(): string
    {
        return Craft::t('urgesta-option-source', 'Multi-select (Twig)');
    }
}
