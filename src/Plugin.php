<?php

namespace urgesta\optionsource;

use Craft;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\queue\Queue;
use craft\services\Fields;
use craft\web\View;
use urgesta\optionsource\fields\OptionSourceCheckboxes;
use urgesta\optionsource\fields\OptionSourceDropdown;
use urgesta\optionsource\fields\OptionSourceMultiSelect;
use urgesta\optionsource\fields\OptionSourceRadioButtons;
use urgesta\optionsource\services\OptionSource;
use yii\base\Event;

/**
 * Option Source: dropdown, radio button, checkbox and multi-select fields whose options come from Twig.
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';

    public function init(): void
    {
        parent::init();

        // Run the snippet through Craft's own Twig, in site template mode so site functions and variables work.
        OptionSource::$renderer = static function (string $twig, array $vars): string {
            return Craft::$app->getView()->renderString($twig, $vars, View::TEMPLATE_MODE_SITE);
        };

        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            static function (RegisterComponentTypesEvent $event) {
                $event->types[] = OptionSourceDropdown::class;
                $event->types[] = OptionSourceRadioButtons::class;
                $event->types[] = OptionSourceCheckboxes::class;
                $event->types[] = OptionSourceMultiSelect::class;
            }
        );

        // A queue worker lives for many jobs, so each job starts with a clean answer.
        Event::on(Queue::class, Queue::EVENT_BEFORE_EXEC, static function () {
            OptionSource::flush();
        });
    }
}
