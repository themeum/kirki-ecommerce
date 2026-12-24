<?php

namespace Kirki\Ecommerce\App\Http\Controllers\Api;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Actions\Order\CreateOrderAction;
use Kirki\Ecommerce\App\Actions\Order\DeleteOrderAction;
use Kirki\Ecommerce\App\Http\Requests\Order\OrderCreateRequest;
use Kirki\Ecommerce\App\DTO\Calculation\OrderCalculationInputDTO;
use Kirki\Ecommerce\App\Resources\Order\OrderEditResource;
use Kirki\Ecommerce\App\Resources\Order\OrderListResource;
use Kirki\Ecommerce\App\Resources\Order\OrderResource;
use Kirki\Ecommerce\App\Resources\Order\RefundableResource;
use Kirki\Ecommerce\App\Services\OrderCalculationContextService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\ShippingService;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\Framework\Contracts\Request;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\App\DTO\Order\OrderListFilterDTO;
use Kirki\Ecommerce\App\DTO\Order\CreateOrderPayloadDTO;
use Kirki\Ecommerce\App\DTO\Order\UpdateOrderPayloadDTO;
use Kirki\Ecommerce\App\Http\Requests\Order\OrderUpdateRequest;
use Kirki\Ecommerce\App\Actions\Order\UpdateOrderAction;
use Kirki\Ecommerce\App\Http\Requests\BulkActionRequest;
use Kirki\Ecommerce\App\Constants\BulkActions;
use Kirki\Ecommerce\App\Constants\Order\RefundAction;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Actions\Order\CreateRefundAction;
use Kirki\Ecommerce\App\Actions\Order\UpdateRefundAction;
use Kirki\Ecommerce\App\Actions\Order\DeleteRefundAction;
use Kirki\Ecommerce\App\Actions\Order\PerformOrderAction;
use Kirki\Ecommerce\App\DTO\Order\PerformOrderActionDTO;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundPayloadDTO;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Http\Requests\Order\OrderActionRequest;
use Kirki\Ecommerce\App\Http\Requests\Order\OrderListRequest;
use Kirki\Ecommerce\App\Http\Requests\Order\OrderPartialRequest;
use Kirki\Ecommerce\App\Http\Requests\Order\RefundActionRequest;
use Kirki\Ecommerce\App\Http\Requests\Order\RefundCreateRequest;
use Kirki\Ecommerce\App\Http\Requests\Order\RefundUpdateRequest;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\response;
use function Kirki\Ecommerce\Framework\throw_if;
use function Kirki\Ecommerce\Framework\user;

/**
 * REST controller for managing orders and their refunds.
 *
 * @since 1.0.0
 */
