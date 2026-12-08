(function (_, $) {
    $(document).on('click', '#module_admin_pair', function () {
        var btn = $(this);
        btn.prop('disabled', true);
        $.ceAjax('request', fn_url('module_admin.create_pairing'), {
            method: 'post',
            data: {device_name: $('#module_admin_device').val()},
            callback: function (response) {
                btn.prop('disabled', false);
                var p = response && response.module_admin_pairing;
                if (!p) {
                    alert($('#module_admin_pair_error').val());
                    return;
                }
                // the code never leaves the browser/server pair: the QR is drawn here
                var qr = qrcode(0, 'M');
                qr.addData(p.payload);
                qr.make();
                $('#module_admin_pair_qr').html(qr.createImgTag(5, 12));
                $('#module_admin_pair_payload').val(p.payload);
                $('#module_admin_pair_code').text(p.code);
                $('#module_admin_pair_result').show();
            },
            error_callback: function () {
                btn.prop('disabled', false);
                alert($('#module_admin_pair_error').val());
            }
        });
    });
}(Tygh, Tygh.$));
