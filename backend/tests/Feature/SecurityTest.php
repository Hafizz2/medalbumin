<?php

namespace Tests\Feature;

use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_and_api_send_security_headers(): void
    {
        foreach (['/privacy', '/api/v1/config'] as $url) {
            $res = $this->get($url);
            $res->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("frame-ancestors 'self'", (string) $res->headers->get('Content-Security-Policy'));
            $this->assertFalse($res->headers->has('X-Powered-By'));
        }
    }

    public function test_note_html_loses_scripts_and_event_handlers(): void
    {
        $clean = HtmlSanitizer::clean('<p onclick="steal()">Heart <b>failure</b></p><script>alert(1)</script><a href="javascript:alert(1)">x</a>');

        $this->assertStringContainsString('<b>failure</b>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_proxies_are_not_trusted_unless_configured(): void
    {
        $this->assertNull(config('medalbumin.trusted_proxies'));
        $res = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'])->get('/privacy');
        $res->assertOk();
        $this->assertSame('10.0.0.9', request()->ip());
    }
}
