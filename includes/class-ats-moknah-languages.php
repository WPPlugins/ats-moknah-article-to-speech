<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;

/**
 * Content language of an article, chosen per post in the ATS Options box.
 *
 * The code is sent to the Moknah API as postData.language. It decides which
 * preprocessing the article may use: today only Arabic offers Tashkeel.
 */
class Languages
{
    public const META_KEY = '_ats_moknah_language';

    /** Languages that offer Tashkeel (preprocessType 2). The API enforces the same rule. */
    private const TASHKEEL_LANGUAGES = ['ar'];

    /** Shown first in the list; the rest follow alphabetically. */
    private const PINNED = ['ar', 'en'];

    /** @var array<string, array{0:string, 1:string}>|null code => [English name, Arabic name] */
    private static ?array $data = null;

    private static function data(): array
    {
        if (self::$data === null) {
            $file = ATS_MOKNAH_PATH . 'includes/data/languages.php';
            $data = file_exists($file) ? include $file : [];
            self::$data = is_array($data) ? $data : [];
        }
        return self::$data;
    }

    /** 'AR', 'ar-JO', 'ar_SA' -> 'ar'. Anything that is not an offered language -> ''. */
    public static function normalize($code): string
    {
        if (!is_string($code)) {
            return '';
        }
        $base = strtolower(trim($code));
        $base = explode('-', str_replace('_', '-', $base))[0];
        return isset(self::data()[$base]) ? $base : '';
    }

    public static function isValid($code): bool
    {
        return self::normalize($code) !== '';
    }

    public static function supportsTashkeel($code): bool
    {
        return in_array(self::normalize($code), self::TASHKEEL_LANGUAGES, true);
    }

    /** @return string[] */
    public static function tashkeelLanguages(): array
    {
        return self::TASHKEEL_LANGUAGES;
    }

    /** Language name in the admin user's language (Arabic, then intl, then English). */
    public static function label($code): string
    {
        $code = self::normalize($code);
        if ($code === '') {
            return '';
        }
        [$english, $arabic] = self::data()[$code];
        $locale = function_exists('get_user_locale') ? (string)get_user_locale() : 'en_US';
        $ui = strtolower(substr($locale, 0, 2));

        if ($ui === 'ar') {
            return $arabic;
        }
        if ($ui !== 'en' && class_exists('\Locale')) {
            $name = (string)\Locale::getDisplayLanguage($code, $locale);
            if ($name !== '' && $name !== $code) {
                return function_exists('mb_convert_case')
                    ? mb_convert_case(mb_substr($name, 0, 1), MB_CASE_UPPER) . mb_substr($name, 1)
                    : ucfirst($name);
            }
        }
        return $english;
    }

    /**
     * Every offered language, ready for a <select>.
     *
     * @return array<string, string> code => label
     */
    public static function choices(): array
    {
        $rest = [];
        foreach (array_keys(self::data()) as $code) {
            if (!in_array($code, self::PINNED, true)) {
                $rest[$code] = self::label($code);
            }
        }
        if (class_exists('\Collator') && function_exists('get_user_locale')) {
            $collator = new \Collator((string)get_user_locale());
            uasort($rest, static fn($a, $b) => (int)$collator->compare($a, $b));
        } else {
            uasort($rest, 'strcasecmp');
        }

        $out = [];
        foreach (self::PINNED as $code) {
            if (isset(self::data()[$code])) {
                $out[$code] = self::label($code);
            }
        }
        return $out + $rest;
    }

    /**
     * Language saved for a post. A post generated with Tashkeel before the
     * language field existed was necessarily Arabic.
     */
    public static function forPost(int $post_id): string
    {
        $saved = self::normalize(get_post_meta($post_id, self::META_KEY, true));
        if ($saved !== '') {
            return $saved;
        }
        return get_post_meta($post_id, '_ats_moknah_preprocessing', true) === '2' ? 'ar' : '';
    }
}
