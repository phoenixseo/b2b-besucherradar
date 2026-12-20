<?php
declare(strict_types=1);

final class I18n
{
    public const LANGS = ['de', 'en'];
    private static array $strings = [];
    private static string $lang = 'de';

    public static function init(string $lang): void
    {
        $lang = in_array($lang, self::LANGS, true) ? $lang : 'de';
        self::$lang = $lang;
        $file = __DIR__ . '/../lang/' . $lang . '.php';
        self::$strings = is_file($file) ? (array)require $file : [];
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    public static function t(string $key, array $vars = []): string
    {
        $s = self::$strings[$key] ?? $key;
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', (string)$v, $s);
        }
        return $s;
    }
}

function t(string $key, array $vars = []): string
{
    return I18n::t($key, $vars);
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
