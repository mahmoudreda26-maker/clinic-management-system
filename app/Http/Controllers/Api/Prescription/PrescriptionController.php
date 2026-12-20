<?php

namespace App\Http\Controllers\Api\Prescription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Prescription\StorePrescriptionRequest;
use App\Http\Requests\Prescription\UpdatePrescriptionRequest;
use App\Http\Resources\Prescription\PrescriptionResource;
use App\Http\Traits\ApiResponse;
use App\Services\Prescription\PrescriptionService;
use Illuminate\Http\Request;

class PrescriptionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly PrescriptionService $prescriptionService
    ) {}

    public function store(StorePrescriptionRequest $request, string $consultationId)
    {
        $prescription = $this->prescriptionService->create(
            $request->user(),
            $consultationId,
            $request->validated()['items']
        );

        return $this->success(
            new PrescriptionResource($prescription),
            'Prescription created successfully',
            201
        );
    }

    public function show(Request $request, string $consultationId)
    {
        $prescription = $this->prescriptionService->getForConsultation(
            $request->user(),
            $consultationId
        );

        return $this->success(
            new PrescriptionResource($prescription),
            'Prescription retrieved successfully'
        );
    }

    public function update(UpdatePrescriptionRequest $request, string $prescriptionId)
    {
        $prescription = $this->prescriptionService->update(
            $request->user(),
            $prescriptionId,
            $request->validated()['items']
        );

        return $this->success(
            new PrescriptionResource($prescription),
            'Prescription updated successfully'
        );
    }
}
