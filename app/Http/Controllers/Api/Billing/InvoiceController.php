<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Invoice\StoreInvoiceRequest;
use App\Http\Resources\Invoice\InvoiceResource;
use App\Http\Traits\ApiResponse;
use App\Services\Billing\InvoiceService;

class InvoiceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly InvoiceService $invoiceService) {}


    public function index()
    {
        $invoices = $this->invoiceService->getAll();

        return $this->success(
            InvoiceResource::collection($invoices),
            'Invoices retrieved successfully'
        );
    }

    public function store(StoreInvoiceRequest $request)
    {
        $invoice = $this->invoiceService->create($request->validated()['appointment_id']);

        return $this->success(
            new InvoiceResource($invoice),
            'Invoice created successfully',
            201
        );
    }
}
