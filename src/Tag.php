<?php
/**
 * Perysee for PrestaShop.
 *
 * @author    Perysee
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

namespace Perysee\PrestaShop;

/**
 * What the module writes in a page: the tracker, the 404 marker and the queued events. Pure functions, tested
 * without PrestaShop.
 */
final class Tag
{
    const EVENT_NAME = '/^[a-zA-Z][a-zA-Z0-9_.:-]{0,63}$/';

    const PROPERTY_KEY = '/^[a-z][a-z0-9_]{0,31}$/';

    /**
     * @param array $integration {script: string, attributes: array<string, string>}
     */
    public static function script(array $integration, $instanceUrl, $version)
    {
        $script = isset($integration['script']) && is_string($integration['script']) ? $integration['script'] : '';
        if ($script === '' || !self::sameOrigin($script, $instanceUrl)) {
            return '';
        }
        $html = '<script defer crossorigin="anonymous" referrerpolicy="no-referrer" src="' . self::escape($script) . '"';
        $attributes = isset($integration['attributes']) && is_array($integration['attributes']) ? $integration['attributes'] : [];
        $attributes['data-platform'] = 'prestashop';
        $attributes['data-plugin-version'] = (string) $version;
        foreach ($attributes as $name => $value) {
            if (!is_string($name) || !preg_match('/^data-[a-z][a-z-]{0,40}$/', $name) || !is_scalar($value)) {
                continue;
            }
            $html .= ' ' . $name . '="' . self::escape((string) $value) . '"';
        }

        return $html . '></script>';
    }

    public static function notFound()
    {
        return '<meta name="perysee:status" content="404">';
    }

    /**
     * @return array|null [name, args]
     */
    public static function event($name, array $args = [])
    {
        if (!is_string($name) || !preg_match(self::EVENT_NAME, $name)) {
            return null;
        }
        $clean = [];
        if (isset($args['value']) && is_numeric($args['value']) && $args['value'] >= 0 && $args['value'] <= 1e9) {
            $clean['value'] = round((float) $args['value'], 2);
        }
        if (isset($args['id']) && is_scalar($args['id']) && preg_match('/^[\x21-\x7e]{1,64}$/', (string) $args['id'])) {
            $clean['id'] = (string) $args['id'];
        }
        if (isset($args['props']) && is_array($args['props'])) {
            $props = [];
            foreach ($args['props'] as $key => $value) {
                $key = strtolower(trim((string) $key));
                if (count($props) >= 5 || !preg_match(self::PROPERTY_KEY, $key) || !is_scalar($value) || $value === false) {
                    continue;
                }
                $text = trim(is_bool($value) ? 'true' : (string) $value);
                if ($text !== '') {
                    $props[$key] = self::cut($text, 64);
                }
            }
            if ($props) {
                $clean['props'] = $props;
            }
        }

        return [$name, $clean];
    }

    /**
     * The purchase event of an order: total, reference (random in PrestaShop, so nobody can guess a future one) and
     * items, payment module and the line that weighs most. Never the customer.
     *
     * @param array $lines the lines of Order::getProducts()
     */
    public static function purchase(array $lines, $total, $reference, $paymentModule)
    {
        $items = 0;
        $top = null;
        $best = -1.0;
        foreach ($lines as $line) {
            $items += (int) $line['product_quantity'];
            if ((float) $line['total_price_tax_incl'] > $best) {
                $best = (float) $line['total_price_tax_incl'];
                $top = (string) $line['product_name'];
            }
        }
        $props = ['items' => (string) $items];
        if ($paymentModule !== '') {
            $props['payment'] = $paymentModule;
        }
        if ($top !== null && trim(strip_tags($top)) !== '') {
            $props['product'] = trim(strip_tags($top));
        }

        return self::event('purchase', ['value' => (float) $total, 'id' => $reference, 'props' => $props]);
    }

    /**
     * @param array $events list of [name, args] from event()
     */
    public static function queue(array $events)
    {
        if (!$events) {
            return '';
        }
        $lines = '';
        foreach ($events as $event) {
            $lines .= 'q.push(["track",' . self::json($event[0]) . ',' . self::json($event[1] ? $event[1] : new \stdClass()) . ']);';
        }

        return '<script>(function(){var q=window.lueur=window.lueur||[];' . $lines . '})();</script>';
    }

    public static function json($value)
    {
        // PrestaShop sets serialize_precision to 17, which writes 19.12 as 19.120000000000001.
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        $json = (string) json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
        ini_set('serialize_precision', (string) $precision);

        return $json;
    }

    public static function cut($text, $length)
    {
        return function_exists('mb_substr') ? mb_substr($text, 0, $length, 'UTF-8') : substr($text, 0, $length);
    }

    /** Whether an address is in a list of addresses and CIDR ranges (IPv4 and IPv6), one per line or comma. */
    public static function ipExcluded($ip, $list)
    {
        $ip = trim((string) $ip);
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        foreach (preg_split('/[\s,]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            $parts = explode('/', $entry, 2);
            $network = @inet_pton($parts[0]);
            if ($network === false || strlen($network) !== strlen($packed)) {
                continue;
            }
            $bits = isset($parts[1]) ? (int) $parts[1] : strlen($packed) * 8;
            $bytes = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
                continue;
            }
            if ($rest === 0 || ((ord($packed[$bytes]) ^ ord($network[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }

        return false;
    }

    /** The address of the instance without path, query nor trailing slash; https unless the host is local. */
    public static function instanceUrl($url)
    {
        $parts = parse_url(trim((string) $url));
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || substr($host, -5) === '.test';
        if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
            return '';
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . (isset($parts['path']) ? rtrim($parts['path'], '/') : '');
    }

    private static function escape($text)
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    private static function sameOrigin($url, $instanceUrl)
    {
        $a = parse_url($url);
        $b = parse_url($instanceUrl);
        if (!is_array($a) || !is_array($b) || !isset($a['scheme'], $a['host'], $b['scheme'], $b['host'])) {
            return false;
        }
        $port = function ($parts) {
            return isset($parts['port']) ? (int) $parts['port'] : (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        };

        return in_array(strtolower($a['scheme']), ['https', 'http'], true) && strtolower($a['scheme']) === strtolower($b['scheme'])
            && strtolower($a['host']) === strtolower($b['host']) && $port($a) === $port($b);
    }
}
