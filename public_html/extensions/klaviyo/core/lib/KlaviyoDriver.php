<?php

use contracts\MailApi;
use KlaviyoAPI\ApiException;
use KlaviyoAPI\Configuration;
use KlaviyoAPI\KlaviyoAPI;
use KlaviyoAPI\Model\EventCreateQueryV2;
use KlaviyoAPI\Model\ProfileUpsertQuery;
use KlaviyoAPI\Model\TemplateCreateQuery;
use Symfony\Component\Mime\Email;
use GuzzleHttp\Client;

class KlaviyoDriver implements MailApi
{
    protected ADB $db;
    protected AConfig $config;
    protected ALog $log;
    public $placeholders = [];
    public $profileProps = [];

    public function __construct(protected Registry $registry)
    {
        $this->config = $this->registry->get('config');
        $this->db = $this->registry->get('db');
        $this->log = $this->registry->get('log');
    }

    /**
     * @return string
     */
    public function getProtocol(): string
    {
        return 'mail_api';
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return 'Klaviyo Api';
    }

    public function send(AMail $mail): MailApiResponse
    {
        try {
            $klaviyo = new KlaviyoAPI(
                $this->config->get('klaviyo_api_key'),
                $num_retries = 3,
                $wait_seconds = 3,
                $guzzle_options = ['verify' => false]
            );
            $templateInfo = $mail->getEmailTemplate();
            $emailTo = $mail->getEmail()->getTo();
            /** @var ALanguage $aLang */
            $aLang = $this->registry->get('language');

            $languageName = count($aLang->getActiveLanguages()) > 1
                ? $aLang->getLanguageDetailsByID($aLang->getLanguageID())['name']
                : '';
            $metricName = ExtensionKlaviyo::buildMetricName(
                (string) $this->config->get('klaviyo_metric_prefix'),
                (string) $templateInfo['text_id'],
                $languageName
            );
            if (!$metricName) {
                throw new AException(
                    'Klaviyo: Metric name ' . $metricName
                    . ' exceeds maximum length of 128 characters! Please use short email template Text ID'
                );
            }

            $this->placeholders = $mail->getPlaceholders();
            //add ability to change placeholder set & profile properties from hooks
            $this->registry->get('extensions')->hk_ProcessData($this, __FUNCTION__);

            $queryData = [
                'data' => [
                    'type'       => 'event',
                    'attributes' => [
                        'profile'    => [
                            'data' => [
                                'type'       => 'profile',
                                'attributes' => [
                                    'email'      => current($emailTo)->getAddress(),
                                    'properties' => $this->profileProps,
                                ],
                            ],
                        ],
                        'metric'     => [
                            'data' => [
                                'type'       => 'metric',
                                'attributes' => [
                                    'name' => $metricName,
                                ],
                            ],
                        ],
                        'properties' => array_merge(
                            ['subject' => $mail->getEmail()->getSubject()],
                            $this->placeholders
                        ),
                    ],
                ],
            ];
            $event = new EventCreateQueryV2($queryData);
            $klaviyo->Events->createEvent($event);
            return new MailApiResponse(true, 200, ['message' => 'Email sent successfully']);
        } catch (ApiException $e) {
            $errorText = $e->getMessage() . PHP_EOL
                . var_export(json_decode($e->getResponseBody(), JSON_PRETTY_PRINT), true);
            $this->log->write('Klaviyo API Error: ' . $errorText);
            return new MailApiResponse(false, $e->getCode(), ['error' => $errorText]);
        } catch (Exception $e) {
            $this->log->write('Klaviyo API Error: ' . $e->getMessage());
            return new MailApiResponse(false, $e->getCode(), ['error' => $e->getMessage()]);
        }
    }
}