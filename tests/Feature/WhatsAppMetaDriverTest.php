<?php

namespace Tests\Feature;

use App\Services\WhatsAppException;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppMetaDriverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'whatsapp.driver' => 'meta',
            'whatsapp.otp_driver' => null,
            'whatsapp.welcome_driver' => null,
            'whatsapp.meta.url' => 'https://panel.test/v3/{phone_number_id}/messages',
            'whatsapp.meta.phone_number_id' => '111',
            'whatsapp.meta.token' => 'test-key',
            'whatsapp.meta.auth_header' => 'apikey',
            'whatsapp.meta.otp_template' => 'my_otp:en',
            'whatsapp.meta.otp_button' => true,
            'whatsapp.meta.welcome_template' => 'my_welcome:en_US',
        ]);
    }

    public function test_welcome_template_is_sent_in_the_panel_format(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul', 'TRI-0001'], 'text');

        Http::assertSent(fn ($request) => $request->url() === 'https://panel.test/v3/111/messages'
            && $request->hasHeader('apikey', 'test-key')
            && $request['to'] === '919876543210'
            && $request['template']['name'] === 'my_welcome'
            && $request['template']['language']['code'] === 'en_US'
            && array_column($request['template']['components'][0]['parameters'], 'text') === ['Rahul', 'TRI-0001']);
    }

    public function test_login_code_is_sent_in_the_body_and_the_button(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        app(WhatsAppService::class)->sendLoginCode('9876543210', '123456', 'text');

        Http::assertSent(fn ($request) => $request['template']['name'] === 'my_otp'
            && $request['template']['components'][0]['parameters'][0]['text'] === '123456'
            && $request['template']['components'][1]['parameters'][0]['text'] === '123456');
    }

    public function test_blocked_ip_is_explained(): void
    {
        Http::fake(['*' => Http::response(['code' => 403, 'status' => 'failed', 'message' => 'Request IP address is not allowed for this user'], 403)]);

        $this->expectException(WhatsAppException::class);
        $this->expectExceptionMessage('Add the public IP of this server');

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text');
    }

    public function test_failure_inside_a_200_answer_is_not_counted_as_sent(): void
    {
        Http::fake(['*' => Http::response(['status' => 'failed', 'message' => 'Authentication Failed'])]);

        $this->expectException(WhatsAppException::class);
        $this->expectExceptionMessage('Authentication Failed');

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text');
    }
}
