<?php

namespace App\Modules\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/** Outside services HQ can connect. Each test makes one harmless, read-only call. */
enum Provider: string
{
    case Email = 'email';
    case WhatsApp = 'whatsapp';
    case Paystack = 'paystack';
    case Claude = 'claude';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email', self::WhatsApp => 'WhatsApp Business', self::Paystack => 'Paystack', self::Claude => 'Claude',
        };
    }

    public function purpose(): string
    {
        return match ($this) {
            self::Email => 'Sends invitations, reports, invoices and campaigns from your own address.',
            self::WhatsApp => 'Sends permitted alerts and messages from your business number.',
            self::Paystack => 'Takes card and instant EFT payments in rand.',
            self::Claude => 'Powers the assistants, drafts and workflow suggestions.',
        };
    }

    public function without(): string
    {
        return match ($this) {
            self::Email => 'People will not receive invitations or reports.',
            self::WhatsApp => 'Messages go by email instead.',
            self::Paystack => 'Clients pay by bank transfer.',
            self::Claude => 'Everything still works. Assistants stay hidden.',
        };
    }

    /** @return list<array{name: string, label: string, help: string, secret: bool, placeholder: string, optional?: bool}> */
    public function fields(): array
    {
        $f = fn (string $name, string $label, string $help, bool $secret = false, string $placeholder = ''): array => compact('name', 'label', 'help', 'secret', 'placeholder');

        return match ($this) {
            self::Email => [
                $f('host', 'Mail server', 'Your email provider calls this the SMTP host.', placeholder: 'smtp.example.com'),
                $f('port', 'Port', 'Usually 587.', placeholder: '587'),
                $f('username', 'Username', 'Often the full email address.'),
                $f('password', 'Password', 'Use an app password if your provider offers one.', true),
                $f('from', 'Send from', 'The address people will see.', placeholder: 'hello@example.com'),
            ],
            self::WhatsApp => [
                $f('phone_number_id', 'Phone number ID', 'In Meta Business, under WhatsApp, API setup.'),
                $f('token', 'Permanent access token', 'From a system user in Meta Business settings.', true),
                [...$f('account_id', 'Business account ID', 'In Meta Business, next to the phone number ID. Needed to read your approved templates.'), 'optional' => true],
                [...$f('app_secret', 'App secret', 'In your Meta app, under Settings, Basic. Needed for replies and delivery.', true), 'optional' => true],
                [...$f('verify_token', 'Webhook verify token', 'Make up a long word and use the same one in Meta. The address there is /webhooks/whatsapp on your website.', true), 'optional' => true],
            ],
            self::Paystack => [$f('secret_key', 'Secret key', 'In Paystack, under Settings, API keys.', true, 'sk_test_…'), [...$f('webhook_secret', 'Webhook signing secret', 'In Paystack, under Settings, Webhooks. Leave empty if Paystack has not given you one yet.', true, 'whsec_…'), 'optional' => true]],
            self::Claude => [$f('api_key', 'API key', 'In the Claude Console, under API keys.', true)],
        };
    }

    /**
     * @param  array<string, string>  $c
     * @return array{ok: bool, message: string}
     */
    public function test(array $c): array
    {
        try {
            return match ($this) {
                self::Email => $this->testEmail($c),
                self::WhatsApp => $this->answer(Http::timeout(10)->withToken($c['token'])->get('https://graph.facebook.com/v23.0/'.rawurlencode($c['phone_number_id']), ['fields' => 'display_phone_number'])->status()),
                self::Paystack => $this->answer(Http::timeout(10)->withToken($c['secret_key'])->get('https://api.paystack.co/balance')->status()),
                self::Claude => $this->answer(Http::timeout(10)->withHeaders(['x-api-key' => $c['api_key'], 'anthropic-version' => '2023-06-01'])->get('https://api.anthropic.com/v1/models')->status()),
            };
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => "{$this->label()} did not answer. Check your internet connection, then try again."];
        }
    }

    /** @return array{ok: bool, message: string} */
    private function answer(int $status): array
    {
        return match (true) {
            $status >= 200 && $status < 300 => ['ok' => true, 'message' => 'Connected and working.'],
            in_array($status, [400, 401, 403, 404], true) => ['ok' => false, 'message' => "{$this->label()} did not accept these details. Copy them again and make sure nothing is missing."],
            $status === 429 => ['ok' => false, 'message' => "{$this->label()} is busy. Wait a minute, then test again."],
            default => ['ok' => false, 'message' => "{$this->label()} has a problem on its side. Try again later."],
        };
    }

    /**
     * @param  array<string, string>  $c
     * @return array{ok: bool, message: string}
     */
    private function testEmail(array $c): array
    {
        if (! self::publicHost($c['host'])) {
            return ['ok' => false, 'message' => 'That mail server address is not a public address. Check it with your email provider.'];
        }
        try {
            $transport = new EsmtpTransport($c['host'], (int) $c['port'], (int) $c['port'] === 465);
            $transport->setUsername($c['username'])->setPassword($c['password']);
            $transport->start();
            $transport->stop();

            return ['ok' => true, 'message' => 'Connected and working.'];
        } catch (TransportExceptionInterface) {
            return ['ok' => false, 'message' => 'The mail server did not accept these details. Check the server, port, username and password.'];
        }
    }

    /** Stops the test from being used to probe private networks. */
    private static function publicHost(string $host): bool
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return $ips !== [];
    }
}
