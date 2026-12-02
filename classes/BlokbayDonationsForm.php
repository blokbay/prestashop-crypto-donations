<?php

/**
 * Blokbay Crypto Donations for PrestaShop.
 *
 * @author    Blokbay <mail@blokbay.com>
 * @copyright 2026 Blokbay
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_') && !defined('BLOKBAY_TEST')) {
    exit;
}

/**
 * Rules of the donation form, pure functions (unit tested): the amount always comes from the settings of the shop (a suggested amount,
 * or a custom amount between the minimum and the maximum); the form only sends which one the donor chose, so the amount, the currency
 * and the purposes cannot be changed by the visitor.
 */
class BlokbayDonationsForm
{
    public const MAX_AMOUNTS = 8;
    public const MAX_PURPOSES = 12;

    /**
     * Suggested amounts from "10, 25,50" with the decimals of the currency: positive, unique, at most 8, in the order typed.
     *
     * @return string[]
     */
    public static function amounts($value, $currency)
    {
        $out = [];
        foreach (explode(',', (string) $value) as $v) {
            $v = trim(str_replace(' ', '', $v));
            if ($v === '' || !preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v) || (float) $v < 1) {
                continue;
            }
            $a = BlokbayDonationsApi::amount($v, $currency);
            if (!in_array($a, $out, true)) {
                $out[] = $a;
            }
            if (count($out) >= self::MAX_AMOUNTS) {
                break;
            }
        }

        return $out;
    }

    /**
     * Purposes from "Clean water, School meals": plain text, at most 80 characters each, at most 12.
     *
     * @return string[]
     */
    public static function purposes($value)
    {
        $out = [];
        foreach (explode(',', (string) $value) as $p) {
            $p = trim(preg_replace('/[\x00-\x1F\x7F<>]/u', '', strip_tags($p)));
            $p = function_exists('mb_substr') ? mb_substr($p, 0, 80) : substr($p, 0, 80);
            if ($p !== '' && !in_array($p, $out, true)) {
                $out[] = $p;
            }
        }

        return array_slice($out, 0, self::MAX_PURPOSES);
    }

    /**
     * Amount chosen by the donor, or null when it is not accepted.
     *
     * @param array $cfg currency, amounts (strings), custom (bool), min, max (strings, 0 = no maximum)
     * @param string $choice index of the suggested amount (0, 1, ...)
     * @param string $custom amount typed by the donor
     *
     * @return string|null amount with the decimals of the currency
     */
    public static function chosenAmount(array $cfg, $choice, $custom)
    {
        $cur = $cfg['currency'];
        $custom = trim(str_replace([' ', ','], ['', '.'], (string) $custom));
        if ($custom !== '') {
            if (empty($cfg['custom'])) {
                return null;
            }
            $dec = BlokbayDonationsApi::CURRENCIES[$cur];
            if (!preg_match($dec ? '/^\d{1,9}(\.\d{1,2})?$/' : '/^\d{1,9}$/', $custom)) {
                return null;
            }
            $value = BlokbayDonationsApi::amount($custom, $cur);
            $min = max(1.0, (float) $cfg['min']);
            $max = (float) $cfg['max'];
            if ((float) $value < $min || ($max > 0 && (float) $value > $max)) {
                return null;
            }

            return $value;
        }
        $choice = (string) $choice;
        if (!ctype_digit($choice) || !isset($cfg['amounts'][(int) $choice])) {
            return null;
        }

        return $cfg['amounts'][(int) $choice];
    }

    /**
     * Purpose chosen by the donor: one of the purposes of the settings (the first when the choice is not valid), '' when none.
     */
    public static function chosenPurpose(array $purposes, $choice)
    {
        if (!$purposes) {
            return '';
        }
        $choice = (string) $choice;

        return ctype_digit($choice) && isset($purposes[(int) $choice]) ? $purposes[(int) $choice] : $purposes[0];
    }

    /**
     * Token of the form, valid for about one day (current and previous 12-hour block).
     */
    public static function token($secret, $now = null)
    {
        $block = (int) floor(($now === null ? time() : (int) $now) / 43200);

        return substr(hash_hmac('sha256', 'blokbaydonations-form|' . $block, (string) $secret), 0, 24);
    }

    public static function tokenOk($token, $secret, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $token = (string) $token;

        return $token !== '' && (hash_equals(self::token($secret, $now), $token) || hash_equals(self::token($secret, $now - 43200), $token));
    }
}
