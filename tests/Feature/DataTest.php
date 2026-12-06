<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Siberfx\LaravelTryoto\app\Data\Data;
use Siberfx\LaravelTryoto\app\Data\DeliveryFee;
use Siberfx\LaravelTryoto\app\Data\OrderStatus;
use Siberfx\LaravelTryoto\app\Data\WebhookPayload;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;

describe('Data', function () {
    beforeEach(function () {
        $this->data = Data::from([
            'success' => true,
            'customer' => ['name' => 'Jo', 'city' => 'Riyadh'],
            'items' => [['sku' => 'S1'], ['sku' => 'S2']],
        ]);
    });

    it('reads values with dot notation', function () {
        expect($this->data->get('customer.city'))->toBe('Riyadh')
            ->and($this->data->get('items.1.sku'))->toBe('S2')
            ->and($this->data->get('missing.key', 'default'))->toBe('default')
            ->and($this->data->has('customer.name'))->toBeTrue()
            ->and($this->data->has('customer.phone'))->toBeFalse();
    });

    it('behaves like a read-only array', function () {
        expect($this->data['customer']['name'])->toBe('Jo')
            ->and(isset($this->data['items']))->toBeTrue()
            ->and($this->data['nope'])->toBeNull()
            ->and($this->data->customer['city'])->toBe('Riyadh')
            ->and(count($this->data))->toBe(3)
            ->and(iterator_to_array($this->data))->toBe($this->data->toArray());

        expect(fn () => $this->data['success'] = false)->toThrow(LogicException::class, 'read-only');
        expect(function () {
            unset($this->data['success']);
        })->toThrow(LogicException::class);
    });

    it('serializes to the original JSON', function () {
        expect($this->data->toJson())->toBe(json_encode($this->data->toArray()))
            ->and(json_encode($this->data))->toBe(json_encode($this->data->toArray()));
    });

    it('reports OTO success flags', function () {
        expect(Data::from(['success' => false])->successful())->toBeFalse()
            ->and(Data::from(['companyName' => 'ACME'])->successful())->toBeTrue();
    });
});

describe('OrderStatus', function () {
    it('exposes the tracking fields', function () {
        $status = OrderStatus::from([
            'orderId' => 'A-1',
            'status' => 'delivered',
            'trackingNumber' => 'T1',
            'deliveryCompany' => 'Aramex',
            'brandedTrackingURL' => 'https://track.test/T1',
            'printAWBURL' => 'https://awb.test/T1.pdf',
        ]);

        expect($status->orderId())->toBe('A-1')
            ->and($status->status())->toBe('delivered')
            ->and($status->trackingNumber())->toBe('T1')
            ->and($status->deliveryCompany())->toBe('Aramex')
            ->and($status->trackingUrl())->toBe('https://track.test/T1')
            ->and($status->printAwbUrl())->toBe('https://awb.test/T1.pdf')
            ->and($status->isDelivered())->toBeTrue()
            ->and($status->isFinal())->toBeTrue();
    });

    it('returns null for missing fields', function () {
        $status = OrderStatus::from(['status' => 'shipmentInProgress', 'trackingNumber' => '']);

        expect($status->trackingNumber())->toBeNull()
            ->and($status->isDelivered())->toBeFalse()
            ->and($status->isFinal())->toBeFalse();
    });
});

describe('DeliveryFee', function () {
    beforeEach(function () {
        $this->fees = DeliveryFee::from(['success' => true, 'deliveryCompany' => [
            ['deliveryOptionId' => 10, 'deliveryCompanyName' => 'A', 'price' => 30],
            ['deliveryOptionId' => 11, 'deliveryCompanyName' => 'B', 'price' => '18.5'],
            ['deliveryOptionId' => 12, 'deliveryCompanyName' => 'C'],
        ]]);
    });

    it('lists the options and finds the cheapest', function () {
        expect($this->fees->options())->toHaveCount(3)
            ->and($this->fees->isEmpty())->toBeFalse()
            ->and($this->fees->cheapest()['deliveryOptionId'])->toBe(11)
            ->and($this->fees->option('12')['deliveryCompanyName'])->toBe('C')
            ->and($this->fees->option(99))->toBeNull();
    });

    it('handles responses without options', function () {
        $fees = DeliveryFee::from(['success' => true]);

        expect($fees->options())->toBe([])
            ->and($fees->isEmpty())->toBeTrue()
            ->and($fees->cheapest())->toBeNull();
    });
});

describe('WebhookPayload', function () {
    it('reads order status webhooks', function () {
        $payload = WebhookPayload::from(signedPayload('secret'));

        expect($payload->type())->toBe('orderStatus')
            ->and($payload->orderId())->toBe('1234')
            ->and($payload->status())->toBe('delivered')
            ->and($payload->trackingNumber())->toBe('ASD00123')
            ->and($payload->timestamp())->toBe('1595941360328')
            ->and($payload->verifySignature('secret'))->toBeTrue()
            ->and($payload->verifySignature('wrong'))->toBeFalse();
    });

    it('reads new order and wallet webhooks', function () {
        $newOrder = WebhookPayload::from(['order' => ['incrementId' => 'OID-9', 'status' => 'new']]);
        $wallet = WebhookPayload::from(['orderId' => 'OID-1', 'transactionStatus' => 'completed']);

        expect($newOrder->type())->toBe('newOrders')
            ->and($newOrder->orderId())->toBe('OID-9')
            ->and($newOrder->status())->toBe('new')
            ->and($wallet->type())->toBe('walletTransaction')
            ->and($wallet->status())->toBe('completed');
    });

    it('is available on the webhook event', function () {
        Event::fake([TryotoWebhookReceived::class]);

        $this->postJson('/tryoto/webhook/callback', signedPayload())->assertOk();

        Event::assertDispatched(TryotoWebhookReceived::class, fn (TryotoWebhookReceived $event) => $event->data() instanceof WebhookPayload
            && $event->data()->status() === 'delivered');
    });
});

describe('callDto()', function () {
    it('wraps the response in the given class', function () {
        $this->fakeOto(['success' => true, 'status' => 'delivered', 'trackingNumber' => 'T1']);

        $status = $this->oto()->callDto(OrderStatus::class, 'POST', '/rest/v2/orderStatus', ['orderId' => 'A-1']);

        expect($status)->toBeInstanceOf(OrderStatus::class)
            ->and($status->trackingNumber())->toBe('T1')
            ->and(lastApiRequest()->url())->toBe('https://api.tryoto.com/rest/v2/orderStatus');
    });

    it('returns null when the body is not JSON', function () {
        $this->fakeOto(routes: ['*/rest/v2/getDeliveryFee' => Http::response('oops', 200)]);

        expect($this->oto()->callDto(DeliveryFee::class, 'POST', '/rest/v2/getDeliveryFee', ['orderId' => '1']))->toBeNull();
    });

    it('leaves call() returning arrays', function () {
        $this->fakeOto(['status' => 'delivered']);

        expect($this->oto()->orderStatus('1'))->toBe(['status' => 'delivered']);
    });
});
