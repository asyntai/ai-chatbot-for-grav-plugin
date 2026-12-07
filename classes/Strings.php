<?php
/**
 * The settings page's texts in the administrator's language.
 *
 * The texts live in languages.yaml under PLUGIN_ASYNTAI_AI_CHATBOT. They are
 * read here directly, so both admins (classic and Admin2) get the same text,
 * with English for any text a language does not have.
 *
 * @package    Grav\Plugin\AsyntaiAiChatbot
 * @copyright  Asyntai
 * @license    MIT
 */

namespace Grav\Plugin\AsyntaiAiChatbot;

use Grav\Common\Yaml;

class Strings
{
    const SECTION = 'PLUGIN_ASYNTAI_AI_CHATBOT';

    /** @var array|null Every language's texts, by language code. */
    private static $all = null;

    /** @var string The language in use for this request. */
    private static $language = 'en';

    /**
     * Use the language an administrator picked, for example "de", "pt-BR"
     * or "zh-Hans". A language without texts here falls back to English.
     *
     * @param string|null $code Language code.
     *
     * @return void
     */
    public static function useLanguage($code)
    {
        self::$language = self::match((string) $code);
    }

    /**
     * @return string
     */
    public static function language()
    {
        return self::$language;
    }

    /**
     * One text, with {name} placeholders filled in.
     *
     * @param string $key    Text key.
     * @param array  $params Placeholder values.
     *
     * @return string
     */
    public static function get($key, array $params = array())
    {
        $texts = self::texts();
        $text = isset($texts[$key]) ? $texts[$key] : $key;

        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * Every text in the language in use, English where one is missing.
     *
     * @return array
     */
    public static function texts()
    {
        $all = self::load();
        $english = isset($all['en']) ? $all['en'] : array();
        $own = isset($all[self::$language]) ? $all[self::$language] : array();

        return array_merge($english, array_filter($own, 'strlen'));
    }

    /**
     * The code of ours that fits $code best.
     *
     * @param string $code Language code.
     *
     * @return string
     */
    private static function match($code)
    {
        $code = strtolower(str_replace('_', '-', trim($code)));

        if ($code === '') {
            return 'en';
        }

        $all = self::load();

        if (isset($all[$code])) {
            return $code;
        }

        $primary = explode('-', $code)[0];

        // Traditional Chinese has no texts here: English, not Simplified.
        if ($primary === 'zh') {
            return in_array($code, array('zh-tw', 'zh-hk', 'zh-mo', 'zh-hant'), true) ? 'en' : 'zh';
        }

        // Norwegian Bokmål and Nynorsk.
        if ($primary === 'nb' || $primary === 'nn') {
            $primary = 'no';
        }

        return isset($all[$primary]) ? $primary : 'en';
    }

    /**
     * @return array
     */
    private static function load()
    {
        if (self::$all !== null) {
            return self::$all;
        }

        self::$all = array();
        $file = dirname(__DIR__) . '/languages.yaml';

        try {
            $data = is_file($file) ? Yaml::parse((string) file_get_contents($file)) : array();
        } catch (\Throwable $e) {
            $data = array();
        }

        foreach ((array) $data as $code => $sections) {
            if (is_array($sections) && isset($sections[self::SECTION]) && is_array($sections[self::SECTION])) {
                self::$all[strtolower((string) $code)] = array_map('strval', $sections[self::SECTION]);
            }
        }

        return self::$all;
    }
}
