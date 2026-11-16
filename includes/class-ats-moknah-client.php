<?php

namespace AtsMoknahPlugin;

if (!defined('ABSPATH')) exit;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

class MoknahClient {
    private string $apiEndpoint;
    private string $privateKey;
    private Client $http;

    public function __construct(string $apiEndpoint, string $privateKey) {
        $this->apiEndpoint = $apiEndpoint;
        $this->privateKey = $privateKey;
        $this->http = new Client(['timeout' => 30]);
    }

    /**
     * Send an article to Moknah for audio generation.
     *
     * @param string $preprocessType "0" none, "2" Arabic Tashkeel (Arabic only)
     * @param string $language       ISO 639-1 code of the article's language ("ar", "en"...)
     *
     * @throws GenerationException with a code from the Errors catalogue
     */
    public function processText(
        string $text,
        ?string $name,
        string $articleId,
        string $voiceId,
        string $callbackURL,
        string $preprocessType = "0",
        bool $regenerate = false,
        string $language = ''
    ): string {
        $postData = [
            'name' => $name,
            'articleId' => $articleId,
            'voiceId' => $voiceId,
            'callbackURL' => $callbackURL,
            'preprocessType' => $preprocessType,
            'regenerate' => $regenerate,
        ];
        if ($language !== '') {
            $postData['language'] = $language;
        }
        $payload = [
            'text' => $text,
            'postData' => $postData,
        ];
        try {

            $response = $this->http->post($this->apiEndpoint, [
                'headers' => [
                    'Authorization' => "Bearer {$this->privateKey}",
                    'Content-Type' => 'application/json'
                ],
                'json' => $payload,
                'verify' => true,
            ]);
            update_post_meta(
                intval($articleId),
                '_moknah_preprocess_type',
                sanitize_text_field($preprocessType)
            );
            return (string)$response->getBody();
        } catch (ConnectException $e) {
            // No response at all: DNS, TLS, firewall or a connection timeout.
            throw new GenerationException(
                Errors::isTimeoutText($e->getMessage()) ? 'request_timeout' : 'connection_failed',
                $e->getMessage()
            );
        } catch (RequestException $e) {
            $response = $e->getResponse();
            throw Errors::fromApiResponse(
                $response ? $response->getStatusCode() : 0,
                $response ? (string)$response->getBody() : '',
                $e->getMessage()
            );
        } catch (GuzzleException $e) {
            throw new GenerationException('connection_failed', $e->getMessage());
        }
    }
}
