<?php

/**
 * Blokbay Crypto Donations for PrestaShop.
 *
 * @author    Blokbay <mail@blokbay.com>
 * @copyright 2026 Blokbay
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/BlokbayDonationsApi.php';
require_once __DIR__ . '/classes/BlokbayDonationsBridge.php';
require_once __DIR__ . '/classes/BlokbayDonationsConnect.php';
require_once __DIR__ . '/classes/BlokbayDonationsForm.php';

use PrestaShop\PrestaShop\Core\Module\WidgetInterface;

/**
 * "Donate in crypto" block and page: suggested amounts, a custom amount between a minimum and a maximum, an optional purpose.
 * The donor pays on a Blokbay payment page; the donation goes straight to the wallet of the shop (1% per donation) and is listed in
 * the module page. No order and no customer account are created.
 */
class Blokbaydonations extends Module implements WidgetInterface
{
    public const PREFIX = 'BLOKBAYDONATIONS';
    public const CONF = [
        'BLOKBAYDONATIONS_CONNECTED', 'BLOKBAYDONATIONS_WEBHOOK_SEEN', 'BLOKBAYDONATIONS_COINS', 'BLOKBAYDONATIONS_CONNECT_STATUS', 'BLOKBAYDONATIONS_CONNECT_STATE',
        'BLOKBAYDONATIONS_SECRET_KEY', 'BLOKBAYDONATIONS_PUBLIC_KEY', 'BLOKBAYDONATIONS_WEBHOOK_SECRET', 'BLOKBAYDONATIONS_BASE_URL',
        'BLOKBAYDONATIONS_CURRENCY', 'BLOKBAYDONATIONS_AMOUNTS', 'BLOKBAYDONATIONS_ALLOW_CUSTOM', 'BLOKBAYDONATIONS_MIN', 'BLOKBAYDONATIONS_MAX',
        'BLOKBAYDONATIONS_PURPOSES', 'BLOKBAYDONATIONS_TITLE', 'BLOKBAYDONATIONS_BUTTON', 'BLOKBAYDONATIONS_THANKS', 'BLOKBAYDONATIONS_ASK_EMAIL',
        'BLOKBAYDONATIONS_HOME', 'BLOKBAYDONATIONS_SHOP_UID',
    ];
    public const HOOKS = ['displayHome', 'displayBlokbayDonate', 'actionDispatcher', 'actionFrontControllerSetMedia'];
    public const PREFIX_REF = 'psdon-';
    public const RATE_MAX = 5;
    public const RATE_WINDOW = 600;

    public function __construct()
    {
        $this->name = 'blokbaydonations';
        $this->tab = 'payments_gateways';
        $this->version = '1.1.0';
        $this->author = 'Blokbay';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->controllers = ['donate', 'thanks', 'webhook'];
        $this->ps_versions_compliancy = ['min' => '1.7.6.0', 'max' => '9.99.99'];
        parent::__construct();
        $this->displayName = $this->l('Blokbay Crypto Donations');
        $this->description = $this->l('Accept donations in USDT, USDC, ETH, BTC and SOL. Each donation goes straight to the wallet of your organization: Blokbay never holds the funds. Fixed fee of 1% per donation, no monthly cost, no documents to send.');
        $this->confirmUninstall = $this->l('Remove the donation settings and the list of donations?');
    }

