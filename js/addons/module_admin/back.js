(function (_, $) {
    $(document).ready(function() {
        $(document).on('click', 'a[data-device_id]', function (e) {
            e.preventDefault();
            
            var deviceId = $(this).data('device_id');
            var siteId = $('#site_id').val();
            var $row = $(this).closest('tr');
            var request_data = {
                'device_id': deviceId,
                'site_id': siteId
            };

            $.ceAjax('request', fn_url('module_admin.delete_device'), {
                method: 'post',
                data: request_data,
                callback: function(response) {
                    var notifications = response.notifications;
                    var success = false;

                    for (var key in notifications) {
                        if (notifications.hasOwnProperty(key)) {
                            var notification = notifications[key];
                            if (notification.type === 'N') {
                                success = true;
                                break;
                            }
                        }
                    }

                    if (success) {
                        $row.remove();
                    }
                }
            });
        });
    });
})(Tygh, Tygh.$);


