<?php

namespace PagBank\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PagBank\Domain\Address;
use PagBank\Domain\Client;
use PagBank\Domain\Payment;
use PagBank\Domain\Payment\CreditCard;
use PagBank\Domain\Payment\Holder;
use PagBank\Domain\Payment\Pix;
use PagBank\Domain\Shipping;
use PagBank\Http\Requests\CreatePaymentRequest;

class CreatePaymentRequestTest extends TestCase
{
    public function testShippingOmitsComplementWhenEmpty()
    {
        $client = new Client('12345678909', 'John Doe', 'john@example.com');
        $shipping = new Shipping(
            new Address(
                street: 'Rua 01',
                locality: 'Centro',
                city: 'São Paulo',
                state_code: 'SP',
                postal_code: '01310-930',
                number: '01'
            )
        );
        $payment = new Payment(pix: new Pix('2026-12-31 23:59:59', 25.90));

        $request = new CreatePaymentRequest(
            reference: 'REF-SHIP-1',
            client: $client,
            payment: $payment,
            shipping: $shipping
        );

        $payload = $request->toPagBankPayload();

        $this->assertArrayHasKey('shipping', $payload);
        $this->assertArrayNotHasKey('complement', $payload['shipping']['address']);
        $this->assertEquals('01310930', $payload['shipping']['address']['postal_code']);
    }

    public function testShippingIncludesComplementWhenProvided()
    {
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
        $payment = new Payment(pix: new Pix('2026-12-31 23:59:59', 25.90));

        $request = new CreatePaymentRequest(
            reference: 'REF-SHIP-2',
            client: $client,
            payment: $payment,
            shipping: $shipping
        );

        $payload = $request->toPagBankPayload();

        $this->assertArrayHasKey('complement', $payload['shipping']['address']);
        $this->assertEquals('Q01 L01', $payload['shipping']['address']['complement']);
    }

    public function testCreditCardHolderOmitsEmailWhenEmpty()
    {
        $client = new Client('12345678909', 'Jane Doe', 'jane@example.com');
        $holder = new Holder(name: 'Jane Doe', document: '123.456.789-09');
        $card = new CreditCard(
            amount: 50.00,
            description: 'Compra',
            soft_descriptor: 'MINHALOJA',
            holder: $holder,
            card_token: 'ENCRYPTED_TOKEN'
        );
        $payment = new Payment(credit_card: $card);

        $request = new CreatePaymentRequest(
            reference: 'REF-CARD-1',
            client: $client,
            payment: $payment
        );

        $payload = $request->toPagBankPayload();
        $holderPayload = $payload['charges'][0]['payment_method']['card']['holder'];

        $this->assertEquals('Jane Doe', $holderPayload['name']);
        $this->assertEquals('12345678909', $holderPayload['tax_id']);
        $this->assertArrayNotHasKey('email', $holderPayload);
    }

    public function testCreditCardHolderIncludesEmailWhenProvided()
    {
        $client = new Client('12345678909', 'Jane Doe', 'jane@example.com');
        $holder = new Holder(name: 'Jane Doe', document: '12345678909', email: 'holder@example.com');
        $card = new CreditCard(
            amount: 50.00,
            description: 'Compra',
            soft_descriptor: 'MINHALOJA',
            holder: $holder,
            card_token: 'ENCRYPTED_TOKEN'
        );
        $payment = new Payment(credit_card: $card);

        $request = new CreatePaymentRequest(
            reference: 'REF-CARD-2',
            client: $client,
            payment: $payment
        );

        $payload = $request->toPagBankPayload();
        $holderPayload = $payload['charges'][0]['payment_method']['card']['holder'];

        $this->assertEquals('holder@example.com', $holderPayload['email']);
    }
}

