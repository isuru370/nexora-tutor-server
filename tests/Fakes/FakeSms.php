<?php

namespace Tests\Fakes;

use App\Services\Sms\SmsService;

/** Keeps sent SMS in memory instead of calling a provider */
class FakeSms extends SmsService
{
    /** @var array<int, array{to: array<int, string>, message: string, sender: string}> */
    public array $sent = [];

    /** Sender ID of the last withSender() (the copy keeps sending into this list) */
    protected ?string $sender = null;

    public bool $fail = false;

    public function __construct()
    {
        parent::__construct(['driver' => 'log']);
    }

    public function sendTo(array $numbers, string $message): array
    {
        if ($this->fail) {
            return ['success' => false, 'driver' => 'fake', 'http_status' => 500,
                'provider_status_code' => null, 'message_id' => null, 'error' => 'fake failure'];
        }

        $this->sent[] = ['to' => $numbers, 'message' => $message, 'sender' => $this->sender ?? $this->senderId()];
        $this->sender = null;

        return ['success' => true, 'driver' => 'fake', 'http_status' => 200,
            'provider_status_code' => null, 'message_id' => 'fake-'.count($this->sent), 'error' => null];
    }

    public function withSender(string $senderId): static
    {
        $this->sender = $senderId;

        return $this;
    }

    /** The 6-digit code in the last SMS */
    public function lastCode(): ?string
    {
        $last = end($this->sent);

        return $last && preg_match('/\b(\d{6})\b/', $last['message'], $m) ? $m[1] : null;
    }
}
