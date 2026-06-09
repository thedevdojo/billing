<?php

it('boots the billing service provider and merges config', function () {
    expect(config('devdojo.billing.settings.billing_provider'))->toBe('stripe');
    expect(config('devdojo.billing.style.color'))->toBe('blue');
    expect(config('devdojo.billing.settings.default_role'))->toBe('registered');
});
