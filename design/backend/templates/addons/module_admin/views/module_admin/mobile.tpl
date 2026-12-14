{script src="js/addons/module_admin/qrcode.js"}
{script src="js/addons/module_admin/pairing.js"}

{capture name="mainbox"}
<p>{__("module_admin.pair_intro")}</p>

<div class="control-group">
    <label class="control-label" for="module_admin_device">{__("module_admin.pair_device_name")}</label>
    <div class="controls">
        <input type="text" id="module_admin_device" maxlength="100" value="">
        <button type="button" id="module_admin_pair" class="btn btn-primary">{__("module_admin.pair_create")}</button>
    </div>
</div>

<div id="module_admin_pair_result" style="display:none">
    <div id="module_admin_pair_qr" style="margin:10px 0"></div>
    <p>{__("module_admin.pair_code")}: <b id="module_admin_pair_code"></b> ({__("module_admin.pair_expires")})</p>
    <p>{__("module_admin.pair_payload")}</p>
    <textarea id="module_admin_pair_payload" rows="2" class="input-full" readonly="readonly"></textarea>
</div>

<h3>{__("module_admin.connections")}</h3>
<table class="table table-middle">
    <thead>
    <tr>
        <th>{__("module_admin.device_name")}</th>
        <th>{__("module_admin.connection_admin")}</th>
        <th>{__("module_admin.created_at")}</th>
        <th>{__("module_admin.connection_last_used")}</th>
        <th>&nbsp;</th>
    </tr>
    </thead>
    <tbody>
    {foreach from=$connections item=c}
        <tr>
            <td>{$c.device_name}</td>
            <td>{$c.firstname} {$c.lastname} ({$c.email})</td>
            <td>{$c.created_at|date_format:"`$settings.Appearance.date_format`, `$settings.Appearance.time_format`"}</td>
            <td>{if $c.last_used_at}{$c.last_used_at|date_format:"`$settings.Appearance.date_format`, `$settings.Appearance.time_format`"}{else}{__("module_admin.never")}{/if}</td>
            <td class="right">
                <a class="cm-post cm-confirm btn" data-ca-confirm-text="{__("module_admin.connection_revoke_confirm")}" href="{"module_admin.revoke_connection?id=`$c.id`"|fn_url}">{__("module_admin.connection_revoke")}</a>
            </td>
        </tr>
    {foreachelse}
        <tr class="no-items"><td colspan="5"><p class="no-items">{__("module_admin.no_connections")}</p></td></tr>
    {/foreach}
    </tbody>
</table>
<input type="hidden" id="module_admin_pair_error" value="{__("module_admin.pair_error")}">
{/capture}

{capture name="buttons"}
    {* The add-on settings (token lifetime, login limits, AI summary, low stock) live on the add-on page; vendors have no access there *}
    {if fn_check_view_permissions("addons.update", "GET")}
        <a class="btn" href="{"addons.update?addon=module_admin"|fn_url}">{__("settings")}</a>
    {/if}
{/capture}

{include file="common/mainbox.tpl" title=__("module_admin.mobile_title") content=$smarty.capture.mainbox buttons=$smarty.capture.buttons}
