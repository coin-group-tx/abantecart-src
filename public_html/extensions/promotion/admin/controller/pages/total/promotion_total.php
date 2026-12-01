<?php
if (!defined('DIR_CORE') || !IS_ADMIN) {
    header('Location: static_pages/');
}

class ControllerPagesTotalPromotionTotal extends AController
{
    public $error = [];
    public $fields = [
        'promotion_total_status',
        'promotion_total_sort_order',
        'promotion_total_calculation_order',
        'promotion_total_total_type',
    ];

    public function main()
    {
        $this->loadModel('setting/setting');
        $this->loadLanguage('extension/total');
        $this->loadLanguage('promotion/promotion');

        if ($this->request->is_POST() && ($this->_validate())) {
            $this->model_setting_setting->editSetting('promotion_total', $this->request->post);
            $this->session->data['success'] = $this->language->get('promotion_total_text_success');
            redirect($this->html->getSecureURL('total/promotion_total'));
        }

        $this->document->setTitle($this->language->get('total_name'));

        $this->data['error_warning'] = $this->error['warning'] ?? '';
        $this->data['success'] = $this->session->data['success'];
        if (isset($this->session->data['success'])) {
            unset($this->session->data['success']);
        }

        $this->document->initBreadcrumb(
            [
                'href'      => $this->html->getSecureURL('index/home'),
                'text'      => $this->language->get('text_home'),
                'separator' => false,
            ]
        );
        $this->document->addBreadcrumb(
            [
                'href'      => $this->html->getSecureURL('extension/total'),
                'text'      => $this->language->get('heading_title'),
                'separator' => ' :: ',
            ]
        );
        $this->document->addBreadcrumb(
            [
                'href'      => $this->html->getSecureURL('total/promotion_total'),
                'text'      => $this->language->get('total_name'),
                'separator' => ' :: ',
                'current'   => true,
            ]
        );

        foreach ($this->fields as $f) {
            $this->data[$f] = $this->request->post[$f] ?? $this->config->get($f);
        }

        $this->data ['action'] = $this->html->getSecureURL('total/promotion_total');
        $this->data['cancel'] = $this->html->getSecureURL('extension/total');
        $this->data ['heading_title'] = $this->language->get('text_edit').$this->language->get('total_name');
        $this->data ['form_title'] = $this->language->get('heading_title');
        $this->data ['update'] = $this->html->getSecureURL(
            'listing_grid/total/update_field',
            '&id=promotion_total'
        );

        $form = new AForm ('HS');
        $form->setForm(
            [
                'form_name' => 'editFrm',
                'update'    => $this->data ['update'],
            ]
        );

        $this->data['form']['form_open'] = $form->getFieldHtml(
            [
                'type'   => 'form',
                'name'   => 'editFrm',
                'action' => $this->data ['action'],
                'attr'   => 'confirm-exit="true" class="aform form-horizontal"',
            ]
        );
        $this->data['form']['submit'] = $form->getFieldHtml(
            [
                'type' => 'button',
                'name' => 'submit',
                'text' => $this->language->get('button_save'),
            ]
        );
        $this->data['form']['cancel'] = $form->getFieldHtml(
            [
                'type' => 'button',
                'name' => 'cancel',
                'text' => $this->language->get('button_cancel'),
            ]
        );

        $this->data['form']['fields']['status'] = $form->getFieldHtml(
            [
                'type'  => 'checkbox',
                'name'  => 'promotion_total_status',
                'value' => $this->data['promotion_total_status'],
                'style' => 'btn_switch',
            ]
        );

        $this->data['form']['fields']['total_type'] = $form->getFieldHtml(
            [
                'type'  => 'hidden',
                'name'  => 'promotion_total_total_type',
                'value' => 'promotion',
            ]
        );
        $this->data['form']['fields']['sort_order'] = $form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'promotion_total_sort_order',
                'value' => $this->data['promotion_total_sort_order'],
            ]
        );
        $this->data['form']['fields']['calculation_order'] = $form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'promotion_total_calculation_order',
                'value' => $this->data['promotion_total_calculation_order'],
            ]
        );
        $this->view->assign('help_url', $this->gen_help_url('edit_promotion_total'));
        $this->view->batchAssign($this->data);
        $this->processTemplate('pages/total/form.tpl');
    }

    protected function _validate()
    {
        if (!$this->user->canModify('total/promotion_total')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }
        $this->extensions->hk_ValidateData($this);
        return (!$this->error);
    }
}
