<?php

namespace Smartling\Tests\Smartling\Helpers;

use PHPUnit\Framework\TestCase;
use Smartling\Helpers\AdminPostSecurityChecker;
use Smartling\Helpers\NonceVerifier;
use Smartling\Helpers\WordpressFunctionProxyHelper;

class AdminPostSecurityCheckerTest extends TestCase
{
    private array $storedRequest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storedRequest = $_REQUEST;
        $_REQUEST = [];
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_REQUEST = $this->storedRequest;
    }

    /**
     * @dataProvider requestProvider
     */
    public function testEnforce(array $request, bool $hasCapability, bool $expected): void
    {
        $_REQUEST = $request;
        $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
        $wpProxy->method('wp_verify_nonce')->willReturnCallback(
            static fn($nonce, $action) => $nonce === 'valid' && $action === 'my-action' ? 1 : false
        );
        $wpProxy->method('current_user_can')->with('my_capability')->willReturn($hasCapability);
        $wpProxy->expects($expected ? $this->never() : $this->once())
            ->method('wp_die')
            ->with($this->anything(), $this->anything(), ['response' => 403]);

        $this->assertSame($expected, (new AdminPostSecurityChecker(new NonceVerifier($wpProxy), $wpProxy))
            ->enforce('my-action', 'my_capability'));
    }

    public function requestProvider(): array
    {
        return [
            'no nonce' => [[], true, false],
            'invalid nonce' => [['_wpnonce' => 'invalid'], true, false],
            'array nonce' => [['_wpnonce' => ['valid']], true, false],
            'no capability' => [['_wpnonce' => 'valid'], false, false],
            'authorized' => [['_wpnonce' => 'valid'], true, true],
        ];
    }

    public function testEnforceReadsCustomNonceField(): void
    {
        $_REQUEST = ['custom' => 'valid'];
        $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
        $wpProxy->method('wp_verify_nonce')->with('valid', 'my-action')->willReturn(1);
        $wpProxy->method('current_user_can')->willReturn(true);

        $this->assertTrue((new AdminPostSecurityChecker(new NonceVerifier($wpProxy), $wpProxy))
            ->enforce('my-action', 'my_capability', 'custom'));
    }
}