    public function install()
    {
        $ok = parent::install() && Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            `id_donation` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,
            `amount` VARCHAR(32) NOT NULL,
            `currency` CHAR(3) NOT NULL,
            `purpose` VARCHAR(100) NOT NULL DEFAULT \'\',
            `email` VARCHAR(255) NOT NULL DEFAULT \'\',
            `status` VARCHAR(10) NOT NULL DEFAULT \'pending\',
            `payment_id` VARCHAR(64) NOT NULL DEFAULT \'\',
            `secret` VARCHAR(32) NOT NULL,
            `tx` VARCHAR(128) NOT NULL DEFAULT \'\',
            `coin` VARCHAR(64) NOT NULL DEFAULT \'\',
            `ip_hash` CHAR(32) NOT NULL DEFAULT \'\',
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            KEY `payment_id` (`payment_id`),
            KEY `ip_hash` (`ip_hash`, `date_add`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');
        if (!$ok) {
            return false;
        }
        foreach (self::HOOKS as $hook) {
            $this->registerHook($hook);
        }
        $defaults = [
            'BLOKBAYDONATIONS_BASE_URL' => BlokbayDonationsApi::DEFAULT_BASE,
            'BLOKBAYDONATIONS_CURRENCY' => 'USD',
            'BLOKBAYDONATIONS_AMOUNTS' => '10,25,50,100',
            'BLOKBAYDONATIONS_ALLOW_CUSTOM' => 1,
            'BLOKBAYDONATIONS_MIN' => '1.00',
            'BLOKBAYDONATIONS_MAX' => '100000.00',
            'BLOKBAYDONATIONS_ASK_EMAIL' => 1,
            'BLOKBAYDONATIONS_HOME' => 0,
            'BLOKBAYDONATIONS_SHOP_UID' => bin2hex(random_bytes(8)),
        ];
        foreach ($defaults as $k => $v) {
            Configuration::updateValue($k, $v);
        }

        return true;
    }

    public function uninstall()
    {
        foreach (self::CONF as $key) {
            Configuration::deleteByName($key);
        }
        Db::getInstance()->execute('DROP TABLE IF EXISTS ' . self::table());

        return parent::uninstall();
    }

    public static function table()
    {
        return '`' . _DB_PREFIX_ . 'blokbaydonations_donation`';
    }

    public function t($string, $iso = null)
    {
        return BlokbayDonationsBridge::text($this, $string, $iso);
    }

    public function keys()
    {
        return BlokbayDonationsBridge::keys(self::PREFIX);
    }

    public function api()
    {
        $k = $this->keys();

        return new BlokbayDonationsApi($k['secret'], $k['base']);
    }

    /**
     * Settings of the form (amounts, currency, limits, purposes, texts).
     */
    public function formConfig()
    {
        $cur = strtoupper((string) Configuration::get('BLOKBAYDONATIONS_CURRENCY'));
        $cur = BlokbayDonationsApi::supported($cur) ? $cur : 'USD';
        $amounts = BlokbayDonationsForm::amounts((string) Configuration::get('BLOKBAYDONATIONS_AMOUNTS'), $cur);

        return [
            'currency' => $cur,
            'amounts' => $amounts,
            'custom' => (bool) Configuration::get('BLOKBAYDONATIONS_ALLOW_CUSTOM') || !$amounts,
            'min' => BlokbayDonationsApi::amount(max(1, (float) Configuration::get('BLOKBAYDONATIONS_MIN')), $cur),
            'max' => BlokbayDonationsApi::amount(max(0, (float) Configuration::get('BLOKBAYDONATIONS_MAX')), $cur),
            'purposes' => BlokbayDonationsForm::purposes((string) Configuration::get('BLOKBAYDONATIONS_PURPOSES')),
            'ask_email' => (bool) Configuration::get('BLOKBAYDONATIONS_ASK_EMAIL'),
        ];
    }

    /* Block */

    public function hookActionFrontControllerSetMedia()
    {
        $this->context->controller->registerStylesheet('blokbaydonations', 'modules/' . $this->name . '/views/css/donate.css', ['media' => 'all', 'priority' => 200]);
    }

    public function hookDisplayHome($params)
    {
        return Configuration::get('BLOKBAYDONATIONS_HOME') ? $this->renderWidget('displayHome', $params) : '';
    }

    public function renderWidget($hookName, array $configuration)
    {
        if (!$this->active) {
            return '';
        }
        $this->context->smarty->assign($this->getWidgetVariables($hookName, $configuration));

        return $this->fetch('module:' . $this->name . '/views/templates/hook/donate.tpl');
    }

    public function getWidgetVariables($hookName, array $configuration)
    {
        $cfg = $this->formConfig();
        $amounts = [];
        foreach ($cfg['amounts'] as $i => $a) {
            $amounts[] = ['i' => $i, 'label' => BlokbayDonationsBridge::money($a, $cfg['currency'])];
        }
        $title = (string) Configuration::get('BLOKBAYDONATIONS_TITLE', (int) $this->context->language->id);
        $button = (string) Configuration::get('BLOKBAYDONATIONS_BUTTON', (int) $this->context->language->id);

        return ['bbd' => [
            'ready' => $this->keys()['secret'] !== '',
            'action' => $this->context->link->getModuleLink($this->name, 'donate', [], true),
            'token' => BlokbayDonationsForm::token(_COOKIE_KEY_),
            'amounts' => $amounts,
            'custom' => $cfg['custom'],
            'purposes' => $cfg['purposes'],
            'ask_email' => $cfg['ask_email'],
            'min' => $cfg['min'],
            'step' => BlokbayDonationsApi::CURRENCIES[$cfg['currency']] ? '0.01' : '1',
            't' => [
                'title' => $title !== '' ? $title : $this->t('Donate in crypto'),
                'button' => $button !== '' ? $button : $this->t('Donate in crypto'),
                'other' => sprintf($this->t('Other amount (%s)'), $cfg['currency']),
                'purpose' => $this->t('Purpose'),
                'email' => $this->t('Email (optional)'),
                'note' => BlokbayDonationsBridge::onlyMyCoins(self::PREFIX, $this->t('Pay with USDT, USDC, ETH, BTC or SOL from your wallet or an exchange. Your donation goes straight to our wallet.')),
                'not_ready' => $this->t('Crypto donations are not available yet.'),
            ],
        ]];
    }

    /* Donations */

    /**
     * Light limit: at most 5 new donations from the same address in 10 minutes.
     */
    public static function rateOk($ipHash)
    {
        $n = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM ' . self::table() . ' WHERE `ip_hash` = \'' . pSQL($ipHash) . '\' AND `date_add` > \'' . pSQL(date('Y-m-d H:i:s', time() - self::RATE_WINDOW)) . '\'');

        return $n < self::RATE_MAX;
    }

