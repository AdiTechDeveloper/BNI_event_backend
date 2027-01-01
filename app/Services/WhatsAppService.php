<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Sends WhatsApp messages with the driver set in config/whatsapp.php:
 * log (test), http (a text panel), meta (official Cloud API) or mart2meta (Mart2Meta panel).
 * The meta and mart2meta drivers send approved templates.
 */
class WhatsAppService
{
    /** Tries for one message while the panel wrongly answers "IP address is not allowed" */
    private const IP_BLOCK_TRIES = 8;
    private const IP_BLOCK_WAIT_MS = 300;

    /**
     * The panel used for one kind of message: "otp" or "welcome".
     * WHATSAPP_OTP_DRIVER / WHATSAPP_WELCOME_DRIVER, or WHATSAPP_DRIVER when those are empty.
     */
    public function driverFor(?string $message = null): string
    {
        $own = $message ? config("whatsapp.{$message}_driver") : null;

        return (string) ($own ?: config('whatsapp.driver'));
    }

    public function isEnabled(?string $message = null): bool
    {
        return in_array($this->driverFor($message), ['log', 'http', 'meta', 'mart2meta'], true);
    }

    /**
     * True when messages only go to the log file (local testing).
     */
    public function isLogOnly(?string $message = null): bool
    {
        return $this->driverFor($message) === 'log';
    }

    /**
     * 9876543210 -> 919876543210
     */
    public function formatPhone(string $mobile): string
    {
        $digits = preg_replace('/\D/', '', $mobile);

        if (strlen($digits) === 10) {
            return config('whatsapp.country_code', '91') . $digits;
        }

        return $digits;
    }

    /**
     * The 6 digit login code.
     *
     * @throws WhatsAppException
     */
    public function sendLoginCode(string $mobile, string $code, string $text): void
    {
        $driver = $this->driverFor('otp');

        if ($driver === 'mart2meta') {
            [$template, $language] = $this->mart2metaTemplate('otp_template', 'WHATSAPP_M2M_OTP_TEMPLATE');

            $this->mart2metaRequest('send-template-message', [
                'phone_number' => $this->formatPhone($mobile),
                'template_name' => $template,
                'template_language' => $language,
                'field_1' => $code,
            ]);

            return;
        }

        if ($driver === 'meta') {
            [$template, $language] = $this->metaTemplate('otp_template', 'WHATSAPP_META_OTP_TEMPLATE');

            $components = [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]]];

