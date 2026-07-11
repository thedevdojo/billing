<?php

namespace Devdojo\Billing\Tests\Support;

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

        return parent::__get($name);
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
