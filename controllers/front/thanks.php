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

/**
 * Thank-you page after the payment (address with the secret key of the donation).
 */
class BlokbaydonationsThanksModuleFrontController extends ModuleFrontController
{
    /** @var Blokbaydonations */
    public $module;

    public function initContent()
    {
        parent::initContent();
        $thanks = $this->module->thankYou((int) Tools::getValue('id'), (string) Tools::getValue('key'));
        if ($thanks === null) {
            http_response_code(404);
        }
        $this->context->smarty->assign(['bbd_thanks' => $thanks, 'bbd_back' => $this->context->link->getPageLink('index', true)]);
        $this->setTemplate('module:blokbaydonations/views/templates/front/thanks.tpl');
    }
}
