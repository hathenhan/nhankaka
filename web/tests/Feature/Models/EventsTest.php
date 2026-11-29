<?php

namespace Tests\Feature\Models;

use App\Enums\OrderStatus;
use App\Events\LeadCreated;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderStatusChanged;
use App\Events\QuoteRequested;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Payment;
use App\Models\QuoteRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

class EventsTest extends ModelTestCase
{
    /**
     * @return array<string, array{0: class-string, 1: array<string, string>}>
     */
    public static function eventProvider(): array
    {
        return [
            'OrderPlaced' => [OrderPlaced::class, ['order' => Order::class]],
            'OrderPaid' => [OrderPaid::class, ['order' => Order::class, 'payment' => Payment::class]],
            'OrderStatusChanged' => [OrderStatusChanged::class, ['order' => Order::class, 'from' => OrderStatus::class, 'to' => OrderStatus::class]],
            'LeadCreated' => [LeadCreated::class, ['lead' => Lead::class]],
            'QuoteRequested' => [QuoteRequested::class, ['quoteRequest' => QuoteRequest::class]],
        ];
    }

    /**
     * @param  class-string  $class
     * @param  array<string, string>  $properties
     */
    #[DataProvider('eventProvider')]
    public function test_event_is_a_plain_dispatchable_class_with_readonly_promoted_properties(string $class, array $properties): void
    {
        $reflection = new ReflectionClass($class);

        $this->assertContains(Dispatchable::class, $reflection->getTraitNames());
        $this->assertContains(SerializesModels::class, $reflection->getTraitNames());
        $this->assertFalse($reflection->getParentClass());

        $parameters = $reflection->getConstructor()->getParameters();
        $this->assertSame(array_keys($properties), array_map(fn ($parameter) => $parameter->getName(), $parameters));

        foreach ($properties as $name => $type) {
            $property = $reflection->getProperty($name);

            $this->assertTrue($property->isPublic(), "{$class}::\${$name} must be public.");
            $this->assertTrue($property->isReadOnly(), "{$class}::\${$name} must be readonly.");
            $this->assertTrue($property->isPromoted(), "{$class}::\${$name} must be promoted.");
            $this->assertSame($type, (string) $property->getType());
        }
    }

    public function test_events_are_dispatched_with_their_payload(): void
    {
        Event::fake();

        $order = Order::factory()->create();
        $payment = Payment::factory()->for($order)->succeeded()->create();
        $lead = Lead::factory()->create();
        $quote = QuoteRequest::factory()->create();

        OrderPlaced::dispatch($order);
        OrderPaid::dispatch($order, $payment);
        OrderStatusChanged::dispatch($order, OrderStatus::Pending, OrderStatus::Confirmed);
        LeadCreated::dispatch($lead);
        QuoteRequested::dispatch($quote);

        Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $event): bool => $event->order->is($order));
        Event::assertDispatched(OrderPaid::class, fn (OrderPaid $event): bool => $event->order->is($order) && $event->payment->is($payment));
        Event::assertDispatched(OrderStatusChanged::class, fn (OrderStatusChanged $event): bool => $event->from === OrderStatus::Pending && $event->to === OrderStatus::Confirmed);
        Event::assertDispatched(LeadCreated::class, fn (LeadCreated $event): bool => $event->lead->is($lead));
        Event::assertDispatched(QuoteRequested::class, fn (QuoteRequested $event): bool => $event->quoteRequest->is($quote));
    }

    public function test_events_survive_queue_serialisation_for_queued_listeners(): void
    {
        $order = Order::factory()->create();
        $payment = Payment::factory()->for($order)->create();
        $lead = Lead::factory()->create();
        $quote = QuoteRequest::factory()->create();

        /** @var OrderPaid $paid */
        $paid = unserialize(serialize(new OrderPaid($order, $payment)));
        $this->assertTrue($paid->order->is($order));
        $this->assertTrue($paid->payment->is($payment));

        /** @var OrderStatusChanged $changed */
        $changed = unserialize(serialize(new OrderStatusChanged($order, OrderStatus::Shipping, OrderStatus::Completed)));
        $this->assertTrue($changed->order->is($order));
        $this->assertSame(OrderStatus::Shipping, $changed->from);
        $this->assertSame(OrderStatus::Completed, $changed->to);

        $this->assertTrue(unserialize(serialize(new OrderPlaced($order)))->order->is($order));
        $this->assertTrue(unserialize(serialize(new LeadCreated($lead)))->lead->is($lead));
        $this->assertTrue(unserialize(serialize(new QuoteRequested($quote)))->quoteRequest->is($quote));

        // The model is stored as an identifier, not as a snapshot of its attributes.
        $this->assertStringNotContainsString($order->customer_name, serialize(new OrderPlaced($order)));
    }
}
