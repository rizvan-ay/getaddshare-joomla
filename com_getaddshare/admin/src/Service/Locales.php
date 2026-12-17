<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Maps Joomla language tags and browser preferences to the locales of the widget application.
 */
final class Locales
{
    public const SUPPORTED = ['de', 'pl', 'en', 'fr', 'es', 'it', 'tr', 'ru', 'zh', 'ja', 'ar'];

    /**
     * Converts a Joomla language tag such as "de-DE" into a supported locale, or null.
     */
    public static function fromTag(?string $tag): ?string
    {
        $code = strtolower((string) preg_split('/[-_]/', trim((string) $tag))[0]);

        return \in_array($code, self::SUPPORTED, true) ? $code : null;
    }

    /**
     * Picks the best supported locale from an Accept-Language header, honouring quality values.
     */
    public static function fromAcceptLanguage(string $header): ?string
    {
        $preferences = [];

        foreach (explode(',', $header) as $index => $preference) {
            $parts = array_map('trim', explode(';', $preference));
            $tag   = strtolower($parts[0] ?? '');

            if (!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $tag)) {
                continue;
            }

            $quality = 1.0;

            if (isset($parts[1])) {
                if (!preg_match('/^q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/i', $parts[1], $matches)) {
                    continue;
                }

                $quality = (float) $matches[1];
            }

            if ($quality <= 0) {
                continue;
            }

            $code = explode('-', $tag)[0];

            if (\in_array($code, self::SUPPORTED, true)) {
                $preferences[] = ['locale' => $code, 'quality' => $quality, 'index' => $index];
            }
        }

        usort(
            $preferences,
            static fn (array $left, array $right): int => ($right['quality'] <=> $left['quality']) ?: ($left['index'] <=> $right['index'])
        );

        return $preferences[0]['locale'] ?? null;
    }

    /**
     * Resolves the locale for visitors: site language first, then the browser, then German.
     */
    public static function forVisitor(?string $siteTag, string $acceptLanguage): string
    {
        return self::fromTag($siteTag) ?? self::fromAcceptLanguage($acceptLanguage) ?? 'de';
    }

    /**
     * Resolves the locale for the administrator interface, falling back to English.
     */
    public static function forAdministrator(?string $tag): string
    {
        return self::fromTag($tag) ?? 'en';
    }
}
