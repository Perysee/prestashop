<?php
/**
 * Perysee for PrestaShop: privacy-friendly analytics, 404 pages, excluded addresses and sales.
 *
 * @author    Perysee
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/src/Tag.php';

use Perysee\PrestaShop\Tag;

class Perysee extends Module
{
    const KEYS = [
        'PERYSEE_INSTANCE_URL' => '',
        'PERYSEE_SITE_ID' => '',
        'PERYSEE_EXCLUDED_IPS' => '',
        'PERYSEE_SALES' => 1,
        'PERYSEE_ADD_TO_CART' => 1,
        'PERYSEE_BEGIN_CHECKOUT' => 1,
    ];

    const HOOKS = ['displayHeader', 'displayOrderConfirmation', 'actionCartUpdateQuantityBefore', 'displayBackOfficeHeader'];

    /** @var array events written in this page */
    private $events = [];

    public function __construct()
    {
        $this->name = 'perysee';
        $this->tab = 'analytics_stats';
        $this->version = '0.1.0';
        $this->author = 'Perysee';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        $this->bootstrap = true;
        parent::__construct();
        $this->displayName = $this->l('Perysee');
        $this->description = $this->l('Privacy-friendly analytics with Perysee: the tracker, 404 pages, excluded addresses and sales.');
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }
        foreach (self::KEYS as $key => $default) {
            Configuration::updateValue($key, $default);
        }
        foreach (self::HOOKS as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }

        return true;
    }

    public function uninstall()
    {
        foreach (array_keys(self::KEYS) as $key) {
            Configuration::deleteByName($key);
        }
        Configuration::deleteByName('PERYSEE_INTEGRATION');

        return parent::uninstall();
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Configuration

    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submitPerysee')) {
            $output .= $this->save();
        }
        if (Tools::isSubmit('submitPeryseeCheck')) {
            $output .= $this->checkMessage($this->refresh());
        }
        $integration = $this->integration();
        if (!$integration && !Tools::isSubmit('submitPeryseeCheck')) {
            $output .= $this->displayInformation($this->l('Save the settings, then check the connection: the tracker is added once Perysee has answered.'));
        }
        $currency = Currency::getDefaultCurrency();
        if ($integration && !empty($integration['currency']) && $currency && strtoupper($currency->iso_code) !== strtoupper($integration['currency'])) {
            $output .= $this->displayWarning(sprintf($this->l('The shop sells in %s, but the site counts amounts in %s in Perysee. Sales are sent as they are, without conversion: set the same currency in the settings of the site in Perysee.'), $currency->iso_code, $integration['currency']));
        }

        return $output . $this->form();
    }

    private function save()
    {
        $url = Tag::instanceUrl(Tools::getValue('PERYSEE_INSTANCE_URL'));
        $site = strtolower(trim((string) Tools::getValue('PERYSEE_SITE_ID')));
        $errors = [];
        if ($url === '') {
            $errors[] = $this->l('The address of Perysee must start with https://.');
        }
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $site)) {
            $errors[] = $this->l('The site identifier is the UUID shown in Perysee, under the tracking snippet (data-site).');
        }
        $ips = [];
        foreach (preg_split('/[\s,]+/', (string) Tools::getValue('PERYSEE_EXCLUDED_IPS'), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            $address = explode('/', $entry, 2)[0];
            if (@inet_pton($address) === false) {
                $errors[] = sprintf($this->l('%s is not an IP address or range.'), $entry);
            } else {
                $ips[] = $entry;
            }
        }
        if ($errors) {
            return $this->displayError(implode('<br>', array_map('htmlspecialchars', $errors)));
        }
        if ($url !== Configuration::get('PERYSEE_INSTANCE_URL') || $site !== Configuration::get('PERYSEE_SITE_ID')) {
            Configuration::deleteByName('PERYSEE_INTEGRATION');
        }
        Configuration::updateValue('PERYSEE_INSTANCE_URL', $url);
        Configuration::updateValue('PERYSEE_SITE_ID', $site);
        Configuration::updateValue('PERYSEE_EXCLUDED_IPS', implode("\n", $ips));
        foreach (['PERYSEE_SALES', 'PERYSEE_ADD_TO_CART', 'PERYSEE_BEGIN_CHECKOUT'] as $flag) {
            Configuration::updateValue($flag, (int) (bool) Tools::getValue($flag));
        }

        return $this->displayConfirmation($this->l('Settings saved.'));
    }

    private function checkMessage($status)
    {
        switch ($status) {
            case 'ok':
                return $this->displayConfirmation($this->l('Connected: the tracker is on every page of the shop.'));
            case 'unknown':
                return $this->displayError($this->l('Perysee does not know this site identifier. Copy it again from the tracking snippet.'));
            case 'incomplete':
                return $this->displayWarning($this->l('Give the address of Perysee and the site identifier, then save.'));
            case 'invalid':
                return $this->displayError($this->l('Perysee answered something unexpected. Check the address.'));
            default:
                return $this->displayError($this->l('Perysee could not be reached at this address. Check it, and that this server can reach it.'));
        }
    }

    private function form()
    {
        $switch = function ($name, $label, $desc = '') {
            return ['type' => 'switch', 'label' => $label, 'name' => $name, 'is_bool' => true, 'desc' => $desc, 'values' => [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->l('Yes')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')],
            ]];
        };
        $fields = ['form' => [
            'legend' => ['title' => $this->l('Perysee'), 'icon' => 'icon-bar-chart'],
            'input' => [
                ['type' => 'text', 'label' => $this->l('Address of Perysee'), 'name' => 'PERYSEE_INSTANCE_URL', 'required' => true, 'placeholder' => 'https://analytics.example.com', 'desc' => $this->l('The address you open Perysee at.')],
                ['type' => 'text', 'label' => $this->l('Site identifier'), 'name' => 'PERYSEE_SITE_ID', 'required' => true, 'desc' => $this->l('In Perysee: the site, then Settings > Tracking, the data-site value of the snippet.')],
                ['type' => 'textarea', 'label' => $this->l('Addresses not counted'), 'name' => 'PERYSEE_EXCLUDED_IPS', 'desc' => $this->l('IP addresses or ranges (203.0.113.0/24), one per line: your office, your own connection. Employees signed in to the back office cannot be recognised on the shop pages.')],
                $switch('PERYSEE_SALES', $this->l('Sales'), $this->l('A purchase event with the amount on the order confirmation page. No name, e-mail address nor address leaves the shop.')),
                $switch('PERYSEE_ADD_TO_CART', $this->l('Products added to the cart')),
                $switch('PERYSEE_BEGIN_CHECKOUT', $this->l('Checkout started')),
            ],
            'submit' => ['title' => $this->l('Save'), 'name' => 'submitPerysee'],
            'buttons' => [['type' => 'submit', 'title' => $this->l('Check the connection'), 'name' => 'submitPeryseeCheck', 'icon' => 'process-icon-refresh', 'class' => 'btn btn-default pull-right']],
        ]];
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitPerysee';
        foreach (array_keys(self::KEYS) as $key) {
            $helper->fields_value[$key] = Tools::getValue($key, Configuration::get($key));
        }

        return $helper->generateForm([$fields]);
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Connection

    private function integration()
    {
        $value = json_decode((string) Configuration::get('PERYSEE_INTEGRATION'), true);

        return is_array($value) && !empty($value['script']) ? $value : null;
    }

    /**
     * Asks the instance for the tracker of the site, and reports the platform and version of the module on the way.
     *
     * @return string ok, unknown, unreachable, invalid or incomplete
     */
    public function refresh()
    {
        $url = (string) Configuration::get('PERYSEE_INSTANCE_URL');
        $site = (string) Configuration::get('PERYSEE_SITE_ID');
        if ($url === '' || $site === '') {
            return 'incomplete';
        }
        $query = ['platform' => 'prestashop', 'version' => $this->version];
        if (Configuration::get('PERYSEE_SALES')) {
            $query['sales'] = 1;
        }
        $curl = curl_init($url . '/api/sites/' . rawurlencode($site) . '/integration?' . http_build_query($query));
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($body === false || $code === 0) {
            return 'unreachable';
        }
        if ($code === 404) {
            Configuration::deleteByName('PERYSEE_INTEGRATION');

            return 'unknown';
        }
        $data = json_decode((string) $body, true);
        if ($code !== 200 || !is_array($data) || empty($data['script']) || !isset($data['attributes']) || !is_array($data['attributes'])) {
            return $code === 200 ? 'invalid' : 'unreachable';
        }
        $integration = [
            'script' => (string) $data['script'],
            'attributes' => array_filter($data['attributes'], 'is_scalar'),
            'currency' => isset($data['currency']) && is_string($data['currency']) ? strtoupper(substr($data['currency'], 0, 3)) : null,
            'checked_at' => time(),
        ];
        if (Tag::script($integration, $url, $this->version) === '') {
            return 'invalid';
        }
        Configuration::updateValue('PERYSEE_INTEGRATION', json_encode($integration));

        return 'ok';
    }

    /** Reads the settings of the site again once a day, from the back office: never on a page of a visitor. */
    public function hookDisplayBackOfficeHeader()
    {
        $integration = $this->integration();
        if ($integration && (int) $integration['checked_at'] < time() - 86400) {
            $integration['checked_at'] = time();
            Configuration::updateValue('PERYSEE_INTEGRATION', json_encode($integration));
            $this->refresh();
        }

        return '';
    }

    // ----------------------------------------------------------------------------------------------------------------
    // Pages

    private function tracking()
    {
        return $this->integration() !== null && !Tag::ipExcluded(Tools::getRemoteAddr(), (string) Configuration::get('PERYSEE_EXCLUDED_IPS'));
    }

    public function hookDisplayHeader()
    {
        // The cart module renders its AJAX answers through a front controller: no page there, and the queued
        // events must wait for the next real one.
        if ($this->ajaxRequest() || !$this->tracking()) {
            return '';
        }
        $page = isset($this->context->controller->php_self) ? (string) $this->context->controller->php_self : '';
        $html = '';
        if ($page === 'pagenotfound') {
            $html .= Tag::notFound() . "\n";
        }
        $html .= Tag::script($this->integration(), (string) Configuration::get('PERYSEE_INSTANCE_URL'), $this->version) . "\n";
        $events = $this->takeDeferred();
        $cart = $this->context->cart;
        // Each step of the checkout reloads the order page: once per cart.
        if ($page === 'order' && Configuration::get('PERYSEE_BEGIN_CHECKOUT') && $cart && (int) $cart->id && (int) $this->context->cookie->perysee_checkout !== (int) $cart->id) {
            $this->context->cookie->perysee_checkout = (int) $cart->id;
            $this->context->cookie->write();
            $events[] = Tag::event('begin_checkout', ['value' => (float) $cart->getOrderTotal(true), 'props' => ['items' => (string) (int) $cart->nbProducts()]]);
        }

        return $html . Tag::queue(array_values(array_filter($events)));
    }

    /** The purchase, on the confirmation page. The reference of an order is random: a reload counts once. */
    public function hookDisplayOrderConfirmation($params)
    {
        if (!$this->tracking() || !Configuration::get('PERYSEE_SALES') || empty($params['order']) || !Validate::isLoadedObject($params['order'])) {
            return '';
        }

        return Tag::queue([self::purchase($params['order'])]);
    }

    /**
     * @param Order $order
     */
    public static function purchase($order)
    {
        return Tag::purchase($order->getProducts(), $order->total_paid_tax_incl, (string) $order->reference, (string) $order->module);
    }

    /** A product added to the cart (a form or the AJAX button): kept in the cookie and sent on the next page. */
    public function hookActionCartUpdateQuantityBefore($params)
    {
        if (!Configuration::get('PERYSEE_ADD_TO_CART') || ($params['operator'] ?? 'up') !== 'up' || !$this->tracking()) {
            return;
        }
        $product = isset($params['product']) ? $params['product'] : null;
        $quantity = max(1, (int) ($params['quantity'] ?? 1));
        $props = ['quantity' => (string) $quantity];
        $args = [];
        if ($product instanceof Product) {
            $name = is_array($product->name) ? (string) reset($product->name) : (string) $product->name;
            if ($name !== '') {
                $props['product'] = $name;
            }
            $price = Product::getPriceStatic((int) $product->id, true, isset($params['id_product_attribute']) ? (int) $params['id_product_attribute'] : null);
            if ($price > 0) {
                $args['value'] = $price * $quantity;
            }
        }
        $args['props'] = $props;
        $event = Tag::event('add_to_cart', $args);
        $cookie = $this->context->cookie;
        $later = json_decode((string) $cookie->perysee_events, true);
        $later = is_array($later) ? array_slice($later, -4) : [];
        $later[] = $event;
        $cookie->perysee_events = json_encode($later);
        $cookie->write();
    }

    private function ajaxRequest()
    {
        return !empty($this->context->controller->ajax) || Tools::getValue('ajax')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    private function takeDeferred()
    {
        $cookie = $this->context->cookie;
        if (!$cookie || !isset($cookie->perysee_events)) {
            return [];
        }
        $later = json_decode((string) $cookie->perysee_events, true);
        unset($cookie->perysee_events);
        $cookie->write();
        $events = [];
        foreach (is_array($later) ? $later : [] as $event) {
            // Read back from a cookie: checked again like any input.
            if (is_array($event) && isset($event[0]) && is_string($event[0])) {
                $events[] = Tag::event($event[0], isset($event[1]) && is_array($event[1]) ? $event[1] : []);
            }
        }

        return $events;
    }
}