            // The "Copy code" button of an authentication template also needs the code
            if (config('whatsapp.meta.otp_button', true)) {
                $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]];
            }

            $this->sendMetaTemplate($mobile, $template, $components, $language);

            return;
        }

        $this->send($mobile, $text, $driver);
    }

    /**
     * The thank-you message after registration.
     * $values: name, event, registration ID, date, venue, pass link (in this order).
     * $qrImageUrl: public link of the QR image, used when sendsWelcomeQr() is true.
     *
     * @throws WhatsAppException
     */
    public function sendWelcome(string $mobile, array $values, string $text, ?string $qrImageUrl = null): void
    {
        $driver = $this->driverFor('welcome');

        if ($driver === 'mart2meta') {
            [$template, $language] = $this->mart2metaTemplate('welcome_template', 'WHATSAPP_M2M_WELCOME_TEMPLATE');

            $this->mart2metaWelcome($this->formatPhone($mobile), $template, $language, $values);

            return;
        }

        if ($driver === 'meta') {
            $parameters = array_map(fn ($value) => [
                'type' => 'text',
                // Meta does not allow new lines or tabs inside a template value
                'text' => trim(preg_replace('/\s+/', ' ', (string) $value)) ?: '-',
            ], array_values($values));

            $components = [['type' => 'body', 'parameters' => $parameters]];

            if ($this->sendsWelcomeQr()) {
                $this->checkImageUrl($qrImageUrl);

                array_unshift($components, [
                    'type' => 'header',
                    'parameters' => [['type' => 'image', 'image' => ['link' => $qrImageUrl]]],
                ]);
            }

            [$template, $language] = $this->metaWelcomeTemplate();

            $this->sendMetaTemplate($mobile, $template, $components, $language);

            return;
        }

        $this->send($mobile, $text, $driver);
    }

    /**
     * True when the thank-you message carries the QR image (WHATSAPP_META_WELCOME_QR_TEMPLATE is filled).
     */
    public function sendsWelcomeQr(): bool
    {
        return $this->driverFor('welcome') === 'meta'
            && trim((string) config('whatsapp.meta.welcome_qr_template')) !== '';
    }

    /**
     * Name and language of the thank-you template in use, with or without the QR image.
     *
     * @return array{0: string, 1: string}
     */
    public function metaWelcomeTemplate(): array
    {
        return $this->sendsWelcomeQr()
            ? $this->metaTemplate('welcome_qr_template', 'WHATSAPP_META_WELCOME_QR_TEMPLATE')
            : $this->metaTemplate('welcome_template', 'WHATSAPP_META_WELCOME_TEMPLATE');
    }

    /**
     * WhatsApp downloads the image itself. With a local address the panel accepts the message
     * but it never arrives, so this is reported here instead.
     */
    private function checkImageUrl(?string $url): void
    {
        $host = (string) parse_url((string) $url, PHP_URL_HOST);

        if ($host === '' || $host === 'localhost' || str_starts_with($host, '127.')) {
            throw new WhatsAppException('WhatsApp cannot open the QR image link (' . ($url ?: 'empty') . '). APP_URL must be the live address of this server.');
        }
    }

    /**
     * A plain text message (log and http drivers).
     * With the meta driver plain text only reaches people who messaged you in the last 24 hours.
     *
     * @throws WhatsAppException
     */
    public function send(string $mobile, string $message, ?string $driver = null): void
    {
        $driver = $driver ?: config('whatsapp.driver');
        $phone = $this->formatPhone($mobile);

        if ($driver === 'log') {
            Log::info("WhatsApp message to {$phone}:\n{$message}");

            return;
        }

        if ($driver === 'meta') {
            $this->metaRequest([
                'messaging_product' => 'whatsapp',
                'to' => $phone,
                'type' => 'text',
                'text' => ['body' => $message],
            ], $phone);

            return;
        }

        if ($driver !== 'http') {
            throw new WhatsAppException('WhatsApp messages are turned off.');
        }

        $this->sendThroughPanel($phone, $message);
    }

    /**
     * @throws WhatsAppException
     */
    public function sendMetaTemplate(string $mobile, string $template, array $components = [], ?string $language = null): void
    {
        $phone = $this->formatPhone($mobile);

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'type' => 'template',
            'template' => array_filter([
                'name' => $template,
                'language' => ['code' => $language ?: config('whatsapp.meta.language', 'en')],
                'components' => $components ?: null,
            ]),
        ];

        $this->metaRequest($payload, $phone);
    }

    /**
     * Sends the thank-you template through Mart2Meta.
     * WHATSAPP_M2M_WELCOME_ENDPOINT=message uses the same endpoint as login codes
     * (field_1, field_2...), which works for templates the other endpoint reports as
     * "Invalid Template Id".
     *
     * @return array The panel's answer
     * @throws WhatsAppException
     */
    public function mart2metaWelcome(string $phone, string $template, string $language, array $values): array
    {
        if (config('whatsapp.mart2meta.welcome_endpoint') === 'message') {
            $fields = [];
            foreach (array_values($values) as $index => $value) {
                $fields['field_' . ($index + 1)] = trim(preg_replace('/\s+/', ' ', (string) $value)) ?: '-';
            }

            return $this->mart2metaRequest('send-template-message', [
                'phone_number' => $phone,
                'template_name' => $template,
                'template_language' => $language,
            ] + $fields);
        }

        return $this->mart2metaRequest('send-template', [
            'phone_number' => $phone,
            'template_name' => $template,
            'template_language' => $language,
            'template_media_type' => 'simple',
            'parameters' => $this->mart2metaParameters($values),
            'dynamic_url_1' => '',
            'dynamic_url_2' => '',
            'dynamic_url_3' => '',
        ]);
    }

    /**
     * Mart2Meta wants the values as one text: "{Rahul Shah},{TRIDENT 2.0},{TRI-0001}".
     * Commas and curly brackets inside a value would split it wrongly, so they are replaced.
     */
    public function mart2metaParameters(array $values): string
    {
        return implode(',', array_map(function ($value) {
            $value = str_replace(['{', '}'], '', (string) $value);
            $value = preg_replace('/\s*,\s*/', ' · ', $value);
            $value = trim(preg_replace('/\s+/', ' ', $value)) ?: '-';

            return '{' . $value . '}';
        }, array_values($values)));
    }

    /**
     * Template name and language from .env.
     * "registration_confirmation:en_GB" -> ["registration_confirmation", "en_GB"]
     * "trident_login_code"              -> ["trident_login_code", WHATSAPP_M2M_LANGUAGE]
     *
     * @return array{0: string, 1: string}
     */
    /**
     * Template name and language for the Meta format (Meta, Pinbot and similar panels).
     * "trident_registration_confirmed:en_US" -> ["trident_registration_confirmed", "en_US"]
     * "trident_login_code"                   -> ["trident_login_code", WHATSAPP_META_LANGUAGE]
     *
     * @return array{0: string, 1: string}
     */
    public function metaTemplate(string $key, string $envName): array
    {
        $value = trim((string) config("whatsapp.meta.{$key}"));

        if ($value === '') {
            throw new WhatsAppException("{$envName} is missing in .env.");
        }

        [$name, $language] = array_pad(explode(':', $value, 2), 2, null);
        $language = trim((string) $language) ?: (config('whatsapp.meta.language') ?: 'en');

        return [trim($name), $language];
    }

    public function mart2metaTemplate(string $key, string $envName): array
    {
        $value = trim((string) config("whatsapp.mart2meta.{$key}"));

        if ($value === '') {
            throw new WhatsAppException("{$envName} is missing in .env.");
        }

        [$name, $language] = array_pad(explode(':', $value, 2), 2, null);
        $language = trim((string) $language) ?: (config('whatsapp.mart2meta.language') ?: 'en');

        return [trim($name), $language];
    }

    /**
     * @return array The panel's answer, for the test command
     * @throws WhatsAppException
     */
    public function mart2metaRequest(string $endpoint, array $body): array
    {
        $config = config('whatsapp.mart2meta');

        foreach (['uid' => 'WHATSAPP_M2M_UID', 'token' => 'WHATSAPP_M2M_TOKEN', 'phone_number_id' => 'WHATSAPP_M2M_PHONE_NUMBER_ID'] as $key => $envName) {
            if (empty($config[$key])) {
                throw new WhatsAppException("{$envName} is missing in .env.");
            }
        }

        $url = "{$config['base_url']}/{$config['uid']}/contact/{$endpoint}";

        $body = array_merge([
            'from_phone_number_id' => (string) $config['phone_number_id'],
            'template_language' => $config['language'] ?: 'en',
        ], $body);

        try {
            $response = Http::timeout(config('whatsapp.timeout', 15))
                ->withToken($config['token'])
                ->acceptJson()
                ->asJson()
                ->post($url, $body);
        } catch (Throwable $e) {
            throw new WhatsAppException('Could not reach Mart2Meta: ' . $e->getMessage(), 0, $e);
        }

        $json = $response->json();
        $json = is_array($json) ? $json : ['body' => mb_substr($response->body(), 0, 500)];

        // The panel can answer 200 with an error inside, so the answer is checked too.
        // Errors from Meta come back as {"error": {"message": ..., "error_data": {"details": ...}}}
        $result = strtolower((string) ($json['result'] ?? $json['status'] ?? ''));
        $saysFailed = in_array($result, ['failed', 'error', 'false', '0'], true)
            || (array_key_exists('success', $json) && $json['success'] === false)
            || ! empty($json['error']);

        // A message that really went out comes back with a WhatsApp message id ("wamid...").
        // Anything else, for example "Invalid Template Id please sync Template", is a failure.
        $hasMessageId = ! empty(data_get($json, 'messages.0.id')) || str_contains(json_encode($json) ?: '', 'wamid.');

        if (! $hasMessageId) {
            $saysFailed = true;

            // Some errors arrive as printed PHP text: "[message] => Invalid Template Id ..."
            if (empty($json['message']) && preg_match('/\[message\]\s*=>\s*([^\n]+)/', (string) ($json['body'] ?? $response->body()), $found)) {
                $json['message'] = trim($found[1]);
            }
        }

        if ($response->failed() || $saysFailed) {
            $this->logFailure($body['phone_number'] ?? '', $response);

            $reason = data_get($json, 'error.error_data.details')
                ?? data_get($json, 'error.message')
                ?? $json['message']
                ?? $json['error']
                ?? ('HTTP ' . $response->status());

            throw new WhatsAppException('Mart2Meta did not send the message: ' . (is_string($reason) ? $reason : json_encode($reason)));
        }

        return $json;
    }

    private function metaRequest(array $payload, string $phone): void
    {
        $token = trim((string) config('whatsapp.meta.token'));
        $phoneNumberId = trim((string) config('whatsapp.meta.phone_number_id'));

        $urlTemplate = (string) config('whatsapp.meta.url');

        if (! $token || (str_contains($urlTemplate, '{phone_number_id}') && ! $phoneNumberId)) {
            throw new WhatsAppException('WHATSAPP_META_TOKEN or WHATSAPP_META_PHONE_NUMBER_ID is missing in .env.');
        }

        $url = str_replace(
            ['{version}', '{phone_number_id}'],
            [config('whatsapp.meta.version', 'v22.0'), (string) $phoneNumberId],
            $urlTemplate
        );

        $authHeader = config('whatsapp.meta.auth_header');

        try {
            $request = Http::timeout(config('whatsapp.timeout', 15));
            $request = $authHeader ? $request->withHeaders([$authHeader => $token]) : $request->withToken($token);

            $request = $request->acceptJson()->asJson();

            // Pinbot answers "IP address is not allowed" now and then, even for an allowed IP.
            // Such a request is refused before anything is sent, so trying again cannot send it twice.
            // No other error is tried again.
            for ($try = 1; ; $try++) {
                $response = $request->post($url, $payload);

                if ($try >= self::IP_BLOCK_TRIES || ! $this->isIpBlock($response)) {
                    break;
                }

                Sleep::for(self::IP_BLOCK_WAIT_MS)->milliseconds();
            }
        } catch (Throwable $e) {
            throw new WhatsAppException('Could not reach WhatsApp: ' . $e->getMessage(), 0, $e);
        }

        // Panels such as Pinbot can answer 200 with an error inside, and send their own errors as
        // {"code": 403, "status": "failed", "message": "..."} instead of Meta's {"error": {...}}
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $status = $json['status'] ?? null;
        $saysFailed = ! empty($json['error'])
            || $status === false
            || (is_string($status) && in_array(strtolower($status), ['failed', 'error'], true));

        if ($response->failed() || $saysFailed) {
            $this->logFailure($phone, $response);

            $error = data_get($json, 'error.error_data.details')
                ?: data_get($json, 'error.message')
                ?: ($json['message'] ?? null)
                ?: ($json['error'] ?? null)
                ?: 'HTTP ' . $response->status();
            $error = is_string($error) ? $error : json_encode($error);

            if (stripos($error, 'IP address is not allowed') !== false) {
                $error .= '. Add the public IP of this server to the allowed IPs in the WhatsApp panel.';
            }

            throw new WhatsAppException('WhatsApp did not accept the message: ' . $error);
        }

        // An accepted message has an id. Without one the answer is kept in the log for checking.
        if (! data_get($json, 'messages.0.id')) {
            Log::warning('WhatsApp panel accepted the request but gave no message id', [
                'phone' => $phone,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 800),
            ]);
        }
    }

    private function isIpBlock(Response $response): bool
    {
        return $response->status() === 403 && stripos($response->body(), 'IP address is not allowed') !== false;
    }

    private function sendThroughPanel(string $phone, string $message): void
    {
        $url = config('whatsapp.api_url');

        if (! $url) {
            throw new WhatsAppException('WHATSAPP_API_URL is missing in .env.');
        }

        $params = json_decode((string) config('whatsapp.params'), true);

        if (! is_array($params)) {
            throw new WhatsAppException('WHATSAPP_PARAMS in .env is not valid JSON.');
        }

        // Fill {phone} and {message} in every value
        array_walk_recursive($params, function (&$value) use ($phone, $message) {
            if (is_string($value)) {
                $value = str_replace(['{phone}', '{message}'], [$phone, $message], $value);
            }
        });

        try {
            $request = Http::timeout(config('whatsapp.timeout', 15))->acceptJson();

            if ($token = config('whatsapp.token')) {
                $request = $request->withToken($token);
            }

            $method = config('whatsapp.method', 'POST');
            $body = config('whatsapp.body', 'json');

            if ($method === 'GET' || $body === 'query') {
                $response = $method === 'GET'
                    ? $request->get($url, $params)
                    : $request->post($url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params));
            } elseif ($body === 'form') {
                $response = $request->asForm()->post($url, $params);
            } else {
                $response = $request->asJson()->post($url, $params);
            }
        } catch (Throwable $e) {
            throw new WhatsAppException('Could not reach the WhatsApp panel: ' . $e->getMessage(), 0, $e);
        }

        $successText = config('whatsapp.success_text');

        if ($response->failed() || ($successText && ! str_contains(strtolower($response->body()), strtolower($successText)))) {
            $this->logFailure($phone, $response);

            throw new WhatsAppException('The WhatsApp panel did not accept the message (HTTP ' . $response->status() . ').');
        }
    }

    private function logFailure(string $phone, Response $response): void
    {
        Log::warning('WhatsApp send failed', [
            'phone' => $phone,
            'status' => $response->status(),
            'body' => mb_substr($response->body(), 0, 800),
        ]);
    }
}