    /**
     * Records the donation and creates the Blokbay payment.
     *
     * @param array $in token, amount (index), custom, purpose (index), email
     *
     * @return array ['url' => payment page] or ['error' => code]
     */
    public function start(array $in, $ip = '')
    {
        if (!BlokbayDonationsForm::tokenOk(isset($in['token']) ? $in['token'] : '', _COOKIE_KEY_)) {
            return ['error' => 'expired'];
        }
        $cfg = $this->formConfig();
        $amount = BlokbayDonationsForm::chosenAmount($cfg, isset($in['amount']) ? $in['amount'] : '', isset($in['custom']) ? $in['custom'] : '');
        if ($amount === null) {
            return ['error' => 'amount'];
        }
        if ($this->keys()['secret'] === '') {
            return ['error' => 'api'];
        }
        $ipHash = md5(_COOKIE_KEY_ . '|' . $ip);
        if (!self::rateOk($ipHash)) {
            return ['error' => 'busy'];
        }
        $purpose = BlokbayDonationsForm::chosenPurpose($cfg['purposes'], isset($in['purpose']) ? $in['purpose'] : '');
        $email = $cfg['ask_email'] && isset($in['email']) && Validate::isEmail(trim((string) $in['email'])) ? trim((string) $in['email']) : '';
        $secret = bin2hex(random_bytes(12));
        $now = date('Y-m-d H:i:s');
        Db::getInstance()->insert('blokbaydonations_donation', [
            'id_shop' => (int) $this->context->shop->id,
            'amount' => pSQL($amount),
            'currency' => pSQL($cfg['currency']),
            'purpose' => pSQL($purpose),
            'email' => pSQL($email),
            'status' => 'pending',
            'secret' => pSQL($secret),
            'ip_hash' => pSQL($ipHash),
            'date_add' => $now,
            'date_upd' => $now,
        ]);
        $id = (int) Db::getInstance()->Insert_ID();
        if (!$id) {
            return ['error' => 'api'];
        }
        $fields = $this->paymentFields($id, $amount, $cfg['currency'], $purpose, $email, $secret);
        $uid = (string) Configuration::get('BLOKBAYDONATIONS_SHOP_UID');
        $res = $this->api()->createPayment($fields, self::PREFIX_REF . $uid . '-' . $id . '-' . $secret);
        $url = BlokbayDonationsBridge::paymentPageUrl(isset($res['url']) ? $res['url'] : '');
        if (empty($res['id']) || !BlokbayDonationsBridge::validPaymentId($res['id']) || $url === '' || !BlokbayDonationsApi::matchesOrder($res, $fields['reference'], $amount, $cfg['currency'])) {
            Db::getInstance()->delete('blokbaydonations_donation', '`id_donation` = ' . $id);
            PrestaShopLogger::addLog('Blokbay donations: ' . (isset($res['error']) && is_string($res['error']) ? substr($res['error'], 0, 60) : 'error'), 3);

            return ['error' => 'api'];
        }
        Db::getInstance()->update('blokbaydonations_donation', ['payment_id' => pSQL($res['id'])], '`id_donation` = ' . $id);

        return ['url' => $url, 'id' => $id];
    }

