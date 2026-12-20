<?php

namespace App\Http\Controllers\Api\Consultation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Consultation\StoreConsultationRequest;
use App\Http\Requests\Consultation\UpdateConsultationRequest;
use App\Http\Resources\Consultation\ConsultationResource;
use App\Http\Traits\ApiResponse;
use App\Services\Consultation\ConsultationService;
use Illuminate\Http\Request;

class ConsultationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ConsultationService $consultationService
    ) {}

    public function store(StoreConsultationRequest $request)
    {
        $consultation = $this->consultationService->create(
            $request->user(),
            $request->validated()
        );

        return $this->success(
            new ConsultationResource($consultation),
            'Consultation created successfully',
            201
        );
    }

    public function show(Request $request, string $consultationId)
    {
        $consultation = $this->consultationService->getForDoctor(
            $request->user(),
            $consultationId
        );

        return $this->success(
            new ConsultationResource($consultation),
            'Consultation retrieved successfully'
        );
    }

    public function update(UpdateConsultationRequest $request, string $consultationId)
    {
        $consultation = $this->consultationService->update(
            $request->user(),
            $consultationId,
            $request->validated()
        );

        return $this->success(
            new ConsultationResource($consultation),
            'Consultation updated successfully'
        );
    }

    public function complete(Request $request, string $consultationId)
    {
        $consultation = $this->consultationService->complete(
            $request->user(),
            $consultationId
        );

        return $this->success(
            new ConsultationResource($consultation),
            'Consultation completed successfully'
        );
    }

}
