{**
 * Blokbay Crypto Donations for PrestaShop.
 *
 * @author    Blokbay <mail@blokbay.com>
 * @copyright 2026 Blokbay
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
{extends file='page.tpl'}

{block name='page_content'}
  {if $bbd_thanks}
    <div class="blokbaydonations-thanks alert {if $bbd_thanks.paid}alert-success{else}alert-info{/if}" role="status" data-paid="{if $bbd_thanks.paid}1{else}0{/if}">
      <p><strong>{$bbd_thanks.title|escape:'html':'UTF-8'}</strong></p>
      <p>{$bbd_thanks.status|escape:'html':'UTF-8'}</p>
    </div>
  {/if}
  <p><a href="{$bbd_back|escape:'html':'UTF-8'}">&larr;</a></p>
{/block}
