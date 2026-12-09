<style>
    .d_none{
        display: none;
    }
    td.token div{
        white-space: nowrap;
        width: 300px;
        overflow-x: scroll;
    }
    td.token{
        width: 300px;
    }
</style>

<div class="text-center">
    <h1>
        {__("module_admin.devices")}
    </h1>
</div>
<p class="text-center"><a class="btn btn-primary" href="{"module_admin.mobile"|fn_url}">{__("module_admin.mobile_menu")}</a></p>
<input type="hidden" id="site_id" value="{$site_id}">
<table class="table devices">
    <thead>
    <tr class="column-headers">
        <th>
            {__("module_admin.device_model")}
        </th>
        <th>
            {__("module_admin.os")}
        </th>
        <th>
            {__("module_admin.created_at")}
        </th>
        <th>
            {__("delete")}
        </th>
    </tr>
    </thead>
    <tbody>
    {if $devices}
        {foreach from=$devices item=device}
            <tr>
                <td>
                    {$device.device_model}
                </td>
                <td>
                    {$device.device_platform}
                </td>
                <td>
                    {$device.created_at}
                </td>
                <td class="text-center">
                    <a class="cm-ajax cm-comet btn" data-device_id="{$device.device_id}" data-toggle="tooltip" title="">
                        <i class="icon-trash text-info"></i>
                    </a>
                </td>
            </tr>
        {/foreach}
    {/if}
    </tbody>
</table>
{if !$devices}
    <div class="text-center">
        {__("empty")}
    </div>
{/if}

{script src="js/addons/module_admin/back.js"}
