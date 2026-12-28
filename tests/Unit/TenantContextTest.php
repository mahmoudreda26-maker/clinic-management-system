<?php

use App\Support\Tenancy\TenantContext;

it('has no clinic before tenant context is set', function (): void {
    $context = new TenantContext();

    expect($context->hasClinic())->toBeFalse();
});

it('stores and returns the clinic id', function (): void {
    $context = new TenantContext();
    $clinicId = '10000000-0000-4000-8000-000000000001';

    $context->setClinicId($clinicId);

    expect($context->hasClinic())->toBeTrue()
        ->and($context->clinicId())->toBe($clinicId);
});

it('throws when clinic id is requested before context initialization', function (): void {
    $context = new TenantContext();

    expect(fn () => $context->clinicId())->toThrow(LogicException::class);
});

it('clears the clinic id when reset is called', function (): void {
    $context = new TenantContext();
    $context->setClinicId('10000000-0000-4000-8000-000000000001');

    $context->reset();

    expect($context->hasClinic())->toBeFalse();
    expect(fn () => $context->clinicId())->toThrow(LogicException::class);
});
