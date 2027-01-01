<?php

namespace Tests\Feature;

use App\Services\WhatsAppException;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class WhatsAppMetaDriverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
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
            'whatsapp.meta.welcome_qr_template' => null,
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

    public function test_no_image_is_sent_until_the_qr_template_is_set(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text', 'https://api.test/qr');

        Http::assertSent(fn ($request) => $request['template']['name'] === 'my_welcome'
            && array_column($request['template']['components'], 'type') === ['body']);
    }

    public function test_qr_image_is_sent_in_the_header(): void
    {
        config(['whatsapp.meta.welcome_qr_template' => 'my_welcome_qr:en']);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul', 'TRI-0001'], 'text', 'https://api.test/qr');

        Http::assertSent(fn ($request) => $request['template']['name'] === 'my_welcome_qr'
            && $request['template']['components'][0] === [
                'type' => 'header',
                'parameters' => [['type' => 'image', 'image' => ['link' => 'https://api.test/qr']]],
            ]
            && array_column($request['template']['components'][1]['parameters'], 'text') === ['Rahul', 'TRI-0001']);
    }

    public function test_a_local_qr_link_is_explained(): void
    {
        config(['whatsapp.meta.welcome_qr_template' => 'my_welcome_qr:en']);
        Http::fake();

        $this->expectException(WhatsAppException::class);
        $this->expectExceptionMessage('APP_URL must be the live address');

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text', 'http://127.0.0.1:8000/qr');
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

        try {
            app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text');
        } finally {
            Http::assertSentCount(8);
        }
    }

    public function test_a_passing_ip_block_is_tried_again(): void
    {
        $blocked = Http::response(['code' => 403, 'status' => 'failed', 'message' => 'Request IP address is not allowed for this user'], 403);
        Http::fake(['*' => Http::sequence([$blocked, $blocked, Http::response(['messages' => [['id' => 'wamid.1']]])])]);

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text');

        Http::assertSentCount(3);
    }

    public function test_other_errors_are_not_tried_again(): void
    {
        Http::fake(['*' => Http::response(['status' => 'failed', 'message' => 'Server error'], 500)]);

        try {
            app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text');
            $this->fail('An exception was expected.');
        } catch (WhatsAppException) {
            Http::assertSentCount(1);
        }
    }

    public function test_failure_inside_a_200_answer_is_not_counted_as_sent(): void
    {
        Http::fake(['*' => Http::response(['status' => 'failed', 'message' => 'Authentication Failed'])]);

        $this->expectException(WhatsAppException::class);
        $this->expectExceptionMessage('Authentication Failed');

        app(WhatsAppService::class)->sendWelcome('9876543210', ['Rahul'], 'text');
    }
}
