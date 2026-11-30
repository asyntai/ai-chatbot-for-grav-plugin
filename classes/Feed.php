<?php
/**
 * The signed, read-only feed Asyntai reads this site's pages from.
 *
 * Format: Asyntai store feed v1. The product feed is always empty (a Grav
 * site shares pages) and names the pages feed in `store.pages_url`.
 *
 * WHAT IS SENT. Only pages an anonymous visitor can open: published,
 * routable pages with no access rules on them or on a parent, no redirect
 * and no "noindex". The text is the page's own rendered content, without
 * the theme's menus and footer. On a multi-language site each language is
 * sent with its own address, the default language first.
 *
 * @package    Grav\Plugin\AsyntaiAiChatbot
 * @copyright  Asyntai
 * @license    MIT
 */

namespace Grav\Plugin\AsyntaiAiChatbot;

use Grav\Common\Grav;

class Feed
{
    /** How far a signed request's clock may drift, in seconds. */
    const CLOCK_SKEW = 300;

    /** Pages per feed page. Each one is rendered. */
    const PAGE_SIZE = 25;

    /** A site with more pages than this is answering wrongly. */
    const MAX_PAGES = 3000;

    /** Header keys that limit who may see a page. */
    const ACCESS_KEYS = array('access', 'login', 'permissions', 'private');

    /**
     * [status, body] for the product feed.
     *
     * @param array $query Query values.
     *
     * @return array
     */
    public static function products(array $query)
    {
        $refused = self::refuse($query);

        if ($refused !== null) {
            return $refused;
        }

        return array(200, array(
            'ok'         => true,
            'store'      => array(
                'name'      => self::siteName(),
                'url'       => State::siteUrl(),
                'currency'  => '',
                'version'   => defined('GRAV_VERSION') ? GRAV_VERSION : '',
                'pages_url' => State::pagesUrl(),
            ),
            'page'       => 1,
            'pages'      => 0,
            'total'      => 0,
            'categories' => array(),
            'products'   => array(),
        ));
    }

