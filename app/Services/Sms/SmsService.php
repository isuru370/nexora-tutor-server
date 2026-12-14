<?php

namespace App\Services\Sms;

use App\Support\SmsText;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends SMS through the platform account (config/services.php 'sms').
 * Ported from nexora-education-system (ChatBiz / send.lk), plus a 'log'
 * driver for local development.
 *
 * Every method returns the same array:
 *   success, driver, http_status, provider_status_code, message_id, error
 */
class SmsService
{
    public const LOG = 'log';
    public const CHATBIZ = 'chatbiz';
    public const SENDLK = 'sendlk';

    public const DEFAULT_URLS = [
        self::CHATBIZ => 'https://smssender.chatbiz.net/v1',
        self::SENDLK => 'https://sms.send.lk/api/v3',
    ];

    protected string $driver;
    protected string $baseUrl;
    protected string $userId;
    protected string $apiKey;
    protected string $senderId;

    public function __construct(?array $settings = null)
    {
        $settings ??= (array) config('services.sms', []);

        $driver = strtolower((string) ($settings['driver'] ?? self::LOG));
        $this->driver = in_array($driver, [self::LOG, self::CHATBIZ, self::SENDLK], true) ? $driver : self::LOG;

        $this->baseUrl = rtrim((string) (($settings['base_url'] ?? null) ?: (self::DEFAULT_URLS[$this->driver] ?? '')), '/');
        $this->userId = (string) ($settings['user_id'] ?? '');
        $this->apiKey = (string) ($settings['api_key'] ?? '');
        $this->senderId = (string) ($settings['sender_id'] ?? '');
    }

    public function driver(): string
    {
        return $this->driver;
    }

    /** The same account, sent with the tutor's approved sender ID */
    public function withSender(string $senderId): static
    {
        $copy = clone $this;
        $copy->senderId = $senderId;

        return $copy;
    }

    public function senderId(): string
    {
        return $this->senderId;
    }

    public function send(string $recipient, string $message): array
    {
        return $this->sendTo([$recipient], $message);
    }

    /** @param  array<int, string>  $numbers  already 94XXXXXXXXX */
    public function sendTo(array $numbers, string $message): array
    {
        $numbers = array_values(array_filter($numbers));

        if ($numbers === []) {
            return $this->result(false, null, null, null, 'No contact numbers.');
        }

        // English (GSM) only: 160 characters per SMS
        $message = SmsText::english($message);

        if ($this->driver === self::LOG) {
            Log::info('[SMS] from '.$this->senderId.' to '.implode(',', $numbers).': '.$message);

            return $this->result(true, 200, null, 'log-'.uniqid());
        }

        try {
            return $this->driver === self::SENDLK
                ? $this->sendWithSendLk($numbers, $message)
                : $this->sendWithChatBiz($numbers, $message);
        } catch (Throwable $e) {
            Log::warning('SMS send failed', ['driver' => $this->driver, 'error' => $e->getMessage()]);

            return $this->result(false, null, null, null, $e->getMessage());
        }
    }

    /* ------------------------------------------------------------------ */

    protected function sendWithSendLk(array $numbers, string $message): array
    {
        // JSON body: send.lk refuses a form body
        $response = $this->sendLk()->asJson()->timeout(15)->post("{$this->baseUrl}/sms/send", [
            'recipient' => implode(',', $numbers),
            'sender_id' => $this->senderId,
            'type' => 'plain',
            'message' => $message,
        ]);

        $body = $response->json();

        if (! is_array($body)) {
            return $this->result(false, $response->status(), null, null,
                $response->status() === 401 ? 'Invalid send.lk API token.' : 'Invalid response from SMS provider.');
        }

        $success = $response->successful() && strtolower((string) ($body['status'] ?? '')) === 'success';
        $data = $body['data'] ?? null;
        $messageId = is_array($data) ? ($data['uid'] ?? $data['id'] ?? $data[0]['uid'] ?? null) : null;

        return $this->result($success, $response->status(), null, $messageId,
            $success ? null : (string) ($body['message'] ?? 'SMS sending failed.'));
    }

    protected function sendLk(): PendingRequest
    {
        return Http::withToken($this->apiKey)->acceptJson();
    }

    protected function sendWithChatBiz(array $numbers, string $message): array
    {
        $response = Http::asForm()
            ->timeout(15)
            ->post($this->baseUrl.(count($numbers) > 1 ? '/bulk' : '/send'), [
                'user_id' => $this->userId,
                'api_key' => $this->apiKey,
                'sender_id' => $this->senderId,
                'recipient_contact_no' => implode(',', $numbers),
                'message' => $message,
            ]);

        return $this->chatBizResult($response);
    }

    /** ChatBiz: {"status_code":204,"msg_id":...}; 204 = sent */
    protected function chatBizResult(Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            return $this->result(false, $response->status(), null, null, 'Invalid response from SMS provider.');
        }

        $code = isset($body['status_code']) ? (int) $body['status_code'] : null;
        $success = $code === 204;

        return $this->result($success, $response->status(), $code, $body['msg_id'] ?? null,
            $success ? null : $this->chatBizMessage($code, $body));
    }

    private function chatBizMessage(?int $code, array $body): string
    {
        return match ($code) {
            201 => 'Sender ID / API status is inactive.',
            202 => 'Invalid API key.',
            203 => 'Contact number is invalid or operator is not supported.',
            205 => 'Length of contact number is invalid.',
            207 => 'No contact numbers.',
            208 => 'Account balance is insufficient.',
            209 => 'Sending the message was unsuccessful.',
            210 => 'Client account is suspended.',
            211 => 'Sender ID is missing or not approved.',
            214 => 'API is under maintenance.',
            216 => 'Message contains a blocked word.',
            default => $body['error'] ?? 'Unknown SMS provider error.',
        };
    }

    private function result(bool $success, ?int $http, ?int $code, $messageId, ?string $error = null): array
    {
        return [
            'success' => $success,
            'driver' => $this->driver,
            'http_status' => $http,
            'provider_status_code' => $code,
            'message_id' => $messageId,
            'error' => $error,
        ];
    }
}
