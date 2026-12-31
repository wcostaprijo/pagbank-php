<?php

namespace PagBank\Tests\Feature;

use PHPUnit\Framework\TestCase;
use PagBank\PagBank;
use PagBank\Domain\Address;
use PagBank\Domain\Client;
use PagBank\Domain\Payment;
use PagBank\Domain\Payment\CreditCard;
use PagBank\Domain\Payment\Holder;
use PagBank\Domain\Payment\Pix;
use PagBank\Domain\Payment\Title;
use PagBank\Domain\Shipping;
use PagBank\Http\Responses\CreatePaymentResponse;
use PagBank\Http\Responses\GetPaymentResponse;
use PagBank\Http\Responses\CancelPaymentResponse;
use PagBank\Http\Webhooks\WebhookSignature;
use PagBank\Exceptions\PagBankException;
use PagBank\Exceptions\ValidationException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;

class FeatureTest extends TestCase
{
    private PagBank $pagBank;
    private MockHandler $mockHandler;

    protected function setUp(): void
    {
        $this->pagBank = new PagBank('my-pagbank-token', true);
        
        $this->mockHandler = new MockHandler();
        $handlerStack = HandlerStack::create($this->mockHandler);
        $client = new GuzzleClient(['handler' => $handlerStack]);

        $this->pagBank->getClient()->setHttpClient($client);
    }

