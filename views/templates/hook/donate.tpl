{**
 * Blokbay Crypto Donations for PrestaShop.
 *
 * @author    Blokbay <mail@blokbay.com>
 * @copyright 2026 Blokbay
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<section class="blokbaydonations card card-block">
  <h2 class="h3">{$bbd.t.title|escape:'html':'UTF-8'}</h2>
  {if !$bbd.ready}
    <p>{$bbd.t.not_ready|escape:'html':'UTF-8'}</p>
  {else}
    <form method="post" action="{$bbd.action|escape:'html':'UTF-8'}" class="blokbaydonations-form">
      <input type="hidden" name="bbd_token" value="{$bbd.token|escape:'html':'UTF-8'}">
      {if $bbd.amounts}
        <div class="blokbaydonations-amounts" role="radiogroup">
          {foreach from=$bbd.amounts item=a}
            <label class="blokbaydonations-amount"><input type="radio" name="bbd_amount" value="{$a.i|intval}"{if $a.i == 0} checked{/if}> {$a.label|escape:'html':'UTF-8'}</label>
          {/foreach}
        </div>
      {/if}
      {if $bbd.custom}
        <label class="blokbaydonations-field">{$bbd.t.other|escape:'html':'UTF-8'}
          <input type="number" inputmode="decimal" min="{$bbd.min|escape:'html':'UTF-8'}" step="{$bbd.step|escape:'html':'UTF-8'}" name="bbd_custom" class="form-control">
        </label>
      {/if}
      {if count($bbd.purposes) > 1}
        <label class="blokbaydonations-field">{$bbd.t.purpose|escape:'html':'UTF-8'}
          <select name="bbd_purpose" class="form-control">
            {foreach from=$bbd.purposes key=i item=p}<option value="{$i|intval}">{$p|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </label>
      {elseif count($bbd.purposes) == 1}
        <p class="blokbaydonations-purpose">{$bbd.purposes[0]|escape:'html':'UTF-8'}</p>
      {/if}
      {if $bbd.ask_email}
        <label class="blokbaydonations-field">{$bbd.t.email|escape:'html':'UTF-8'}
          <input type="email" name="bbd_email" maxlength="255" autocomplete="email" class="form-control">
        </label>
      {/if}
      <button type="submit" name="bbd_submit" value="1" class="btn btn-primary">{$bbd.t.button|escape:'html':'UTF-8'}</button>
      <p class="blokbaydonations-note"><small>{$bbd.t.note|escape:'html':'UTF-8'}</small></p>
    </form>
  {/if}
</section>
