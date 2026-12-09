<?php

namespace Devdojo\Billing\Tests\Support;

use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

/**
 * Container-bindable StripeClient double: records every call and returns
 * canned objects, so checkout and webhook fulfillment are testable without
 * a network. Only the services the package touches are faked.
 */
class FakeStripeClient extends StripeClient
{
    /** @var array<int, array{service: string, method: string, params: mixed}> */
    public array $calls = [];

    public ?object $sessionToCreate = null;

    public ?object $sessionToRetrieve = null;

    /** @var array<int, object> */
    public array $invoiceList = [];

    public function __construct()
    {
        parent::__construct('sk_test_fake');

        $this->sessionToCreate = (object) ['url' => 'https://checkout.stripe.test/session/cs_123'];
    }

    #[\ReturnTypeWillChange]
    public function __get($name)
    {
        $fake = $this;

        if ($name === 'checkout') {
            return new class($fake)
            {
                public object $sessions;

                public function __construct(FakeStripeClient $fake)
                {
                    $this->sessions = new class($fake)
                    {
                        public function __construct(protected FakeStripeClient $fake) {}

                        public function create(array $params): object
                        {
                            $this->fake->calls[] = ['service' => 'checkout.sessions', 'method' => 'create', 'params' => $params];

                            return $this->fake->sessionToCreate;
                        }

                        public function retrieve(string $id): object
                        {
                            $this->fake->calls[] = ['service' => 'checkout.sessions', 'method' => 'retrieve', 'params' => $id];

                            return $this->fake->sessionToRetrieve;
                        }
                    };
                }
            };
        }

        if ($name === 'invoices') {
            return new class($fake)
            {
                public function __construct(protected FakeStripeClient $fake) {}

                public function all(array $params): array
                {
                    $this->fake->calls[] = ['service' => 'invoices', 'method' => 'all', 'params' => $params];

                    return $this->fake->invoiceList;
                }
            };
        }

        if ($name === 'billingPortal') {
            return new class($fake)
            {
                public object $sessions;

                public object $configurations;

                public function __construct(FakeStripeClient $fake)
                {
                    $this->sessions = new FakeStripeService($fake, 'billingPortal.sessions');
                    $this->configurations = new FakeStripeService($fake, 'billingPortal.configurations');
                }
            };
        }

        if (in_array($name, ['prices', 'subscriptions'], true)) {
            return new FakeStripeService($fake, $name);
        }

        return parent::__get($name);
    }

    /** Portal configurations already on the account, as Stripe lists them. */
    public array $portalConfigurations = [];

    /** @var array<string, object> Prices by id, for prices->retrieve. */
    public array $stripePrices = [];

    /** @var array<string, object> Subscriptions by id, for subscriptions->retrieve. */
    public array $stripeSubscriptions = [];

    /** When set, billing portal sessions with flow_data throw like Stripe does. */
    public bool $rejectFlows = false;

    /** Every recorded call's params for service.method, in order. */
    public function allCallParams(string $service, string $method): array
    {
        return array_values(array_map(fn ($call) => $call['params'], array_filter(
            $this->calls,
            fn ($call) => $call['service'] === $service && $call['method'] === $method,
        )));
    }

    /** The params of the first recorded call matching service.method. */
    public function callParams(string $service, string $method): mixed
    {
        foreach ($this->calls as $call) {
            if ($call['service'] === $service && $call['method'] === $method) {
                return $call['params'];
            }
        }

        return null;
    }
}

/** One faked Stripe service: records calls, answers from the fake's state. */
class FakeStripeService
{
    public function __construct(protected FakeStripeClient $fake, protected string $service) {}

    public function __call(string $method, array $args): object
    {
        $this->fake->calls[] = ['service' => $this->service, 'method' => $method, 'params' => $args];

        return match ("{$this->service}.{$method}") {
            'billingPortal.sessions.create' => $this->createSession($args[0]),
            'billingPortal.configurations.all' => (object) ['data' => $this->fake->portalConfigurations],
            'billingPortal.configurations.create' => (object) ['id' => 'bpc_created'],
            'billingPortal.configurations.update' => (object) ['id' => $args[0]],
            'prices.retrieve' => $this->fake->stripePrices[$args[0]],
            'subscriptions.retrieve' => $this->fake->stripeSubscriptions[$args[0]],
        };
    }

    protected function createSession(array $params): object
    {
        if ($this->fake->rejectFlows && isset($params['flow_data'])) {
            throw InvalidRequestException::factory('This subscription cannot be updated.');
        }

        return (object) ['url' => 'https://billing.stripe.test/p/session/'.($params['flow_data']['type'] ?? 'home')];
    }
}
