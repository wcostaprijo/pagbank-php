<?php

namespace PagBank\Http\Webhooks;

use PagBank\Exceptions\ValidationException;

class WebhookSignature
{
    public const HEADER_NAME = 'x-authenticity-token';

    /**
     * Gera o hash SHA-256 esperado pelo PagBank a partir do corpo bruto (raw body) e do token.
     */
    public static function generate(string $rawBody, string $token): string
    {
        return hash('sha256', $token . '-' . $rawBody);
    }

    /**
     * Verifica se a assinatura recebida no header x-authenticity-token corresponde ao raw body.
     *
     * IMPORTANTE: sempre informe o corpo bruto da requisição (ex: file_get_contents('php://input')),
     * nunca um array decodificado e re-encodado com json_encode(), pois diferenças de formatação
     * (espaços, quebras de linha ou escape de caracteres) invalidam o hash.
     */
    public static function verify(string $rawBody, ?string $signature, string $token): bool
    {
        if ($signature === null || trim($signature) === '' || $token === '') {
            return false;
        }

        $expected = self::generate($rawBody, $token);

        return hash_equals($expected, strtolower(trim($signature)));
    }

    /**
     * Valida a assinatura e lança ValidationException caso seja inválida ou ausente.
     *
     * @throws ValidationException
     */
    public static function assertValid(string $rawBody, ?string $signature, string $token): void
    {
        if (!self::verify($rawBody, $signature, $token)) {
            throw new ValidationException('Assinatura do webhook PagBank inválida.');
        }
    }

    /**
     * Extrai o valor do header x-authenticity-token a partir de um array de headers
     * (compatível com getallheaders(), PSR-7/Laravel headers e $_SERVER).
     */
    public static function extractFromHeaders(array $headers): ?string
    {
        foreach ($headers as $name => $value) {
            $normalized = strtolower((string) $name);
            if ($normalized === self::HEADER_NAME || $normalized === 'http_x_authenticity_token') {
                if (is_array($value)) {
                    $value = $value[0] ?? null;
                }

                return is_string($value) && trim($value) !== '' ? trim($value) : null;
            }
        }

        return null;
    }
}

