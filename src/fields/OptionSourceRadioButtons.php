<?php

namespace urgesta\optionsource\fields;

use Craft;
use craft\fields\RadioButtons;

/** A RadioButtons whose options come from a Twig snippet. */
class OptionSourceRadioButtons extends RadioButtons
{
    use DynamicOptions;

    public static function displayName(): string
    {
        return Craft::t('urgesta-option-source', 'Radio Buttons (Twig)');
    }
}