class OrderController
{
    /** @var OrderService */
    protected $service;
    /**
     * Create the controller with the order service.
     *
     * @since 1.0.0
     *
     * @param OrderService $service
     */
    public function __construct(OrderService $service)
    {
        $this->service = $service;
    }
    /**
     * List orders, paginated by the request filters.
     *
     * When the requested limit equals Pagination::ALL, every match is returned as a single page.
     *
     * @since 1.0.0
     *
     * @param OrderListRequest $request
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Paginated orders with a success message.
     */
    public function get(OrderListRequest $request)
    {
        $params = OrderListFilterDTO::from_array($request->all());

        if ((int) $params->limit === Pagination::ALL) {
            $data = $this->service->all_orders($params);
            $data = new Paginator($data, $data->count(), $data->count(), 1);
        } else {
            $data = $this->service->paginated_orders($params);
        }

        return response()->json([
            'data' => OrderListResource::paginated($data),
            'message' => __('Orders retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }
    /**
     * Create an order from the validated request.
     *
     * @since 1.0.0
     *
     * @param OrderCreateRequest $request
     * @param CreateOrderAction  $action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The created order with a 201 status.
     */
    public function store(OrderCreateRequest $request, CreateOrderAction $action)
    {
        $user_id = user()->get_id();

        $dto = CreateOrderPayloadDTO::from_request($request);
        $dto->is_manual = $request->bool('is_manual');
        $dto->created_by = !empty($user_id) ? $user_id : null;

        $order = $action->execute($dto);

        return response()->json([
            'data' => OrderResource::make($order),
            'message' => __('Order created', 'kirki-ecommerce'),
        ], 201);
    }

    /**
     * Return a single order by the route ID.
     *
     * @since 1.0.0
     *
     * @param Request $request
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The order resource.
     */
    public function show(Request $request)
    {
        $order = $this->service->find_order_or_fail($request->int('id'));

        return response()->json([
            'data' => OrderResource::make($order),
            'message' => __('Order retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Return an order opened for an edit, by the route ID.
     *
     * It is the order with each line's reachability and live stock values, and the
     * shipping methods that can be chosen for the order as it is stored.
     *
     * @since 1.0.0
     *
     * @param Request                        $request
     * @param OrderCalculationContextService $context_service
     * @param ShippingService                $shipping_service
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The order edit resource.
     * @throws \Kirki\Ecommerce\Framework\Exceptions\NotFoundException When the order does not exist.
     * @throws \Kirki\Ecommerce\Framework\Exceptions\ValidationException When the order can no longer be edited.
     */
    public function edit(Request $request, OrderCalculationContextService $context_service, ShippingService $shipping_service)
    {
        $order = $this->service->find_editable_order_or_fail($request->int('id'));
        $order->load_missing('items.variant.product');

        $context = $context_service->build(OrderCalculationInputDTO::from_order($order), $order);

        return response()->json([
            'data' => OrderEditResource::make($order, $shipping_service->get_final_available_shipping_options($context)),
            'message' => __('Order retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Return the enabled carriers of the shipping zone that covers an order's shipping address.
     *
     * The list is empty when no enabled zone covers the address.
     *
     * @since 1.0.0
     *
     * @param Request         $request
     * @param ShippingService $shipping_service
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The carriers with their id, name, tracking URL template and logo URL.
     * @throws \Kirki\Ecommerce\Framework\Exceptions\NotFoundException When the order does not exist.
     */
    public function shipping_carriers(Request $request, ShippingService $shipping_service)
    {
        $order = $this->service->find_order_or_fail($request->int('id'));

        return response()->json([
            'data' => $shipping_service->get_carriers_for_address([
                'country' => $order->shipping_country,
                'state' => $order->shipping_state,
            ]),
            'message' => __('Shipping carriers retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Return the carrier that was last used to add tracking to an order.
     *
     * @since 1.0.2
     *
     * @param Request         $request
     * @param ShippingService $shipping_service
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The carrier id, or the name of an ad-hoc carrier; null data when no tracking was added yet.
     */
    public function last_used_shipping_carrier(Request $request, ShippingService $shipping_service)
    {
        return response()->json([
            'data' => $shipping_service->get_last_used_carrier(),
            'message' => __('Last used shipping carrier retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Update an order from the validated request.
     *
     * @since 1.0.0
     *
     * @param OrderUpdateRequest $request
     * @param UpdateOrderAction  $action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The updated order.
     */
    public function update(OrderUpdateRequest $request, UpdateOrderAction $action)
    {
        $dto = UpdateOrderPayloadDTO::from_request($request);

        $order = $action->execute($dto);

        return response()->json([
            'data' => OrderResource::make($order),
            'message' => __('Order updated', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Update only the note and flags of an order.
     *
     * Only the keys in the request change; a null or empty value clears that field.
     * Totals, items, addresses and statuses are not touched.
     *
     * @since 1.0.0
     *
     * @param OrderPartialRequest $request
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The updated order.
     * @throws NotFoundException When the order does not exist.
     */
    public function partial(OrderPartialRequest $request)
    {
        $id = $request->int('id');
        $input = $request->all();
        $data = [];

        $order = $this->service->find_order($id);

        throw_if(!$order, __('Order not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        if (array_key_exists('order_notes', $input)) {
            $data['order_notes'] = $input['order_notes'] === '' ? null : $input['order_notes'];
        }

        if (array_key_exists('flags', $input)) {
            $data['flags'] = $input['flags'];
        }

        $this->service->partial_update_order($id, $data);

        $message = __('Order updated', 'kirki-ecommerce');

        if (array_keys($data) === ['order_notes']) {
            $message = __('Order note updated', 'kirki-ecommerce');
        } elseif (array_keys($data) === ['flags']) {
            $message = __('Order flags updated', 'kirki-ecommerce');
        }

        return response()->json([
            'data' => OrderResource::make($this->service->find_order($id)),
            'message' => $message,
        ]);
    }

    /**
     * Delete a single order by the route ID.
     *
     * @since 1.0.0
     *
     * @param Request           $request
     * @param DeleteOrderAction $action  Settles stock and coupon usage around the deletion.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Success response carrying the deletion result.
     */
    public function delete(Request $request, DeleteOrderAction $action)
    {
        $id = $request->int('id');
        $result = $action->execute([$id], fn() => $this->service->delete_order_or_fail($id));

        return response()->json([
            'data' => $result,
            'message' => __('Order deleted', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Run a bulk action on orders.
     *
     * Supports deleting the given IDs or deleting every order matching the list filters. Any other action gets a 400 response.
     *
     * @since 1.0.0
     *
     * @param BulkActionRequest $request
     * @param DeleteOrderAction $delete_action Settles stock and coupon usage around the deletion.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The result message, or a 400 response for an unsupported action.
     */
    public function bulk_actions(BulkActionRequest $request, DeleteOrderAction $delete_action)
    {
        $data = $request->all();

        $action = $data['action'];
        $ids = $data['ids'] ?? [];

        switch ($action) {
            case BulkActions::DELETE:
                $result = $delete_action->execute($ids, fn() => $this->service->bulk_delete($ids));
                return response()->json([
                    'data' => $result,
                    'message' => __('Orders deleted', 'kirki-ecommerce'),
                ]);
            case BulkActions::DELETE_ALL:
                $params = OrderListFilterDTO::from_array($request->all());
                // Delete the settled IDs only, so an order placed meanwhile is not deleted unsettled.
                $ids = $this->service->get_order_ids($params);
                $result = !empty($ids) && $delete_action->execute($ids, fn() => $this->service->bulk_delete($ids));
                return response()->json([
                    'data' => $result,
                    'message' => __('All orders deleted', 'kirki-ecommerce'),
                ]);
            default:
                return response()->json([
                    'errors' => [],
                    'message' => __('No action performed.', 'kirki-ecommerce'),
                ], Response::BAD_REQUEST);
        }
    }

    /**
     * Perform a lifecycle action on an order on behalf of the current user.
     *
     * @since 1.0.0
     *
     * @param OrderActionRequest $request
     * @param PerformOrderAction $action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The updated order.
     */
    public function action(OrderActionRequest $request, PerformOrderAction $action)
    {
        $dto = PerformOrderActionDTO::from_request($request);
        $dto->updated_by = user()->get_id() ?? null;

        $order = $action->execute($dto, $request->get_int('id'));

        return response()->json([
            'data' => OrderResource::make($order),
            'message' => $action->get_message($dto),
        ]);
    }

    /**
     * Return what can still be refunded on an order.
     *
     * @since 1.1.1
     *
     * @param Request $request
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The refundable amounts, items and shipping.
     */
    public function refundable(Request $request)
    {
        $order = $this->service->find_order_or_fail($request->int('order_id'));

        return response()->json([
            'data' => RefundableResource::make($order),
            'message' => __('Refundable data retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Process a refund for an order.
     *
     * @since 1.0.0
     *
     * @param RefundCreateRequest $request
     * @param CreateRefundAction  $action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The order with the refund applied.
     */
    public function create_refund(RefundCreateRequest $request, CreateRefundAction $action)
    {
        $dto = CreateRefundPayloadDTO::from_request($request);
        $dto->created_by = user()->get_id() ?? null;

        $updated_order = $action->execute($dto);

        return response()->json([
            'data' => OrderResource::make($updated_order),
            'message' => __('Refund requested', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Update an existing refund of an order.
     *
     * The status completed or cancelled works as the refund action of the same name.
     *
     * @since 1.0.0
     *
     * @param RefundUpdateRequest $request
     * @param UpdateRefundAction  $action
     * @param DeleteRefundAction  $delete_action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The order with the refund changes applied.
     * @throws ValidationException When the refund is completed and the request asks for another status.
     */
    public function update_refund(RefundUpdateRequest $request, UpdateRefundAction $action, DeleteRefundAction $delete_action)
    {
        $dto = UpdateRefundPayloadDTO::from_request($request);
        $dto->updated_by = user()->get_id() ?? null;

        if ($dto->status === RefundStatus::CANCELLED) {
            $updated_order = $delete_action->execute((int) $dto->order_id, (int) $dto->id);
        } else {
            $updated_order = $action->execute($dto);
            $refund = $updated_order->refunds->first(fn($refund) => (int) $refund->id === (int) $dto->id);

            throw_if($refund->status !== $dto->status, __('A completed refund cannot be changed.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'data' => OrderResource::make($updated_order),
            'message' => __('Refund updated', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Delete a refund from an order.
     *
     * @since 1.0.0
     *
     * @param Request            $request
     * @param DeleteRefundAction $action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The order after the refund was removed.
     */
    public function delete_refund(Request $request, DeleteRefundAction $action)
    {
        $updated_order = $action->execute($request->int('order_id'), $request->int('id'));

        return response()->json([
            'data' => OrderResource::make($updated_order),
            'message' => __('Refund deleted', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Complete or cancel a pending refund of an order.
     *
     * @since 1.1.1
     *
     * @param RefundActionRequest $request
     * @param UpdateRefundAction  $update_action
     * @param DeleteRefundAction  $delete_action
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The updated order.
     */
    public function refund_action(RefundActionRequest $request, UpdateRefundAction $update_action, DeleteRefundAction $delete_action)
    {
        $order_id = $request->get_int('order_id');
        $id = $request->get_int('id');

        if ($request->get_string('action') === RefundAction::CANCEL) {
            return response()->json([
                'data' => OrderResource::make($delete_action->execute($order_id, $id)),
                'message' => __('Refund cancelled', 'kirki-ecommerce'),
            ]);
        }

        $order = $update_action->execute(UpdateRefundPayloadDTO::from_array([
            'id' => $id,
            'order_id' => $order_id,
            'status' => RefundStatus::COMPLETED,
            'updated_by' => user()->get_id() ?? null,
        ]));

        return response()->json([
            'data' => OrderResource::make($order),
            'message' => __('Refund completed', 'kirki-ecommerce'),
        ]);
    }
}
