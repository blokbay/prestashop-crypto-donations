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
 * "Donate in crypto" page. POST: checks the form token and the amount, records the donation, creates the Blokbay payment and sends
 * the donor to the payment page.
 */
class BlokbaydonationsDonateModuleFrontController extends ModuleFrontController
{
    /** @var Blokbaydonations */
    public $module;

    public function postProcess()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Tools::isSubmit('bbd_submit')) {
            if (Tools::getValue('cancelled')) {
                $this->warning[] = $this->module->t('The donation was not completed. You can try again whenever you like.');
            }

            return;
        }
        $res = $this->module->start([
            'token' => (string) Tools::getValue('bbd_token'),
            'amount' => (string) Tools::getValue('bbd_amount'),
            'custom' => (string) Tools::getValue('bbd_custom'),
            'purpose' => (string) Tools::getValue('bbd_purpose'),
            'email' => (string) Tools::getValue('bbd_email'),
        ], Tools::getRemoteAddr());
        if (!empty($res['url'])) {
            Tools::redirect($res['url']);
        }
        $this->errors[] = $this->module->errorText(isset($res['error']) ? $res['error'] : 'api');
    }

    public function initContent()
    {
        parent::initContent();
        $this->context->smarty->assign($this->module->getWidgetVariables('page', []));
        $this->setTemplate('module:blokbaydonations/views/templates/front/donate.tpl');
    }
}