    /**
     * Fields sent to the Blokbay API for a donation.
     */
    public function paymentFields($id, $amount, $currency, $purpose, $email, $secret)
    {
        $site = (string) Configuration::get('PS_SHOP_NAME');
        $desc = $purpose !== '' ? $purpose : sprintf($this->t('Donation to %s'), $site);
        $fields = [
            'amount' => $amount,
            'currency' => $currency,
            'reference' => self::PREFIX_REF . (int) $id,
            'description' => Tools::substr($desc, 0, 200),
            'url_success' => $this->context->link->getModuleLink($this->name, 'thanks', ['id' => (int) $id, 'key' => $secret], true),
            'url_cancel' => $this->context->link->getModuleLink($this->name, 'donate', ['cancelled' => 1], true),
        ];
        if ($email !== '') {
            $fields['customer_email'] = $email;
        }

        return $fields;
    }

    public function donation($id)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM ' . self::table() . ' WHERE `id_donation` = ' . (int) $id);

        return $row ?: null;
    }

    /**
     * Applies a Blokbay payment to its donation (webhook and thank-you page).
     */
    public function applyPayment(array $p)
    {
        if (empty($p['id']) || !BlokbayDonationsBridge::validPaymentId($p['id'])) {
            return 'no payment';
        }
        $row = Db::getInstance()->getRow('SELECT * FROM ' . self::table() . ' WHERE `payment_id` = \'' . pSQL($p['id']) . '\'');
        if (!$row) {
            return 'unknown payment';
        }
        $id = (int) $row['id_donation'];
        $status = isset($p['status']) ? $p['status'] : '';
        if ($status === 'paid') {
            if (!BlokbayDonationsApi::matchesOrder($p, self::PREFIX_REF . $id, $row['amount'], $row['currency'])) {
                Db::getInstance()->update('blokbaydonations_donation', ['status' => 'check', 'date_upd' => date('Y-m-d H:i:s')], '`id_donation` = ' . $id);

                return 'amount mismatch';
            }
            if ($row['status'] === 'paid') {
                return 'already paid';
            }
            Db::getInstance()->update('blokbaydonations_donation', [
                'status' => 'paid',
                'tx' => pSQL(isset($p['tx']) && is_string($p['tx']) ? Tools::substr($p['tx'], 0, 128) : ''),
                'coin' => pSQL(Tools::substr(trim((isset($p['coin']) && is_string($p['coin']) ? $p['coin'] : '') . ' ' . (isset($p['network']) && is_string($p['network']) ? $p['network'] : '')), 0, 64)),
                'date_upd' => date('Y-m-d H:i:s'),
            ], '`id_donation` = ' . $id);
            Hook::exec('actionBlokbayDonationPaid', ['id_donation' => $id, 'payment' => $p]);

            return 'paid';
        }
        if ($status === 'expired' && $row['status'] === 'pending') {
            Db::getInstance()->update('blokbaydonations_donation', ['status' => 'expired', 'date_upd' => date('Y-m-d H:i:s')], '`id_donation` = ' . $id);

            return 'expired';
        }

        return 'ok';
    }

    /**
     * Thank-you texts for the donor who comes back; when the webhook is late, the status is read from the API (server side).
     *
     * @return array|null ['title', 'status', 'paid'] or null when id and key do not match a donation
     */
    public function thankYou($id, $key)
    {
        $row = $this->donation($id);
        if (!$row || (string) $key === '' || !hash_equals((string) $row['secret'], (string) $key)) {
            return null;
        }
        if ($row['status'] === 'pending' && BlokbayDonationsBridge::validPaymentId($row['payment_id'])) {
            $p = $this->api()->getPayment($row['payment_id']);
            if (isset($p['id']) && $p['id'] === $row['payment_id']) {
                $this->applyPayment($p);
                $row = $this->donation($id);
            }
        }
        $paid = $row['status'] === 'paid';
        $custom = (string) Configuration::get('BLOKBAYDONATIONS_THANKS', (int) $this->context->language->id);
        $amount = BlokbayDonationsBridge::money($row['amount'], $row['currency']);

        return [
            'title' => $custom !== '' ? $custom : $this->t('Thank you for your donation!'),
            'status' => $paid ? sprintf($this->t('Your donation of %s has been received.'), $amount) : sprintf($this->t('Your donation of %s is being confirmed on the blockchain. This can take a few minutes.'), $amount),
            'paid' => $paid,
        ];
    }

    public function errorText($code)
    {
        $cfg = $this->formConfig();
        switch ($code) {
            case 'amount':
                return sprintf($this->t('Please choose an amount between %1$s and %2$s.'), BlokbayDonationsBridge::money($cfg['min'], $cfg['currency']), BlokbayDonationsBridge::money($cfg['max'], $cfg['currency']));
            case 'expired':
                return $this->t('The page had expired. Please try again.');
            case 'busy':
                return $this->t('Too many attempts. Please wait a few minutes and try again.');
        }

        return $this->t('The crypto payment could not be created. Please try again later.');
    }

    /* Webhook */

    public function handleWebhook($raw, $signature, $shared = false, $now = null)
    {
        $v = BlokbayDonationsBridge::verify($raw, $signature, self::PREFIX, $now);
        if (!$v['ok']) {
            return $shared ? null : [400, $v['error']];
        }
        Configuration::updateValue(self::PREFIX . '_WEBHOOK_SEEN', (string) time());
        if ($v['event']['type'] === 'ping') {
            return $shared ? null : [200, 'pong'];
        }
        if (empty($v['payment']['id'])) {
            return $shared ? null : [200, 'ok'];
        }
        $res = $this->applyPayment($v['payment']);
        if ($shared && $res === 'unknown payment') {
            return null;
        }

        return [200, $res];
    }

    public function hookActionDispatcher($params)
    {
        $class = isset($params['controller_class']) ? (string) $params['controller_class'] : '';
        if (!$this->active || empty($params['is_module']) || !BlokbayDonationsBridge::isBlokbayWebhook($class)
            || strcasecmp($class, 'BlokbaydonationsWebhookModuleFrontController') === 0 || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        // Applied when that page has been built (PrestaShop needs its services to change orders and send emails).
        register_shutdown_function([$this, 'sharedWebhook'], BlokbayDonationsBridge::rawBody(), BlokbayDonationsBridge::signatureHeader());
    }

    /**
     * @internal called at the end of a request to the webhook address of another Blokbay module
     */
    public function sharedWebhook($raw, $signature)
    {
        try {
            $this->handleWebhook($raw, $signature, true);
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('Blokbay donations webhook: ' . $e->getMessage(), 3);
        }
    }

    /* Back office */

    public function statusText($status)
    {
        $map = ['pending' => 'Waiting for payment', 'paid' => 'Paid', 'expired' => 'Not paid in time', 'check' => 'Check in the Blokbay dashboard'];

        return isset($map[$status]) ? $this->t($map[$status]) : $status;
    }

    /**
     * Saves the settings. Empty key fields keep the saved value.
     *
     * @return string[] errors
     */
    public function saveSettings(array $in)
    {
        foreach (['BLOKBAYDONATIONS_SECRET_KEY', 'BLOKBAYDONATIONS_PUBLIC_KEY', 'BLOKBAYDONATIONS_WEBHOOK_SECRET'] as $key) {
            $value = BlokbayDonationsBridge::cleanKey(isset($in[$key]) ? $in[$key] : '');
            if ($value !== '' || $key === 'BLOKBAYDONATIONS_PUBLIC_KEY') {
                Configuration::updateValue($key, $value);
            }
        }
        if (isset($in['BLOKBAYDONATIONS_BASE_URL'])) {
            Configuration::updateValue('BLOKBAYDONATIONS_BASE_URL', BlokbayDonationsBridge::cleanBaseUrl($in['BLOKBAYDONATIONS_BASE_URL']));
        }
        $cur = isset($in['BLOKBAYDONATIONS_CURRENCY']) ? strtoupper((string) $in['BLOKBAYDONATIONS_CURRENCY']) : 'USD';
        $cur = BlokbayDonationsApi::supported($cur) ? $cur : 'USD';
        Configuration::updateValue('BLOKBAYDONATIONS_CURRENCY', $cur);
        Configuration::updateValue('BLOKBAYDONATIONS_AMOUNTS', implode(',', BlokbayDonationsForm::amounts(isset($in['BLOKBAYDONATIONS_AMOUNTS']) ? $in['BLOKBAYDONATIONS_AMOUNTS'] : '', $cur)));
        $min = isset($in['BLOKBAYDONATIONS_MIN']) ? max(1, (float) str_replace(',', '.', (string) $in['BLOKBAYDONATIONS_MIN'])) : 1;
        $max = isset($in['BLOKBAYDONATIONS_MAX']) ? max(0, (float) str_replace(',', '.', (string) $in['BLOKBAYDONATIONS_MAX'])) : 100000;
        if ($max > 0 && $max < $min) {
            $max = $min;
        }
        Configuration::updateValue('BLOKBAYDONATIONS_MIN', BlokbayDonationsApi::amount($min, $cur));
        Configuration::updateValue('BLOKBAYDONATIONS_MAX', BlokbayDonationsApi::amount($max, $cur));
        Configuration::updateValue('BLOKBAYDONATIONS_PURPOSES', implode(', ', BlokbayDonationsForm::purposes(isset($in['BLOKBAYDONATIONS_PURPOSES']) ? $in['BLOKBAYDONATIONS_PURPOSES'] : '')));
        foreach (['BLOKBAYDONATIONS_ALLOW_CUSTOM', 'BLOKBAYDONATIONS_ASK_EMAIL', 'BLOKBAYDONATIONS_HOME'] as $k) {
            Configuration::updateValue($k, !empty($in[$k]) ? 1 : 0);
        }
        foreach (['BLOKBAYDONATIONS_TITLE' => 120, 'BLOKBAYDONATIONS_BUTTON' => 60, 'BLOKBAYDONATIONS_THANKS' => 300] as $k => $len) {
            $values = [];
            foreach (Language::getIDs(false) as $idLang) {
                $v = isset($in[$k . '_' . $idLang]) ? $in[$k . '_' . $idLang] : (isset($in[$k]) ? $in[$k] : '');
                $values[$idLang] = Tools::substr(trim(strip_tags((string) $v)), 0, $len);
            }
            Configuration::updateValue($k, $values);
        }

        return [];
    }

    public function getContent()
    {
        BlokbayDonationsBridge::connectActions($this, self::PREFIX, 'prestashop-donations');
        $out = '';
        if (Tools::isSubmit('submitBlokbaydonations')) {
            $this->saveSettings($_POST);
            $out .= $this->displayConfirmation($this->t('Settings saved.'));
        }
        $out .= BlokbayDonationsBridge::connectHtml($this, self::PREFIX);
        $webhook = $this->context->link->getModuleLink($this->name, 'webhook', [], true);
        $gatewayWebhook = Module::isInstalled('blokbay') ? $this->context->link->getModuleLink('blokbay', 'webhook', [], true) : '';
        $currencies = [];
        foreach (array_keys(BlokbayDonationsApi::CURRENCIES) as $c) {
            $currencies[] = ['id' => $c, 'name' => $c];
        }
        $form = ['form' => [
            'legend' => ['title' => $this->t('Donation settings')],
            'description' => ($gatewayWebhook !== ''
                ? sprintf($this->t('One webhook URL per Blokbay account: keep the URL of the Blokbay crypto payments module (%s). Payments of this module are read from it too.'), $gatewayWebhook)
                : sprintf($this->t('In Blokbay set the webhook URL to: %s'), $webhook))
                . ' ' . sprintf($this->t('Donation page: %s'), $this->context->link->getModuleLink($this->name, 'donate', [], true))
                . ' ' . $this->t('To show the block in a theme or a CMS page, add {widget name=\'blokbaydonations\'} or the hook displayBlokbayDonate.'),
            'input' => [
                ['type' => 'select', 'label' => $this->t('Currency'), 'name' => 'BLOKBAYDONATIONS_CURRENCY', 'desc' => $this->t('Donors pay in crypto at the current exchange rate.'), 'options' => ['query' => $currencies, 'id' => 'id', 'name' => 'name']],
                ['type' => 'text', 'label' => $this->t('Suggested amounts'), 'name' => 'BLOKBAYDONATIONS_AMOUNTS', 'desc' => $this->t('Separated by commas, up to 8. Example: 10,25,50,100')],
                ['type' => 'switch', 'label' => $this->t('Custom amount'), 'name' => 'BLOKBAYDONATIONS_ALLOW_CUSTOM', 'is_bool' => true, 'desc' => $this->t('Let donors type their own amount'), 'values' => [['id' => 'c_on', 'value' => 1, 'label' => $this->t('Yes')], ['id' => 'c_off', 'value' => 0, 'label' => $this->t('No')]]],
                ['type' => 'text', 'label' => $this->t('Minimum'), 'name' => 'BLOKBAYDONATIONS_MIN', 'class' => 'fixed-width-md', 'desc' => $this->t('Bitcoin is offered from the equivalent of 100 USD; stablecoins from 1 USD.')],
                ['type' => 'text', 'label' => $this->t('Maximum'), 'name' => 'BLOKBAYDONATIONS_MAX', 'class' => 'fixed-width-md'],
                ['type' => 'text', 'label' => $this->t('Purpose of the donation'), 'name' => 'BLOKBAYDONATIONS_PURPOSES', 'desc' => $this->t('One purpose is shown as text. Several purposes, separated by commas, become a list the donor chooses from.')],
                ['type' => 'text', 'label' => $this->t('Title'), 'name' => 'BLOKBAYDONATIONS_TITLE', 'lang' => true],
                ['type' => 'text', 'label' => $this->t('Button text'), 'name' => 'BLOKBAYDONATIONS_BUTTON', 'lang' => true],
                ['type' => 'textarea', 'label' => $this->t('Thank-you message'), 'name' => 'BLOKBAYDONATIONS_THANKS', 'lang' => true, 'desc' => $this->t('Shown to the donor after the payment. Leave empty for the default message.')],
                ['type' => 'switch', 'label' => $this->t('Donor email'), 'name' => 'BLOKBAYDONATIONS_ASK_EMAIL', 'is_bool' => true, 'desc' => $this->t('Show an optional email field'), 'values' => [['id' => 'e_on', 'value' => 1, 'label' => $this->t('Yes')], ['id' => 'e_off', 'value' => 0, 'label' => $this->t('No')]]],
                ['type' => 'switch', 'label' => $this->t('Show on the home page'), 'name' => 'BLOKBAYDONATIONS_HOME', 'is_bool' => true, 'values' => [['id' => 'h_on', 'value' => 1, 'label' => $this->t('Yes')], ['id' => 'h_off', 'value' => 0, 'label' => $this->t('No')]]],
            ],
            'submit' => ['title' => $this->t('Save')],
        ]];
        list($advancedTitle, $advancedNote) = BlokbayDonationsBridge::connectCore(self::PREFIX)->advanced();
        $formKeys = ['form' => [
            'legend' => ['title' => $advancedTitle],
            'description' => $advancedNote,
            'input' => [
                ['type' => 'text', 'label' => $this->t('Secret key'), 'name' => 'BLOKBAYDONATIONS_SECRET_KEY', 'desc' => $this->t('Leave the three keys empty to use the keys already saved in the Blokbay crypto payments module.')],
                ['type' => 'text', 'label' => $this->t('Public key'), 'name' => 'BLOKBAYDONATIONS_PUBLIC_KEY', 'desc' => $this->t('Checked on every webhook.')],
                ['type' => 'text', 'label' => $this->t('Webhook signing secret'), 'name' => 'BLOKBAYDONATIONS_WEBHOOK_SECRET', 'desc' => $this->t('Saved. Leave empty to keep it.')],
                ['type' => 'text', 'label' => $this->t('API address'), 'name' => 'BLOKBAYDONATIONS_BASE_URL', 'desc' => $this->t('Leave as it is.')],
            ],
            'submit' => ['title' => $this->t('Save')],
        ]];
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->submit_action = 'submitBlokbaydonations';
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->languages = $this->context->controller->getLanguages();
        $values = [
            'BLOKBAYDONATIONS_SECRET_KEY' => '',
            'BLOKBAYDONATIONS_WEBHOOK_SECRET' => '',
            'BLOKBAYDONATIONS_PUBLIC_KEY' => (string) Configuration::get('BLOKBAYDONATIONS_PUBLIC_KEY'),
            'BLOKBAYDONATIONS_BASE_URL' => BlokbayDonationsBridge::cleanBaseUrl((string) Configuration::get('BLOKBAYDONATIONS_BASE_URL')),
        ];
        foreach (['CURRENCY', 'AMOUNTS', 'ALLOW_CUSTOM', 'MIN', 'MAX', 'PURPOSES', 'ASK_EMAIL', 'HOME'] as $kk) {
            $values['BLOKBAYDONATIONS_' . $kk] = Configuration::get('BLOKBAYDONATIONS_' . $kk);
        }
        foreach (['TITLE', 'BUTTON', 'THANKS'] as $kk) {
            foreach (Language::getIDs(false) as $idLang) {
                $values['BLOKBAYDONATIONS_' . $kk][$idLang] = (string) Configuration::get('BLOKBAYDONATIONS_' . $kk, $idLang);
            }
        }
        $helper->fields_value = $values;
        $rows = Db::getInstance()->executeS('SELECT * FROM ' . self::table() . ' ORDER BY `id_donation` DESC LIMIT 200');
        $list = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            $list[] = ['id' => (int) $r['id_donation'], 'date' => $r['date_add'], 'amount' => BlokbayDonationsBridge::money($r['amount'], $r['currency']), 'purpose' => $r['purpose'], 'email' => $r['email'], 'status' => $this->statusText($r['status']), 'status_code' => $r['status'], 'tx' => $r['tx'], 'coin' => $r['coin']];
        }
        $totals = [];
        foreach ((array) Db::getInstance()->executeS('SELECT `currency`, COUNT(*) AS n, SUM(`amount`) AS s FROM ' . self::table() . ' WHERE `status` = \'paid\' GROUP BY `currency`') as $t) {
            $totals[] = sprintf('%s (%d)', BlokbayDonationsBridge::money($t['s'], $t['currency']), (int) $t['n']);
        }
        $this->context->smarty->assign(['bbd' => [
            'list' => $list,
            'totals' => implode(' | ', $totals),
            't' => ['title' => $this->t('Crypto donations'), 'none' => $this->t('No crypto donations yet.'), 'date' => $this->t('Date'), 'amount' => $this->t('Amount'), 'purpose' => $this->t('Purpose'), 'email' => $this->t('Email'), 'status' => $this->t('Status'), 'tx' => $this->t('Transaction'), 'paid' => $this->t('Paid')],
        ]]);

        return $out . $helper->generateForm([$form, $formKeys]) . $this->display(__FILE__, 'views/templates/admin/list.tpl');
    }
}
