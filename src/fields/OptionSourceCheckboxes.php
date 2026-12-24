<?php

namespace urgesta\optionsource\fields;

use Craft;
use craft\fields\Checkboxes;

/** A Checkboxes whose options come from a Twig snippet. */
class OptionSourceCheckboxes extends Checkboxes
{
    use DynamicOptions;

    public static function displayName(): string
    {
        return Craft::t('urgesta-option-source', 'Checkboxes (Twig)');
    }
}
