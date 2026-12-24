<?php

namespace urgesta\optionsource\services;

/**
 * Runs a Twig snippet once per request and keeps the answer.
 *
 * The renderer is a callable that takes the snippet and its variables and returns the printed text.
 * The plugin sets it to Craft's own Twig renderer. Tests set it to a plain function.
 */
class OptionSource
{
    /** @var (callable(string, array<string, mixed>): string)|null */
    public static $renderer = null;

    /** @var array<string, array{options: array, error: ?string}> */
    private static array $cache = [];

    /** @var int How many times a snippet was really rendered (for tests). */
    public static int $renders = 0;

    /**
     * @param string $twig The snippet from the field's settings
     * @param array<string, mixed> $vars Variables given to the snippet
     * @param string $contextKey Tells apart the places the same snippet is used (element id and site id)
     * @return array{options: array<int, array{label: string, value: string, default: string}>, error: ?string}
     */
    public function resolve(string $twig, array $vars = [], string $contextKey = ''): array
    {
        $key = sha1($twig . "\0" . $contextKey);
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        if (trim($twig) === '') {
            return self::$cache[$key] = ['options' => [], 'error' => 'No Twig snippet has been entered in the field settings.'];
        }
        if (self::$renderer === null) {
            return self::$cache[$key] = ['options' => [], 'error' => 'No renderer is set.'];
        }

        try {
            self::$renders++;
            $text = (self::$renderer)($twig, $vars);
            $result = ['options' => OptionParser::parse($text), 'error' => null];
        } catch (\Throwable $e) {
            $result = ['options' => [], 'error' => $e->getMessage()];
        }

        return self::$cache[$key] = $result;
    }

    /** Runs a snippet straight away, without the cache, for the settings preview. Same result shape as resolve(). */
    public function preview(string $twig): array
    {
        $key = sha1($twig . "\0__preview__");
        unset(self::$cache[$key]);
        return $this->resolve($twig, ['field' => null, 'element' => null], '__preview__');
    }

    /** Forgets every answer. The plugin calls this before each queue job. */
    public static function flush(): void
    {
        self::$cache = [];
    }
}