    public function testCreatePaymentPixSuccess()
    {
        $responsePayload = [
            'id' => 'ORD-123456',
            'reference_id' => 'REF-999',
            'created_at' => '2026-08-20T11:00:00Z',
            'customer' => [
                'tax_id' => '12345678909',
                'name' => 'John Doe',
                'email' => 'john@example.com',
            ],
            'charges' => [
                [
                    'id' => 'CHG-8888',
                    'status' => 'WAITING',
                ]
            ],
            'qr_codes' => [
                [
                    'expiration_date' => '2026-08-21T11:00:00Z',
                    'amount' => ['value' => 15000],
                    'text' => 'some_qrcode_text',
                    'links' => [
                        ['rel' => 'QRCODE.PNG', 'href' => 'https://link.to/qrcode.png']
                    ]
                ]
            ]
        ];

        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));

        $client = new Client('12345678909', 'John Doe', 'john@example.com');
        $pix = new Pix('2026-08-21T11:00:00Z', 150.00);
        $payment = new Payment(pix: $pix);

        $response = $this->pagBank->createPayment('REF-999', $client, $payment);

        $this->assertInstanceOf(CreatePaymentResponse::class, $response);
        $this->assertEquals('ORD-123456', $response->orderId());
        $this->assertEquals('REF-999', $response->reference());
        $this->assertEquals('WAITING', $response->status());
        $this->assertNotNull($response->payment()->pix);
        $this->assertEquals(150.00, $response->payment()->pix->amount);
        $this->assertEquals('some_qrcode_text', $response->payment()->pix->qrcode);
        $this->assertEquals('https://link.to/qrcode.png', $response->payment()->pix->qrcode_image);
    }

    public function testCreatePaymentCreditCardSuccess()
    {
        $responsePayload = [
            'id' => 'ORD-CARD-123',
            'reference_id' => 'REF-CARD',
            'created_at' => '2026-08-20T11:00:00Z',
            'customer' => [
                'tax_id' => '12345678909',
                'name' => 'Jane Doe',
                'email' => 'jane@example.com',
            ],
            'charges' => [
                [
                    'id' => 'CHG-CARD-1',
                    'status' => 'PAID',
                    'amount' => [
                        'value' => 20000,
                        'currency' => 'BRL',
                        'summary' => ['paid' => 20000, 'refunded' => 0],
                    ],
                    'payment_response' => [
                        'reference' => 'REF-AUTH',
                        'raw_data' => [
                            'authorization_code' => 'AUTH123',
                            'nsu' => 'NSU456',
                        ]
                    ],
                    'payment_method' => [
                        'type' => 'CREDIT_CARD',
                        'installments' => 2,
                        'soft_descriptor' => 'MINHALOJA',
                        'card' => [
                            'brand' => 'VISA',
                            'first_digits' => '411111',
                            'last_digits' => '1111',
                            'exp_month' => '12',
                            'exp_year' => '2028',
                            'holder' => [
                                'name' => 'Jane Doe',
                                'tax_id' => '12345678909',
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));

        $client = new Client('12345678909', 'Jane Doe', 'jane@example.com');
        $holder = new Holder('Jane Doe', '12345678909');
        $card = new CreditCard(
            amount: 200.00,
            description: 'Assinatura',
            soft_descriptor: 'MINHALOJA',
            holder: $holder,
            card_token: 'ENCRYPTED_CARD_TOKEN',
            installments: 2
        );
        $payment = new Payment(credit_card: $card);

        $response = $this->pagBank->createPayment('REF-CARD', $client, $payment);

        $this->assertInstanceOf(CreatePaymentResponse::class, $response);
        $this->assertEquals('ORD-CARD-123', $response->orderId());
        $this->assertEquals('PAID', $response->status());
        $this->assertNotNull($response->payment()->credit_card);
        $this->assertEquals(200.00, $response->payment()->credit_card->amount);
        $this->assertEquals('VISA', $response->payment()->credit_card->brand);
        $this->assertEquals('411111***1111', $response->payment()->credit_card->card_number);
        $this->assertEquals(2, $response->payment()->credit_card->installments);
    }

    public function testCreatePaymentBoletoSuccess()
    {
        $responsePayload = [
            'id' => 'ORD-BOL-123',
            'reference_id' => 'REF-BOL',
            'created_at' => '2026-08-20T11:00:00Z',
            'customer' => [
                'tax_id' => '12345678909',
                'name' => 'Carlos Silva',
                'email' => 'carlos@example.com',
            ],
            'charges' => [
                [
                    'id' => 'CHG-BOL-1',
                    'status' => 'WAITING',
                    'amount' => [
                        'value' => 8500,
                        'currency' => 'BRL',
                    ],
                    'payment_method' => [
                        'type' => 'BOLETO',
                        'boleto' => [
                            'due_date' => '2026-08-25',
                            'formatted_barcode' => '03399.12345 67890.123456 78901.234567 1 890000008500',
                            'holder' => [
                                'name' => 'Carlos Silva',
                                'tax_id' => '12345678909',
                                'address' => [
                                    'street' => 'Rua Exemplo',
                                    'number' => '100',
                                    'locality' => 'Centro',
                                    'city' => 'São Paulo',
                                    'region_code' => 'SP',
                                    'postal_code' => '01001000',
                                ]
                            ]
                        ]
                    ],
                    'links' => [
                        [
                            'rel' => 'PAY',
                            'media' => 'application/pdf',
                            'href' => 'https://link.to/boleto.pdf'
                        ]
                    ]
                ]
            ]
        ];

        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));

        $client = new Client('12345678909', 'Carlos Silva', 'carlos@example.com');
        $address = new Address(
            street: 'Rua Exemplo',
            locality: 'Centro',
            city: 'São Paulo',
            state_code: 'SP',
            postal_code: '01001-000',
            number: '100'
        );
        $holder = new Holder('Carlos Silva', '12345678909', 'carlos@example.com', $address);
        $title = new Title(
            description: 'Mensalidade',
            amount: 85.00,
            due_date: '2026-08-25',
            holder: $holder,
            instruction_line_1: 'Não receber após vencimento'
        );
        $payment = new Payment(title: $title);

        $response = $this->pagBank->createPayment('REF-BOL', $client, $payment);

        $this->assertInstanceOf(CreatePaymentResponse::class, $response);
        $this->assertEquals('ORD-BOL-123', $response->orderId());
        $this->assertNotNull($response->payment()->title);
        $this->assertEquals(85.00, $response->payment()->title->amount);
        $this->assertEquals('https://link.to/boleto.pdf', $response->payment()->title->url);
        $this->assertEquals('03399.12345 67890.123456 78901.234567 1 890000008500', $response->payment()->title->bar_code);
    }

    public function testGetPaymentSuccess()
    {
        $responsePayload = [
            'id' => 'ORD-123456',
            'reference_id' => 'REF-999',
            'created_at' => '2026-08-20T11:00:00Z',
            'customer' => [
                'tax_id' => '12345678909',
                'name' => 'John Doe',
                'email' => 'john@example.com',
            ],
            'charges' => [
                [
                    'id' => 'CHG-8888',
                    'status' => 'PAID',
                    'paid_at' => '2026-08-20T11:15:00Z',
                ]
            ],
            'qr_codes' => [
                [
                    'expiration_date' => '2026-08-21T11:00:00Z',
                    'amount' => ['value' => 15000],
                    'text' => 'some_qrcode_text',
                    'links' => [
                        ['rel' => 'QRCODE.PNG', 'href' => 'https://link.to/qrcode.png']
                    ]
                ]
            ]
        ];

        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));

        $response = $this->pagBank->getPayment('ORD-123456');

        $this->assertInstanceOf(GetPaymentResponse::class, $response);
        $this->assertEquals('ORD-123456', $response->orderId());
        $this->assertEquals('PAID', $response->status());
        $this->assertEquals(150.00, $response->payment()->pix->amount);
    }

    public function testCancelPaymentSuccess()
    {
        $responsePayload = [
            'id' => 'CHG-8888',
            'status' => 'CANCELED',
            'amount' => [
                'value' => 15000,
                'summary' => [
                    'paid' => 15000,
                    'refunded' => 15000,
                ]
            ]
        ];

        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));

        $response = $this->pagBank->cancelPayment('CHG-8888', 150.00);

        $this->assertInstanceOf(CancelPaymentResponse::class, $response);
        $this->assertTrue($response->canceled());
        $this->assertEquals('CHG-8888', $response->id());
        $this->assertTrue($response->fullRefunded());
        $this->assertEquals(150.00, $response->paid());
        $this->assertEquals(150.00, $response->refunded());
    }

    public function testRequestThrowsPagBankExceptionOnClientError()
    {
        $errorBody = json_encode([
            'error_messages' => [
                ['description' => 'Invalid document', 'code' => '40001']
            ]
        ]);
        
        $request = new Request('POST', 'orders');
        $response = new Response(400, [], $errorBody);
        
        $this->mockHandler->append(new ClientException('Bad Request', $request, $response));

        $client = new Client('12345678909', 'John Doe', 'john@example.com');
        $pix = new Pix('2026-08-21T11:00:00Z', 150.00);
        $payment = new Payment(pix: $pix);

        $this->expectException(PagBankException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Invalid document');

        $this->pagBank->createPayment('REF-999', $client, $payment);
    }

    public function testWebhookProcessing()
    {
        $webhookData = [
            'id' => 'ORD-123456',
            'reference_id' => 'REF-999',
            'created_at' => '2026-08-20T11:00:00Z',
            'charges' => [
                [
                    'id' => 'CHG-8888',
                    'status' => 'paid',
                    'paid_at' => '2026-08-20T11:15:00Z',
                    'amount' => [
                        'value' => 15000,
                        'summary' => [
                            'paid' => 15000,
                            'refunded' => 0
                        ]
                    ]
                ]
            ],
            'qr_codes' => [
                [
                    'text' => 'some_qrcode_text',
                    'expiration_date' => '2026-08-21T11:00:00Z',
                    'amount' => [
                        'value' => 15000
                    ]
                ]
            ]
        ];

        $webhook = $this->pagBank->webhook($webhookData);

        $this->assertEquals('ORD-123456', $webhook->orderId());
        $this->assertEquals('REF-999', $webhook->reference());
        $this->assertEquals('paid', $webhook->status());
        $this->assertTrue($webhook->paid());
        $this->assertFalse($webhook->canceled());
        
        $payment = $webhook->payment();
        $this->assertNotNull($payment);
        $this->assertEquals('paid', $payment->status);
        $this->assertEquals(150.00, $payment->paid);
        $this->assertEquals(150.00, $payment->pix->amount);
    }

    public function testCreateAndGetPaymentPreserveShippingComplement()
    {
        $responsePayload = [
            'id' => 'ORD-SHIP-123',
            'reference_id' => 'REF-SHIP',
            'created_at' => '2026-08-20T11:00:00Z',
            'customer' => [
                'tax_id' => '12345678909',
                'name' => 'John Doe',
                'email' => 'john@example.com',
            ],
            'shipping' => [
                'address' => [
                    'street' => 'Rua 01',
                    'number' => '01',
                    'complement' => 'Q01 L01',
                    'locality' => 'Centro',
                    'city' => 'São Paulo',
                    'region_code' => 'SP',
                    'postal_code' => '01310930',
                ],
            ],
            'qr_codes' => [
                [
                    'expiration_date' => '2026-08-21T11:00:00Z',
                    'amount' => ['value' => 1299],
                    'text' => 'qrcode_text',
                    'links' => [
                        ['rel' => 'QRCODE.PNG', 'href' => 'https://link.to/qrcode.png']
                    ],
                ],
            ],
        ];

        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));
        $this->mockHandler->append(new Response(200, [], json_encode($responsePayload)));

        $client = new Client('12345678909', 'John Doe', 'john@example.com');
        $shipping = new Shipping(
            new Address(
                street: 'Rua 01',
                locality: 'Centro',
                city: 'São Paulo',
                state_code: 'SP',
                postal_code: '01310930',
                number: '01',
                complement: 'Q01 L01'
            )
        );
        $payment = new Payment(pix: new Pix('2026-08-21 11:00:00', 12.99));

        $createResponse = $this->pagBank->createPayment('REF-SHIP', $client, $payment, shipping: $shipping);
        $this->assertEquals('Q01 L01', $createResponse->shipping()?->address?->complement);

        $getResponse = $this->pagBank->getPayment('ORD-SHIP-123');
        $this->assertEquals('Q01 L01', $getResponse->shipping()?->address?->complement);
    }

    public function testWebhookPixParsesQrCodeImageCreatedAtAndShippingComplement()
    {
        $webhookData = [
            'id' => 'ORD-WH-123',
            'reference_id' => 'REF-WH-123',
            'created_at' => '2026-12-30T11:22:16-03:00',
            'shipping' => [
                'address' => [
                    'street' => 'Rua 01',
                    'number' => '01',
                    'complement' => 'Q01 L01',
                    'locality' => 'Centro',
                    'city' => 'São Paulo',
                    'region_code' => 'SP',
                    'postal_code' => '01310930',
                ],
            ],
            'charges' => [
                [
                    'id' => 'CHG-WH-1',
                    'status' => 'PAID',
                    'paid_at' => '2026-12-30T11:25:00-03:00',
                    'amount' => [
                        'value' => 2590,
                        'summary' => ['paid' => 2590, 'refunded' => 0],
                    ],
                ],
            ],
            'qr_codes' => [
                [
                    'text' => 'pix_qrcode_payload',
                    'expiration_date' => '2026-12-31T11:22:16-03:00',
                    'amount' => ['value' => 2590],
                    'links' => [
                        ['rel' => 'QRCODE.PNG', 'href' => 'https://sandbox.api.pagseguro.com/qrcode/123/png'],
                    ],
                ],
            ],
        ];

        $webhook = $this->pagBank->webhook($webhookData);

        $this->assertEquals('2026-12-30 11:22:16', $webhook->createdAt());
        $this->assertEquals('Q01 L01', $webhook->shipping()?->address?->complement);
        $this->assertEquals(
            'https://sandbox.api.pagseguro.com/qrcode/123/png',
            $webhook->payment()?->pix?->qrcode_image
        );
    }

    public function testWebhookPixWithoutChargesReturnsPaymentWithPix()
    {
        $webhookData = [
            'id' => 'ORD-PIX-ONLY',
            'reference_id' => 'REF-PIX-ONLY',
            'created_at' => '2026-12-30T11:22:16-03:00',
            'qr_codes' => [
                [
                    'text' => 'pix_waiting_payload',
                    'expiration_date' => '2026-12-31T11:22:16-03:00',
                    'amount' => ['value' => 1550],
                    'links' => [
                        ['rel' => 'QRCODE.PNG', 'href' => 'https://sandbox.api.pagseguro.com/qrcode/456/png'],
                    ],
                ],
            ],
        ];

        $webhook = $this->pagBank->webhook($webhookData);
        $payment = $webhook->payment();

        $this->assertNotNull($payment);
        $this->assertNotNull($payment->pix);
        $this->assertEquals(15.50, $payment->pix->amount);
        $this->assertEquals('pix_waiting_payload', $payment->pix->qrcode);
        $this->assertEquals('https://sandbox.api.pagseguro.com/qrcode/456/png', $payment->pix->qrcode_image);
    }

    public function testVerifyWebhookSignatureAndWebhookFromRawSuccess()
    {
        $rawBody = json_encode([
            'id' => 'ORD-RAW-123',
            'reference_id' => 'REF-RAW-123',
            'created_at' => '2026-12-30T11:22:16-03:00',
            'charges' => [
                [
                    'id' => 'CHG-RAW-1',
                    'status' => 'PAID',
                    'paid_at' => '2026-12-30T11:25:00-03:00',
                    'amount' => [
                        'value' => 2590,
                        'summary' => ['paid' => 2590, 'refunded' => 0],
                    ],
                ],
            ],
            'qr_codes' => [
                [
                    'text' => 'pix_raw_payload',
                    'expiration_date' => '2026-12-31T11:22:16-03:00',
                    'amount' => ['value' => 2590],
                    'links' => [
                        ['rel' => 'QRCODE.PNG', 'href' => 'https://sandbox.api.pagseguro.com/qrcode/raw/png'],
                    ],
                ],
            ],
        ]);

        $signature = WebhookSignature::generate($rawBody, 'my-pagbank-token');

        $this->assertTrue($this->pagBank->verifyWebhookSignature($rawBody, $signature));
        $this->assertFalse($this->pagBank->verifyWebhookSignature($rawBody, 'wrong-signature'));

        $webhook = $this->pagBank->webhookFromRaw($rawBody, $signature);

        $this->assertEquals('ORD-RAW-123', $webhook->orderId());
        $this->assertEquals('REF-RAW-123', $webhook->reference());
        $this->assertTrue($webhook->paid());
        $this->assertEquals('https://sandbox.api.pagseguro.com/qrcode/raw/png', $webhook->payment()?->pix?->qrcode_image);
    }

    public function testWebhookFromRawThrowsValidationExceptionOnInvalidSignature()
    {
        $rawBody = '{"id":"ORD-RAW-999","reference_id":"REF-999"}';

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Assinatura do webhook PagBank inválida.');

        $this->pagBank->webhookFromRaw($rawBody, 'invalid-signature');
    }

    public function testWebhookFromRawThrowsValidationExceptionOnMalformedJson()
    {
        $rawBody = '{invalid-json';
        $signature = WebhookSignature::generate($rawBody, 'my-pagbank-token');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Payload do webhook inválido: JSON malformado.');

        $this->pagBank->webhookFromRaw($rawBody, $signature);
    }

    public function testWebhookFromRawCanSkipSignatureVerificationWhenExplicitlyDisabled()
    {
        $rawBody = '{"id":"ORD-NO-SIG","reference_id":"REF-NO-SIG","charges":[{"status":"WAITING"}]}';

        $webhook = $this->pagBank->webhookFromRaw($rawBody, null, verifySignature: false);

        $this->assertEquals('ORD-NO-SIG', $webhook->orderId());
        $this->assertTrue($webhook->waiting());
    }
}
