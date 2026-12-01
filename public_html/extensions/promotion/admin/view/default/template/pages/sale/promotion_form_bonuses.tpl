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
		<div id="bonuses_list">
			<?php
			foreach ($form['fields'] as $name => $field_arr) {
				${'entry_' . $name} = $field_arr['text'];
				$field = $field_arr['field'];
			?>
			<div class="form-group" data-row_id="<?php echo $field_arr['id']?>">
				<label class="control-label col-sm-3 col-xs-12"
				       for="<?php echo $field->element_id; ?>"><?php echo ${'entry_' . $name}; ?></label>
				<div class="form-inline afield">
						<?php echo $field; ?>
					&nbsp;<a class="btn btn-danger" data-confirmation="delete" onclick="removeBonus(this);"><i class="fa fa-minus"></i></a>
				</div>
			</div>
			<?php } ?><!-- <div class="fieldset"> -->

		</div>
	</div>

	<div class="panel-body panel-body-nopadding tab-content col-xs-12">
		<label class="h4 heading"><?php echo $bonus_object['text']; ?></label>

		<div class="form-group form-inline">
			<label class="control-label col-sm-3 col-xs-12"></label>

			<div class="input-group afield col-sm-3 col-xs-12">
				<?php echo $bonus_object['field']; ?>
			</div>
			<div class="input-group afield col-sm-3 col-xs-12 col-">
				<a id="add_bonus" class="btn btn-success"><i class="fa fa-plus"></i></a>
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
		wrap();
	});

	var wrap = function(){
		if($('div[data-row_id="discount_products"]')){
			$('div[data-row_id="discount_products"] .chosen-container-multi').css('width', '45%').addClass('col-sm-offset-3 mt10');
		}
		if($('div[data-row_id="free_products"]')){
			$('div[data-row_id="free_products"] .chosen-container-multi').css('width', '45%');
		}
		if($('div[data-row_id="gift_products"]')){
			$('div[data-row_id="gift_products"] .chosen-container-multi').css('width', '45%');
		}
	}

	$('#promotionFrm').on('submit', function(){
		$('input[id^="discount_products_quantity"]').not('.chosen-choices input[id^="discount_products_quantity"]').attr('disabled','disabled');
		$('input[id^="gift_products_quantity"]').not('.chosen-choices input[id^="gift_products_quantity"]').attr('disabled','disabled');
	});


	var idx = $('#bonuses_list div.form-group').length + 1;
	$('#add_bonus').click(function () {
		var row_id = $('#promotionFrm_bonus_object').val();
		if (row_id === '0' || $('div[data-row_id="'+row_id+'"]').length>0) {
			return null;
		}



		$.ajax({
			url: '<?php echo $bonus_url; ?>',
			type: 'POST',
			dataType: 'json',
			data: {'bonus_object': row_id, 'idx': idx},
			success: function (data) {
				$('#bonuses_list').append('<div class="form-group" data-row_id="'+row_id+'"><label class="control-label col-sm-3 col-xs-12">' + data.text + '</label><div class="form-inline">' + data.fields + '&nbsp;<a class="btn btn-danger remove_cond" data-confirmation="delete" onclick="removeBonus(this);"><i class="fa fa-minus"></i></a></div></div>');

				$("#promotionFrm").prop('changed', 'true');
				idx++;

				$('#promotionFrm_bonus_object').val(0).change();
				wrap();
			}
		});
	});

	var removeBonus = function (elm) {
		$(elm).parents('.form-group').remove();
		$("#promotionFrm").prop('changed', 'true');
	}
</script>