    /**
     * [status, body] for the pages feed.
     *
     * @param array $query Query values.
     *
     * @return array
     */
    public static function pages(array $query)
    {
        $refused = self::refuse($query);

        if ($refused !== null) {
            return $refused;
        }

        $page = max(1, (int) (isset($query['page']) ? $query['page'] : 1));
        $languages = self::languages();

        if ($languages === array('')) {
            $all = self::publicPages();
            $total = count($all);
            $pageCount = (int) ceil($total / self::PAGE_SIZE);
            $slice = array_slice($all, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        } else {
            // A multi-language site: each language is its own run of feed
            // pages, so every feed page is rendered in one language only.
            $counts = array();
            $total = 0;

            foreach ($languages as $code) {
                $counts[$code] = min(count(self::publicPages($code)), max(0, self::MAX_PAGES - $total));
                $total += $counts[$code];
            }

            $pageCount = 0;
            $slice = array();

            foreach ($counts as $code => $count) {
                $runs = (int) ceil($count / self::PAGE_SIZE);

                if ($page > $pageCount && $page <= $pageCount + $runs) {
                    $list = array_slice(self::publicPages($code), 0, $count);
                    $slice = array_slice($list, ($page - $pageCount - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
                }

                $pageCount += $runs;
            }
        }

        $items = array();

        foreach ($slice as $item) {
            $record = self::record($item);

            if ($record !== null) {
                $items[] = $record;
            }
        }

        return array(200, array(
            'ok'    => true,
            'page'  => $page,
            'pages' => $pageCount,
            'total' => $total,
            'items' => $items,
        ));
    }

    /**
     * [403, error] when the request is not a valid signed call, else null.
     * Signed over the raw query values, in a fixed order, before clamping.
     *
     * @param array $query Query values.
     *
     * @return array|null
     */
    private static function refuse(array $query)
    {
        $refused = self::checkSignature($query);

        if ($refused === null && self::maintenance()) {
            // 503, not 403: a 403 tells Asyntai the connection was removed.
            return array(503, array('ok' => false, 'error' => 'The site is in maintenance mode.'));
        }

        return $refused;
    }

    /**
     * @param array $query Query values.
     *
     * @return array|null
     */
    private static function checkSignature(array $query)
    {
        $tokens = State::acceptedTokens();

        if (!$tokens) {
            return array(403, array('ok' => false, 'error' => 'Sharing is switched off on this site.'));
        }

        $ts = isset($query['ts']) ? (string) $query['ts'] : '';

        if ($ts === '' || !ctype_digit($ts)) {
            return array(403, array('ok' => false, 'error' => 'Missing timestamp.'));
        }

        if (abs(time() - (int) $ts) > self::CLOCK_SKEW) {
            return array(403, array('ok' => false, 'error' => 'The request has expired.'));
        }

        $signed = 'page=' . (isset($query['page']) ? (string) $query['page'] : '')
            . '&limit=' . (isset($query['limit']) ? (string) $query['limit'] : '')
            . '&ids=' . (isset($query['ids']) ? (string) $query['ids'] : '')
            . '&ts=' . $ts;
        $sig = strtolower(isset($query['sig']) ? (string) $query['sig'] : '');

        foreach ($tokens as $token) {
            if ($sig !== '' && hash_equals(hash_hmac('sha256', $signed, $token), $sig)) {
                return null;
            }
        }

        return array(403, array('ok' => false, 'error' => 'Bad signature.'));
    }

    // -----------------------------------------------------------------
    // Which pages
    // -----------------------------------------------------------------

    /**
     * The site's languages, default first, or array('') when the site has
     * only one.
     *
     * @return array
     */
    public static function languages()
    {
        $language = Grav::instance()['language'];

        if (!$language->enabled() || !$language->getLanguages()) {
            return array('');
        }

        $codes = array_values(array_unique(array_map('strval', $language->getLanguages())));
        $default = (string) $language->getDefault();

        if ($default !== '' && in_array($default, $codes, true)) {
            $codes = array_values(array_diff($codes, array($default)));
            array_unshift($codes, $default);
        }

        return $codes;
    }

    /**
     * True when the site stores its pages as flex objects.
     *
     * @return bool
     */
    private static function flexPages()
    {
        return (string) Grav::instance()['config']->get('system.pages.type', 'regular') === 'flex';
    }

    /**
     * Make $code the active language, so page addresses and rendered text
     * follow it. Regular pages are built again in that language. Flex pages
     * are not: each one hands over its own translation (see publicPages).
     *
     * @param string $code Language code.
     *
     * @return void
     */
    private static function useLanguage($code)
    {
        static $active = null;
        $grav = Grav::instance();
        $language = $grav['language'];

        if ($active === null) {
            // The language Grav built this request's pages in.
            $active = (string) $language->getLanguage();
        }

        if ($active === $code) {
            return;
        }

        $language->setActive($code);
        $pages = $grav['pages'];

        if (!self::flexPages()) {
            // Grav's own steps to build the pages in another language.
            if (method_exists($language, 'resetFallbackPageExtensions')) {
                $language->resetFallbackPageExtensions();
            }

            $pages->reset();
        }

        // Setting the base again empties Grav's cache of the language prefix
        // in addresses.
        $pages->base($pages->base());
        $active = $code;
    }

    /**
     * The flex page in language $code, or null when it has none.
     *
     * @param object $page    A flex page as stored, in no particular language.
     * @param string $code    Language code.
     * @param string $default The site's default language.
     *
     * @return object|null
     */
    private static function flexTranslation($page, $code, $default)
    {
        if (method_exists($page, 'hasTranslation') && $page->hasTranslation($code, false)) {
            return $page->getTranslation($code, false);
        }

        // A file without a language code (default.md) is the default
        // language's page.
        if ($code === $default && method_exists($page, 'getLanguages') && $page->getLanguages(true) === array('')) {
            return $page;
        }

        return null;
    }

    /**
     * The pages to look through. Flex pages come from the flex index, where
     * every page is listed once whatever its languages: Grav's page list for
     * one language leaves out pages that exist only in another.
     *
     * @param bool $flex True for a multi-language pass over flex pages.
     *
     * @return iterable
     */
    private static function sourcePages($flex)
    {
        $grav = Grav::instance();

        if ($flex && isset($grav['flex'])) {
            $directory = $grav['flex']->getDirectory('pages');

            if ($directory) {
                return $directory->getIndex();
            }
        }

        return $grav['pages']->all();
    }

    /**
     * Every page an anonymous visitor can open, in route order. With a
     * language code: only pages written in that language, so a page that
     * Grav fills in from another language is not sent twice.
     *
     * @param string $code Language code, or '' for a single-language site.
     *
     * @return array
     */
    public static function publicPages($code = '')
    {
        $grav = Grav::instance();

        if ($code !== '') {
            self::useLanguage($code);
        }

        $default = (string) $grav['language']->getDefault();
        $flex = $code !== '' && self::flexPages();
        $list = array();

        foreach (self::sourcePages($flex) as $page) {
            if ($page && $flex) {
                $page = self::flexTranslation($page, $code, $default);
            }

            if (!$page) {
                continue;
            }

            if ($code !== '') {
                // A file without a language code (default.md) belongs to the
                // default language.
                $own = (string) $page->language();

                if (($own === '' ? $default : $own) !== $code) {
                    continue;
                }
            }

            if (!self::isPublic($page)) {
                continue;
            }

            $list[(string) $page->route()] = $page;

            if (count($list) >= self::MAX_PAGES) {
                break;
            }
        }

        ksort($list);

        return array_values($list);
    }

    /**
     * @param object $page A Grav page.
     *
     * @return bool
     */
    private static function isPublic($page)
    {
        if ($page->root() || !$page->isPage() || !$page->published() || !$page->routable()) {
            return false;
        }

        if (method_exists($page, 'isModule') && $page->isModule()) {
            return false;
        }

        $template = (string) $page->template();

        if ($template === 'error' || $template === 'asyntai' || strpos($template, 'search') !== false) {
            return false;
        }

        if ((string) $page->redirect() !== '') {
            return false;
        }

        $header = self::header($page);

        if (self::noindex($header)) {
            return false;
        }

        // Access rules on the page itself or on any parent.
        for ($node = $page; $node && !$node->root(); $node = $node->parent()) {
            $nodeHeader = self::header($node);

            foreach (self::ACCESS_KEYS as $key) {
                if (!empty($nodeHeader[$key])) {
                    return false;
                }
            }

            if (!$node->published()) {
                return false;
            }
        }

        return self::guestMayOpen($page);
    }

    /**
     * A page header as an array. On flex pages header() is a Header object,
     * whose fields an (array) cast does not expose.
     *
     * @param object $page A Grav page.
     *
     * @return array
     */
    private static function header($page)
    {
        $header = $page->header();

        if (is_object($header) && method_exists($header, 'toArray')) {
            $header = $header->toArray();
        } elseif (is_object($header)) {
            $header = get_object_vars($header);
        }

        return is_array($header) ? $header : array();
    }

    /**
     * Ask the login plugin, when present, whether a guest may open the page.
     * This covers rules other than page headers: site-wide login, and other
     * plugins that answer the login plugin's page check.
     *
     * @param object $page A Grav page.
     *
     * @return bool
     */
    private static function guestMayOpen($page)
    {
        $grav = Grav::instance();

        if (!isset($grav['login']) || !method_exists($grav['login'], 'isUserAuthorizedForPage')) {
            return true;
        }

        try {
            $guest = $grav['accounts']->load('');
            $guest->authenticated = false;
            // The login plugin's settings with the page's own login: header
            // on top, as the login plugin merges them itself.
            $settings = (array) $grav['config']->get('plugins.login', array());
            $header = self::header($page);

            if (isset($header['login']) && is_array($header['login'])) {
                $settings = array_replace_recursive($settings, $header['login']);
            }

            $config = new \Grav\Common\Data\Data($settings);

            return (bool) $grav['login']->isUserAuthorizedForPage($guest, $page, $config);
        } catch (\Throwable $e) {
            // When we cannot tell, the page stays out.
            return false;
        }
    }

    /**
     * True while the site is in maintenance mode (the maintenance plugin).
     *
     * @return bool
     */
    public static function maintenance()
    {
        $config = Grav::instance()['config'];

        return (bool) $config->get('plugins.maintenance.enabled', false)
            && (bool) $config->get('plugins.maintenance.active', false);
    }

    /**
     * @param array $header Page header.
     *
     * @return bool
     */
    private static function noindex(array $header)
    {
        $values = array();

        if (isset($header['robots'])) {
            $values[] = $header['robots'];
        }

        if (isset($header['metadata']) && is_array($header['metadata']) && isset($header['metadata']['robots'])) {
            $values[] = $header['metadata']['robots'];
        }

        foreach ($values as $value) {
            if (stripos(is_array($value) ? implode(',', $value) : (string) $value, 'noindex') !== false) {
                return true;
            }
        }

        return false;
    }

    // -----------------------------------------------------------------
    // One record
    // -----------------------------------------------------------------

    /**
     * @param object $page A Grav page.
     *
     * @return array|null
     */
    private static function record($page)
    {
        try {
            $html = (string) $page->content();

            // A modular page keeps its text in its modules.
            foreach ($page->children() as $child) {
                if (method_exists($child, 'isModule') && $child->isModule() && $child->published()) {
                    $html .= "\n" . (string) $child->content();
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        $text = self::text($html);
        $title = trim((string) $page->title());

        if ($text === '' || $title === '') {
            return null;
        }

        $parent = $page->parent();
        $isPost = (string) $page->template() === 'item'
            || ($parent && !$parent->root() && (string) $parent->template() === 'blog');

        $record = array(
            'type'    => $isPost ? 'post' : 'page',
            'title'   => $title,
            'url'     => self::absoluteUrl($page),
            'content' => $text,
        );

        $header = self::header($page);
        $summary = isset($header['metadata']) && is_array($header['metadata']) && isset($header['metadata']['description'])
            ? trim((string) $header['metadata']['description']) : '';

        if ($summary !== '') {
            $record['summary'] = $summary;
        }

        if ($isPost && $parent) {
            $record['blog'] = trim((string) $parent->title());
        }

        return $record;
    }

    /**
     * The page's address on this site's public root.
     *
     * @param object $page A Grav page.
     *
     * @return string
     */
    private static function absoluteUrl($page)
    {
        $grav = Grav::instance();
        $relative = (string) $page->url(false);
        $rootPath = rtrim((string) $grav['uri']->rootUrl(false), '/');

        // url(false) carries the folder Grav runs from; siteUrl() already does.
        if ($rootPath !== '' && strpos($relative, $rootPath) === 0) {
            $relative = substr($relative, strlen($rootPath));
        }

        return State::siteUrl() . ($relative === '' ? '/' : $relative);
    }

    /**
     * Plain text from rendered page HTML, paragraphs kept.
     *
     * @param string $html Rendered content.
     *
     * @return string
     */
    public static function text($html)
    {
        $html = preg_replace('#<(script|style|noscript|template|svg|iframe)\b[^>]*>.*?</\1>#is', ' ', $html);
        $html = preg_replace('#<!--.*?-->#s', ' ', $html);
        $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr|/table|/section|/article|/blockquote|/pre|/dd|/dt)\b[^>]*>#i', "$0\n", $html);
        $html = preg_replace('#<(td|th)\b[^>]*>#i', ' $0', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = preg_replace("/ *\n */", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim((string) $text);
    }

    /**
     * @return string
     */
    private static function siteName()
    {
        $title = (string) Grav::instance()['config']->get('site.title', '');

        return $title !== '' ? $title : 'Grav site';
    }
}
