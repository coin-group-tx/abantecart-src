<div class="col-xs-2">
    <div class="row col-xs-2 input-group afield">
        <?php
        echo $this->html->buildElement(
            [
                'type'  => 'button',
                'name'  => 'upload_metrics',
                'title' => $klaviyo_text_upload_metrics,
                'text'  => $klaviyo_text_upload_metrics,
                'style' => 'btn btn-info',
                'href'  => '#'
            ]
        ); ?>
    </div>
</div>

<script type="text/javascript">
    $(document).on('ready', function() {
        $('#upload_metrics').on('click',function (e) {
            e.preventDefault();
            const $id = 'upload_metrics';
            const $url = '<?php echo $this->html->getSecureUrl('r/extension/klaviyo/upload_metrics'); ?>';

            $.ajax({
                url: <?php js_echo($this->html->getSecureUrl('r/extension/klaviyo/upload_metrics')); ?>,
                type: 'GET',
                dataType: 'json',
                data: {
                    'klaviyo_api_key' : $('#editSettings_klaviyo_api_key').val(),
                    'klaviyo_metric_prefix' : $('#editSettings_klaviyo_metric_prefix').val()
                },
                beforeSend: function () {
                    $('#'+$id).button('loading');
                },
                success: function (response) {
                    if (response.error) {
                        error_alert(response['message']);
                        return false;
                    }
                    info_alert(response['message']);
                    $('#'+$id).button('reset');
                },
                complete: function () {
                    $('#'+$id).button('reset');
                }
            });
            return false;
        });
    });
</script>
