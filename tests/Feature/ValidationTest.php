<?php

use Illuminate\Support\Facades\Http;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

/*
 * Invalid arguments throw InvalidArgumentException before anything is sent to OTO.
 */

it('rejects invalid arguments without sending a request', function (Closure $call, string $message) {
    $this->fakeOto();

    expect(fn () => $call($this->oto()))->toThrow(InvalidArgumentException::class, $message);

    Http::assertNothingSent();
})->with([
    // ids
    'orderDetail empty id' => [fn (TryotoService $oto) => $oto->orderDetail(''), 'orderDetail(): orderId must not be empty.'],
    'orderDetail blank id' => [fn (TryotoService $oto) => $oto->orderDetail('   '), 'orderDetail(): orderId must not be empty.'],
    'cancelOrder' => [fn (TryotoService $oto) => $oto->cancelOrder(''), 'cancelOrder(): orderId must not be empty.'],
    'holdOrder' => [fn (TryotoService $oto) => $oto->holdOrder(''), 'holdOrder(): orderId must not be empty.'],
    'unHoldOrder' => [fn (TryotoService $oto) => $oto->unHoldOrder(''), 'unHoldOrder(): orderId must not be empty.'],
    'checkOrderAvailability' => [fn (TryotoService $oto) => $oto->checkOrderAvailability(''), 'orderId must not be empty'],
    'customerNotifications' => [fn (TryotoService $oto) => $oto->customerNotifications(''), 'orderId must not be empty'],
    'getDeliveryFee' => [fn (TryotoService $oto) => $oto->getDeliveryFee(''), 'orderId must not be empty'],
    'createShipment without order' => [fn (TryotoService $oto) => $oto->createShipment('', 5), 'createShipment(): orderId must not be empty.'],
    'createShipment without option' => [fn (TryotoService $oto) => $oto->createShipment('1', ''), 'createShipment(): deliveryOptionId must not be empty.'],
    'cancelShipment' => [fn (TryotoService $oto) => $oto->cancelShipment(''), 'orderId must not be empty'],
    'printAwb' => [fn (TryotoService $oto) => $oto->printAwb(''), 'orderId must not be empty'],
    'printLabel' => [fn (TryotoService $oto) => $oto->printLabel(''), 'orderId must not be empty'],
    'orderStatus' => [fn (TryotoService $oto) => $oto->orderStatus(''), 'orderId must not be empty'],
    'getReturnLink' => [fn (TryotoService $oto) => $oto->getReturnLink(''), 'orderId must not be empty'],
    'getReturnDetails' => [fn (TryotoService $oto) => $oto->getReturnDetails(''), 'orderId must not be empty'],
    'triggerReturnSms' => [fn (TryotoService $oto) => $oto->triggerReturnSms(''), 'orderId must not be empty'],
    'updatePackingStatus id' => [fn (TryotoService $oto) => $oto->updatePackingStatus('', 'packed'), 'orderId must not be empty'],
    'updatePackingStatus status' => [fn (TryotoService $oto) => $oto->updatePackingStatus('1', ''), 'packingStatus must not be empty'],
    'updateWebhook' => [fn (TryotoService $oto) => $oto->updateWebhook(''), 'updateWebhook(): id must not be empty.'],
    'deleteWebhook' => [fn (TryotoService $oto) => $oto->deleteWebhook(''), 'deleteWebhook(): id must not be empty.'],

    // lists and statuses
    'updateOrderStatus without ids' => [fn (TryotoService $oto) => $oto->updateOrderStatus([], 'delivered'), 'updateOrderStatus(): orderIds must contain at least one value.'],
    'updateOrderStatus with an empty id' => [fn (TryotoService $oto) => $oto->updateOrderStatus(['1', ''], 'delivered'), 'updateOrderStatus(): orderIds must not be empty.'],
    'updateOrderStatus with a blank string' => [fn (TryotoService $oto) => $oto->updateOrderStatus(' , ', 'delivered'), 'orderIds must contain at least one value'],
    'updateOrderStatus without status' => [fn (TryotoService $oto) => $oto->updateOrderStatus(['1'], ''), 'updateOrderStatus(): status must not be empty.'],
    'orderHistory' => [fn (TryotoService $oto) => $oto->orderHistory([]), 'orderHistory(): orderIds must contain at least one value.'],
    'orderHistory nested arrays' => [fn (TryotoService $oto) => $oto->orderHistory([['1']]), 'orderIds must be a string or a number'],
    'checkInventoryStock' => [fn (TryotoService $oto) => $oto->checkInventoryStock(''), 'checkInventoryStock(): skus must contain at least one value.'],
    'checkGlobalStock' => [fn (TryotoService $oto) => $oto->checkGlobalStock([]), 'checkGlobalStock(): skus must contain at least one value.'],

    // scalars
    'requestMobileVerification' => [fn (TryotoService $oto) => $oto->requestMobileVerification(''), 'requestMobileVerification(): phone must not be empty.'],
    'verifyMobileNumber code' => [fn (TryotoService $oto) => $oto->verifyMobileNumber('9665', '', 'tkn'), 'verifyMobileNumber(): code must not be empty.'],
    'verifyMobileNumber token' => [fn (TryotoService $oto) => $oto->verifyMobileNumber('9665', '1234', ''), 'verifyMobileNumber(): token must not be empty.'],
    'buyCredit zero' => [fn (TryotoService $oto) => $oto->buyCredit(0), 'buyCredit(): amount must be a number greater than 0.'],
    'buyCredit negative' => [fn (TryotoService $oto) => $oto->buyCredit(-5), 'amount must be a number greater than 0'],
    'getCities' => [fn (TryotoService $oto) => $oto->getCities(''), 'getCities(): country must not be empty.'],
    'nationalAddressFromShortCode' => [fn (TryotoService $oto) => $oto->nationalAddressFromShortCode(''), 'shortAddressCode must not be empty'],
    'getPackingOrders' => [fn (TryotoService $oto) => $oto->getPackingOrders(''), 'warehouseCode must not be empty'],
    'addBox name' => [fn (TryotoService $oto) => $oto->addBox('', 1, 1, 1), 'addBox(): name must not be empty.'],
    'addBox dimension' => [fn (TryotoService $oto) => $oto->addBox('m', 0, 1, 1), 'addBox(): length must be a number greater than 0.'],
    'updateBox dimension' => [fn (TryotoService $oto) => $oto->updateBox('m', 1, 1, -1), 'updateBox(): height must be a number greater than 0.'],

    // bodies
    'createOrder empty' => [fn (TryotoService $oto) => $oto->createOrder([]), 'createOrder(): missing required field(s): orderId, customer, items.'],
    'createOrder without items' => [fn (TryotoService $oto) => $oto->createOrder(['orderId' => '1', 'customer' => ['name' => 'Jo'], 'items' => []]), 'createOrder(): missing required field(s): items.'],
    'updateOrder' => [fn (TryotoService $oto) => $oto->updateOrder(['amount' => 10]), 'updateOrder(): missing required field(s): orderId.'],
    'trackShipment' => [fn (TryotoService $oto) => $oto->trackShipment(['trackingNumber' => ' ']), 'trackShipment(): missing required field(s): trackingNumber.'],
    'createReturnShipment' => [fn (TryotoService $oto) => $oto->createReturnShipment(['items' => []]), 'createReturnShipment(): missing required field(s): orderId.'],
    'createPickupLocation' => [fn (TryotoService $oto) => $oto->createPickupLocation(['name' => 'WH']), 'createPickupLocation(): missing required field(s): code.'],
    'updatePickupLocation' => [fn (TryotoService $oto) => $oto->updatePickupLocation([]), 'updatePickupLocation(): missing required field(s): code.'],
    'pickupLocationWorkingHours' => [fn (TryotoService $oto) => $oto->pickupLocationWorkingHours([]), 'pickupLocations must not be empty'],
    'createProduct' => [fn (TryotoService $oto) => $oto->createProduct(['sku' => 'S1']), 'createProduct(): missing required field(s): productName.'],
    'updateStockQuantity' => [fn (TryotoService $oto) => $oto->updateStockQuantity(['sku' => 'S1']), 'updateStockQuantity(): missing required field(s): qty.'],
    'createInventoryOrder' => [fn (TryotoService $oto) => $oto->createInventoryOrder(['action' => 'inbound']), 'createInventoryOrder(): missing required field(s): locationCode, items.'],
    'availableStoresForPickup' => [fn (TryotoService $oto) => $oto->availableStoresForPickup([]), 'items must not be empty'],
    'shippingPriceTransactions' => [fn (TryotoService $oto) => $oto->shippingPriceTransactions([]), 'shippingPriceTransactions(): one of orderId, shipmentId is required.'],
    'checkCoverage' => [fn (TryotoService $oto) => $oto->checkCoverage([]), 'checkCoverage(): parameters must not be empty.'],
    'checkOTODeliveryFee' => [fn (TryotoService $oto) => $oto->checkOTODeliveryFee([]), 'parameters must not be empty'],
    'checkDeliveryFee' => [fn (TryotoService $oto) => $oto->checkDeliveryFee([]), 'parameters must not be empty'],
    'availableTimeslots' => [fn (TryotoService $oto) => $oto->availableTimeslots([]), 'parameters must not be empty'],
    'getDeliveryEstimation' => [fn (TryotoService $oto) => $oto->getDeliveryEstimation([]), 'parameters must not be empty'],
    'aiEstimatedDeliveryDates' => [fn (TryotoService $oto) => $oto->aiEstimatedDeliveryDates([]), 'parameters must not be empty'],
]);

it('accepts zero and false as body values', function () {
    $this->fakeOto();

    $this->oto()->updateStockQuantity(['sku' => 'S1', 'qty' => 0]);
    $this->oto()->createOrder(['orderId' => 0, 'customer' => ['name' => 'Jo'], 'items' => [['sku' => 'S1']]]);

    expect(apiRequests())->toHaveCount(2);
});

it('accepts numeric ids and comma separated lists', function () {
    $this->fakeOto();

    $this->oto()->cancelOrder(1001);
    $this->oto()->updateOrderStatus('1,2', 'delivered');
    $this->oto()->checkGlobalStock('SG1,SG2');

    expect(apiRequests())->toHaveCount(3);
});
