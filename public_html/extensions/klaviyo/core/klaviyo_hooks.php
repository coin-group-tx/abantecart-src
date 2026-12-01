<?php


if (! defined ( 'DIR_CORE' )) {
 header ( 'Location: static_pages/' );
}

class ExtensionKlaviyo extends Extension
{
    protected function isEnabled()
    {
        return Registry::getInstance()->get('config')->get('config_mail_transporting') == 'mailapi_klaviyo'
            && Registry::getInstance()->get('config')->get('klaviyo_status');
    }
    /**
     * @param string $prefix
     * @param string $textId
     * @param string $languageName
     * @return false|string
     */
    public static function buildMetricName(string $prefix, string $textId, string $languageName = '')
    {
        $output = $prefix . str_replace(' ','',ucwords(str_replace('_', ' ', $textId))) . ucfirst($languageName);
        if(mb_strlen($output)>128){
            return false;
        }
        return $output;
    }
    public function onControllerPagesDesignEmailTemplates_UpdateData()
    {
        if(!$this->isEnabled()){
            return;
        }
        $that = $this->baseObject;
        if( $this->baseObject_method != 'update'){
            return;
        }

        $formData = $that->view->getData('form');
        $form = new AForm ('ST');
        $form->setForm(['form_name' => 'emailTemplateFrm']);
        $that->view->assign('entry_klaviyo_template_id', $that->language->get('klaviyo_template_id','klaviyo/klaviyo'));
        $formData['fields']['klaviyo_template_id'] = $form->getFieldHtml(
            [
                'type' => 'input',
                'name' => 'klaviyo_template_id',
                'value' => $that->data['klaviyo_template_id'],
                'help_url'=> $that->data['klaviyo_template_id']
                    ? 'https://www.klaviyo.com/email-editor/'.$that->data['klaviyo_template_id'].'/edit'
                    : ''
            ]
        );
        $that->view->assign('form', $formData);
    }

    public function onModelCheckoutOrder_ProcessData()
    {
        if(!$this->isEnabled()){
            return;
        }
        /** @var ModelCheckoutOrder $that */
        $that = $this->baseObject;
        if(func_get_arg(0) == 'sf_order_confirm_mail'){
            $products = $that->data['mail_template_data']['products'];
            foreach($products as &$product){
                $product['thumbnail_url'] = $product['thumbnail_remote_url'] ?? '';
            }
            $that->data['mail_template_data']['products'] = $products;
            $that->data['mail_template_data']['logo_uri'] = $that->data['mail_template_data']['logo_uri'] ?? '';
            $that->data['mail_template_data']['logo_html'] = $that->data['mail_template_data']['logo_html'] ?? '';
            unset($that->data['mail_template_data']['comment']);
        }
    }
}
