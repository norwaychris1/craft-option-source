<?php

namespace urgesta\optionsource\services;

/**
 * Turns the text a Twig snippet prints into a list of options.
 *
 * Two shapes are accepted:
 *  - JSON: a list of {"label": "...", "value": "..."} objects, a list of plain strings, or an object of value => label.
 *  - Lines: one option per line, written "Label | value", or just "Label" (the value is then the label).
 */
class OptionParser
{
    public const MAX_OPTIONS = 5000;

    /**
     * @return array<int, array{label: string, value: string, default: string}>
     * @throws OptionSourceException
     */
    public static function parse(string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        if ($text[0] === '[' || $text[0] === '{') {
            $pairs = self::fromJson($text);
        } else {
            $pairs = self::fromLines($text);
        }

        $options = [];
        $seen = [];
        foreach ($pairs as [$label, $value]) {
            $label = trim($label);
            $value = trim($value);
            if ($label === '' && $value === '') {
                continue;
            }
            if ($label === '') {
                $label = $value;
            }
            if (isset($seen[$value])) {
                continue; // The first option with a value wins.
            }
            $seen[$value] = true;
            $options[] = ['label' => $label, 'value' => $value, 'default' => ''];
            if (count($options) > self::MAX_OPTIONS) {
                throw new OptionSourceException(sprintf('The snippet returned more than %d options. Narrow the list.', self::MAX_OPTIONS));
            }
        }

        return $options;
    }

    /** @return array<int, array{0: string, 1: string}> */
    private static function fromJson(string $text): array
    {
        $data = json_decode($text, true);
        if (!is_array($data)) {
            throw new OptionSourceException('The snippet printed text that looks like JSON but is not valid JSON: ' . json_last_error_msg() . '.');
        }

        $pairs = [];
        if (array_is_list($data)) {
            foreach ($data as $i => $item) {
                if (is_scalar($item)) {
                    $pairs[] = [(string)$item, (string)$item];
                } elseif (is_array($item) && isset($item['value']) && is_scalar($item['value'])) {
                    $label = isset($item['label']) && is_scalar($item['label']) ? (string)$item['label'] : (string)$item['value'];
                    $pairs[] = [$label, (string)$item['value']];
                } else {
                    throw new OptionSourceException(sprintf('Item %d in the JSON list needs a "value" (and may have a "label").', $i + 1));
                }
            }
            return $pairs;
        }

        foreach ($data as $value => $label) {
            if (!is_scalar($label)) {
                throw new OptionSourceException(sprintf('The label for "%s" must be text.', $value));
            }
            $pairs[] = [(string)$label, (string)$value];
        }
        return $pairs;
    }

    /** @return array<int, array{0: string, 1: string}> */
    private static function fromLines(string $text): array
    {
        $pairs = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $cut = strrpos($line, '|');
            if ($cut === false) {
                $pairs[] = [$line, $line];
            } else {
                $pairs[] = [substr($line, 0, $cut), substr($line, $cut + 1)];
            }
        }
        return $pairs;
    }

    /**
     * Options for saved values that are no longer in the list, each marked so an editor sees it.
     *
     * @param array<int, array{value: mixed}> $known The current options
     * @param string[] $selected Saved values of the entry
     * @param callable(string): string $label Builds the visible label for one value
     * @return array<int, array{label: string, value: string, stale: true}>
     */
    public static function staleOptions(array $known, array $selected, callable $label): array
    {
        $knownValues = [];
        foreach ($known as $option) {
            if (isset($option['value'])) {
                $knownValues[(string)$option['value']] = true;
            }
        }

        $stale = [];
        foreach ($selected as $value) {
            $value = (string)$value;
            if ($value === '' || isset($knownValues[$value]) || isset($stale[$value])) {
                continue;
            }
            $stale[$value] = ['label' => $label($value), 'value' => $value, 'stale' => true];
        }
        return array_values($stale);
    }

    /**
     * The default selection from the settings text (one value per line or comma separated),
     * limited to values that are really in the list.
     *
     * @param array<int, array{value: mixed}> $known
     * @return string[]
     */
    public static function defaultValues(string $text, array $known): array
    {
        $knownValues = [];
        foreach ($known as $option) {
            $knownValues[(string)$option['value']] = true;
        }
        $out = [];
        foreach (preg_split('/[\r\n,]+/', $text) as $v) {
            $v = trim($v);
            if ($v !== '' && isset($knownValues[$v]) && !in_array($v, $out, true)) {
                $out[] = $v;
            }
        }
        return $out;
    }
}
