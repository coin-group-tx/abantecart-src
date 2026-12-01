<?php

use KlaviyoAPI\ApiException;
use KlaviyoAPI\KlaviyoAPI;
use KlaviyoAPI\Model\EventCreateQueryV2;
use KlaviyoAPI\Model\TemplateCreateQuery;

class ControllerResponsesExtensionKlaviyo extends AController
{
    public function upload_metrics()
    {
        $this->load->library('json');
        $this->loadLanguage('klaviyo/klaviyo');
        $this->loadModel('setting/setting');
        $klaviyoPk = preformatTextID($this->request->get['klaviyo_api_key']) ?: $this->config->get('klaviyo_api_key');
        $metricPrefix = preformatTextID($this->request->get['klaviyo_metric_prefix']) ?: $this->config->get('klaviyo_metric_prefix');
        $errorText = '';
        try {
            $klaviyo = new KlaviyoAPI(
                $klaviyoPk,
                $num_retries = 3,
                $wait_seconds = 3,
                $guzzle_options = ['verify' => false]
            );

            $sql = "SELECT * 
                    FROM " . $this->db->table('email_templates') . "
                    WHERE store_id='" . (int)$this->config->get('current_store_id') . "' 
                    ORDER BY language_id, text_id";
            $result = $this->db->query($sql);
            $templates = [];
            foreach ($result->rows as $row) {
                $templates[$row['language_id']][$row['text_id']] = $row;
            }
            foreach ($templates as $languageId => $templateList) {
                $languageName = (count($templates) > 1 ? ucfirst($this->language->getLanguageDetailsByID($languageId)['name']) : '');
                foreach ($templateList as $template) {
                    $placeholders = array_map(
                        'trim',
                        explode(',', $template['allowed_placeholders'])
                    );
                    $placeholders = array_combine($placeholders, $placeholders);
                    $metricName = ExtensionKlaviyo::buildMetricName($metricPrefix,$template['text_id'],$languageName);
                    if(!$metricName){
                        throw new AException(
                            'Klaviyo: Metric name '.$metricName
                            .' exceeds maximum length of 128 characters! Please use short email template Text ID'
                        );
                    }

                    //if the template wasn't pushed on API
                    //create new template
                    if (!$template['klaviyo_template_id']) {
                        try {
                            $tplQuery = new TemplateCreateQuery([
                                'data' => [
                                    'type'       => 'template',
                                    'attributes' => [
                                        'name'        => $metricName,
                                        'editor_type' => 'CODE',
                                        'html'        => $this->convertTemplateMustache2Django($template['html_body']),
                                        'text'        => strip_tags(html_entity_decode($template['text_body'])),
                                    ]
                                ]
                            ]);

                            $response = $klaviyo->Templates->createTemplate($tplQuery);
                            if (!$response || !isset($response['data']['id'])) {
                                throw new RuntimeException($this->language->get('error_template_creation'));
                            }
                            $template['klaviyo_template_id'] = $response['data']['id'];

                            //update template id in database
                            $this->db->query(
                                "UPDATE " . $this->db->table("email_templates") . " 
                                SET klaviyo_template_id = '" . $this->db->escape($template['klaviyo_template_id']) . "' 
                                WHERE text_id = '" . $this->db->escape($template['text_id']) . "' 
                                    AND language_id = '" . (int)$languageId . "'"
                            );
                        } catch (ApiException $e) {
                            $errorText = $e->getMessage() . PHP_EOL . var_export(json_decode($e->getResponseBody(), JSON_PRETTY_PRINT), true);
                            $this->log->write('Tried to create new template, but failed.' . $errorText);
                        } catch (Exception $e) {
                            $errorText = 'Tried to create new template, but failed.' . $e->getMessage();
                            $this->log->write($errorText);
                        }
                    }

                    $queryData = [
                        'data' => [
                            'type'       => 'event',
                            'attributes' => [
                                'profile'    => [
                                    'data' => [
                                        'type'       => 'profile',
                                        'attributes' => [
                                            'email' => $this->config->get('store_main_email') ?: 'test@' . SERVER_NAME,
                                        ]
                                    ]
                                ],
                                'metric'     => [
                                    'data' => [
                                        'type'       => 'metric',
                                        'attributes' => [
                                            'name' => $metricName,
                                        ]
                                    ]
                                ],
                                'properties' => ['subject' => 'test email'] + $placeholders
                            ]
                        ]
                    ];
                    $event = new EventCreateQueryV2($queryData);
                    $klaviyo->Events->createEvent($event);
                }
            }
        } catch (ApiException $e) {
            $errorText = $e->getMessage() . PHP_EOL . var_export(json_decode($e->getResponseBody(), JSON_PRETTY_PRINT), true);
            $this->log->write('Klaviyo API Error: ' . $errorText);
        } catch (Exception $e) {
            $errorText = 'Klaviyo API Error: ' . $e->getMessage();
            $this->log->write($errorText);
        }

        $json = [];

        if (!$errorText) {
            $json['message'] = $this->language->get('klaviyo_upload_success');
            $json['error'] = false;
        } else {
            $json['message'] = $errorText;
            $json['error'] = true;
        }

        $this->response->setOutput(AJson::encode($json));
    }

    protected function convertTemplateMustache2Django(string $html)
    {
        $html = html_entity_decode($html);
        //Convert variables
        $html = preg_replace('/\{\{\s*([^}#\/\^]+)\s*\}\}/', '{{ \1 }}', $html);

        //Convert if blocks
        $html = preg_replace('/\{\{#\s*([^}]+)\s*\}\}/', '{% if \1 %}', $html);
        $html = preg_replace('/\{\{\/\s*([^}]+)\s*\}\}/', '{% endif %}', $html);

        //Convert unless blocks  
        $html = preg_replace('/\{\{\^\s*([^}]+)\s*\}\}/', '{% if not \1 %}', $html);

        //Convert loops
        $html = preg_replace('/\{\{#\s*(products|totals)\s*\}\}/', '{% for item in \1 %}', $html);
        $html = preg_replace('/\{\{\/\s*(products|totals)\s*\}\}/', '{% endfor %}', $html);

        //Convert raw html
        $html = preg_replace('/\{\{\{\s*([^}]+)\s*\}\}\}/', '{{ \1|safe }}', $html);

        return $html;
    }
}