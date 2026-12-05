<?php

namespace App\Payments;

use App\Payments\Contracts\PaymentGateway;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;

class PaymentGatewayResolver
{
    public function __construct(private readonly Container $container) {}

    public function resolve(string $provider): PaymentGateway
    {
        $gateway = config("payments.gateways.{$provider}");

        if (! is_string($gateway) || ! class_exists($gateway)) {
            throw ValidationException::withMessages([
                'provider' => ["The {$provider} payment provider is not configured."],
            ]);
        }

        return $this->container->make($gateway);
    }
}
