<?php

namespace PagBank\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PagBank\Exceptions\ValidationException;
use PagBank\Http\Webhooks\WebhookSignature;

class WebhookSignatureTest extends TestCase
{
    public function testGenerateProducesExpectedSha256Hash()
    {
        $token = 'meu-token-pagbank';
        $rawBody = '{"id":"ORDE_123","reference_id":"REF-1"}';

        $expected = hash('sha256', $token . '-' . $rawBody);

        $this->assertSame($expected, WebhookSignature::generate($rawBody, $token));
    }

    public function testVerifyReturnsTrueForValidSignature()
    {
        $token = 'meu-token-pagbank';
        $rawBody = '{"id":"ORDE_123","charges":[{"status":"PAID"}]}';
        $signature = hash('sha256', $token . '-' . $rawBody);

        $this->assertTrue(WebhookSignature::verify($rawBody, $signature, $token));
    }

    public function testVerifyAcceptsUppercaseAndTrimmedSignature()
    {
        $token = 'meu-token-pagbank';
        $rawBody = '{"id":"ORDE_123"}';
        $signature = '  ' . strtoupper(hash('sha256', $token . '-' . $rawBody)) . " \n";

        $this->assertTrue(WebhookSignature::verify($rawBody, $signature, $token));
    }

    public function testVerifyReturnsFalseForInvalidSignature()
    {
        $token = 'meu-token-pagbank';
        $rawBody = '{"id":"ORDE_123"}';

        $this->assertFalse(WebhookSignature::verify($rawBody, 'assinatura-invalida', $token));
    }

    public function testVerifyReturnsFalseWhenSignatureOrTokenIsEmptyOrNull()
    {
        $rawBody = '{"id":"ORDE_123"}';

        $this->assertFalse(WebhookSignature::verify($rawBody, null, 'meu-token'));
        $this->assertFalse(WebhookSignature::verify($rawBody, '', 'meu-token'));
        $this->assertFalse(WebhookSignature::verify($rawBody, '   ', 'meu-token'));
        $this->assertFalse(WebhookSignature::verify($rawBody, hash('sha256', '-' . $rawBody), ''));
    }

    public function testVerifyFailsWhenRawBodyFormattingChangesAfterReEncode()
    {
        $token = 'meu-token-pagbank';
        $rawBody = "{\n  \"id\": \"ORDE_123\",\n  \"url\": \"https://exemplo.com/webhook\"\n}";
        $signature = WebhookSignature::generate($rawBody, $token);

        $reEncoded = json_encode(json_decode($rawBody, true));

        $this->assertTrue(WebhookSignature::verify($rawBody, $signature, $token));
        $this->assertFalse(WebhookSignature::verify($reEncoded, $signature, $token));
    }

    public function testAssertValidPassesForValidSignature()
    {
        $token = 'meu-token-pagbank';
        $rawBody = '{"id":"ORDE_123"}';
        $signature = WebhookSignature::generate($rawBody, $token);

        WebhookSignature::assertValid($rawBody, $signature, $token);
        $this->assertTrue(true);
    }

    public function testAssertValidThrowsValidationExceptionOnInvalidSignature()
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Assinatura do webhook PagBank inválida.');

        WebhookSignature::assertValid('{"id":"ORDE_123"}', 'invalid-hash', 'meu-token-pagbank');
    }

    public function testExtractFromHeadersSupportsStandardServerAndPsr7Formats()
    {
        $hash = 'abcdef1234567890';

        $this->assertSame($hash, WebhookSignature::extractFromHeaders(['x-authenticity-token' => $hash]));
        $this->assertSame($hash, WebhookSignature::extractFromHeaders(['X-Authenticity-Token' => " {$hash} "]));
        $this->assertSame($hash, WebhookSignature::extractFromHeaders(['HTTP_X_AUTHENTICITY_TOKEN' => $hash]));
        $this->assertSame($hash, WebhookSignature::extractFromHeaders(['x-authenticity-token' => [$hash]]));
        $this->assertNull(WebhookSignature::extractFromHeaders(['Content-Type' => 'application/json']));
        $this->assertNull(WebhookSignature::extractFromHeaders(['x-authenticity-token' => '   ']));
    }
}

