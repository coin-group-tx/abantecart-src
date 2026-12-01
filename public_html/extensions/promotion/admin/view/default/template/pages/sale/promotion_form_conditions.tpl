<?php include($tpl_common_dir . 'action_confirm.tpl'); ?>

<ul class="nav nav-tabs nav-justified nav-profile">
	<?php foreach($tabs as $group){ ?>
		<li <?php echo($group['active'] ? 'class="active"' : '') ?>>
			<a href="<?php echo $group['href']; ?>"><span><?php echo $group['text']; ?></span></a></li>
	<?php } ?>
	<?php echo $this->getHookVar('extension_tabs'); ?>
</ul>

<div id="content" class="panel panel-default">
	<div class="panel-heading col-xs-12">
		<?php include($tpl_common_dir . 'content_buttons.tpl'); ?>
	</div>
	<?php echo $form['form_open']; ?>
	<div class="panel-body panel-body-nopadding tab-content col-xs-12">
		<label class="h4 heading"><?php echo $form_title; ?></label>
		<?php $field = $conditions_relation['fields']['if']; ?>
		<div class="form-group form-inline">
			<div class="col-sm-3 col-xs-12 form-inline">
				<label class="control-label col-sm-5 col-xs-6"
				       for="<?php echo $field['field']->element_id; ?>"><?php echo $field['text']; ?></label>

				<div class="input-group afield col-sm-4 col-xs-6"><?php echo $field['field']; ?></div>
			</div>
			<?php $field = $conditions_relation['fields']['value']; ?>
			<div class="col-sm-5 col-xs-12 form-inline">
				<label class="control-label col-sm-7 col-xs-12"
				       for="<?php echo $field['field']->element_id; ?>"><?php echo $field['text']; ?></label>

				<div class="input-group afield col-sm-5 col-xs-6"><?php echo $field['field']; ?></div>
			</div>
		</div>
		<div id="conditions_list">
			<?php
			foreach ($form['fields'] as $name => $field_arr) {
				${'entry_' . $name} = $field_arr['text'];
				$field = $field_arr['field'];
			?>
			<div class="form-group"  data-row_id="<?php echo $field_arr['id']?>">
				<label class="control-label col-sm-3 col-xs-12"
				       for="<?php echo $field->element_id; ?>"><?php echo ${'entry_' . $name}; ?></label>
				<div class="form-inline afield">
						<?php echo $field; ?>
					&nbsp;<a class="btn btn-danger remove_cond" data-confirmation="delete" onclick="removeCondition(this);"><i class="fa fa-minus"></i></a>
				</div>
			</div>
			<?php } ?>
		</div>
	</div>

	<div class="panel-body panel-body-nopadding tab-content col-xs-12">
		<label class="h4 heading"><?php echo $condition_object['text']; ?></label>

		<div class="form-group form-inline">
			<label class="control-label col-sm-3 col-xs-12"></label>

			<div class="input-group afield col-sm-3 col-xs-12">
				<?php echo $condition_object['field']; ?>
			</div>
			<div class="input-group afield col-sm-3 col-xs-12">
				<a id="add_condition" class="btn btn-success"><i class="fa fa-plus"></i></a>
			</div>
		</div>

		<div class="panel-footer col-xs-12">
			<div class="text-center">
				<button class="btn btn-primary lock-on-click">
					<i class="fa fa-save fa-fw"></i> <?php echo $form['submit']->text; ?>
				</button>
				<a class="btn btn-default" href="<?php echo $cancel; ?>">
					<i class="fa fa-arrow-left fa-fw"></i> <?php echo $form['cancel']->text; ?>
				</a>
			</div>
		</div>
	</div>
	</form>
</div>
<script type="text/javascript">
    $(document).ready(function () {
        $('.chosen-container-multi, .chosen-container-single').css('width', '30%');
    });
    var idx = $('#conditions_list div.form-group').length + 1;
    $('#add_condition').click(function () {
        if ($('#promotionFrm_condition_object').val() === '0' ||
            $('#' + $('#promotionFrm_condition_object').val()).length > 0) {
            return null;
        }

        $.ajax({
            url: '<?php echo $condition_url; ?>',
            type: 'POST',
            dataType: 'json',
            data: {'condition_object': $('#promotionFrm_condition_object').val(), 'idx': idx},
            success: function (data) {
                $('#conditions_list').append(
                    '<div class="form-group">' +
                        '<label class="control-label col-sm-3 col-xs-12">' + data.text + '</label>' +
                        '<div class="form-inline col-sm-7">' + data.fields + '&nbsp;<a class="btn btn-danger remove_cond" ' +
                            'data-confirmation="delete" onclick="removeCondition(this);"><i class="fa fa-minus"></i></a></div></div>'
                );
                $("#promotionFrm").attr('changed', 'true');
                idx++;

                $('#promotionFrm_condition_object').val(0).change();

                $('.chosen-container-multi, .chosen-container-single').css('width', '30%');
            }
        });
    });

    var removeCondition = function (elm) {
        $(elm).parents('.form-group').remove();
        $("#promotionFrm").attr('changed', 'true');
    }

    $('[name^=conditions]').on('keypress', function (e) {
        if (e.which === 13) {
            $('#promotionFrm')
                .prop('changed', 'submit')
                .prop('data-confirm-exit', 'false')
                .submit();
        }
    });
</script>