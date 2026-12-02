{**
 * Blokbay Crypto Donations for PrestaShop.
 *
 * @author    Blokbay <mail@blokbay.com>
 * @copyright 2026 Blokbay
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<div class="panel" id="blokbaydonations-list">
  <h3>{$bbd.t.title|escape:'html':'UTF-8'}</h3>
  {if $bbd.totals}<p><strong>{$bbd.t.paid|escape:'html':'UTF-8'}:</strong> {$bbd.totals|escape:'html':'UTF-8'}</p>{/if}
  {if !$bbd.list}
    <p>{$bbd.t.none|escape:'html':'UTF-8'}</p>
  {else}
    <table class="table">
      <thead><tr><th>#</th><th>{$bbd.t.date|escape:'html':'UTF-8'}</th><th>{$bbd.t.amount|escape:'html':'UTF-8'}</th><th>{$bbd.t.purpose|escape:'html':'UTF-8'}</th><th>{$bbd.t.email|escape:'html':'UTF-8'}</th><th>{$bbd.t.status|escape:'html':'UTF-8'}</th><th>{$bbd.t.tx|escape:'html':'UTF-8'}</th></tr></thead>
      <tbody>
        {foreach from=$bbd.list item=d}
          <tr data-status="{$d.status_code|escape:'html':'UTF-8'}"><td>{$d.id|intval}</td><td>{$d.date|escape:'html':'UTF-8'}</td><td>{$d.amount|escape:'html':'UTF-8'}</td><td>{$d.purpose|escape:'html':'UTF-8'}</td><td>{$d.email|escape:'html':'UTF-8'}</td><td>{$d.status|escape:'html':'UTF-8'}</td><td>{$d.coin|escape:'html':'UTF-8'} <code>{$d.tx|escape:'html':'UTF-8'}</code></td></tr>
        {/foreach}
      </tbody>
    </table>
  {/if}
</div>
