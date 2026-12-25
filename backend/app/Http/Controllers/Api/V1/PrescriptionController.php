<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PrescriptionRequest;
use App\Http\Resources\PrescriptionResource;
use App\Models\Customer;
use App\Services\StaffAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in customer's own prescriptions. Photos live on the private disk and only the owner (here) or an
 * authorized reviewer (panel, audited) can read them. Values and images are never logged.
 */
class PrescriptionController extends Controller
{
    public const MAX_PER_CUSTOMER = 20;

    public function index(Request $request): JsonResponse
    {
        $items = $this->customer($request)->prescriptions()->with('reviews')->latest('id')->get();

        return response()->json(['data' => PrescriptionResource::collection($items)->resolve($request)]);
    }

    public function store(PrescriptionRequest $request): JsonResponse
    {
        $customer = $this->customer($request);

        if ($customer->prescriptions()->count() >= self::MAX_PER_CUSTOMER) {
            throw ValidationException::withMessages(['image' => 'وصلت للحد الأقصى من الوصفات، احذف وصفة قديمة أولًا.']);
        }

        $values = $request->filled(['right', 'left'])
            ? ['right' => $this->eye($request->input('right')), 'left' => $this->eye($request->input('left')), 'pd' => $request->filled('pd') ? (float) $request->input('pd') : null]
            : null;

        $prescription = $customer->prescriptions()->create([
            'label' => $request->validated('label'),
            'values' => $values,
            'image_path' => $request->file('image')?->store('prescriptions', 'local'),
            'status' => 'pending',
            'consented_at' => now(),
        ]);
        app(StaffAlerts::class)->prescriptionSubmitted($prescription);

        return response()->json(['data' => (new PrescriptionResource($prescription->load('reviews')))->resolve($request)], 201);
    }

    public function destroy(Request $request, int $prescription): JsonResponse
    {
        $record = $this->customer($request)->prescriptions()->findOrFail($prescription);

        // The order keeps its own frozen copy of the values, so deleting here never changes an order.
        if ($record->image_path) {
            Storage::disk('local')->delete($record->image_path);
        }
        $record->delete();

        return response()->json(null, 204);
    }

    public function image(Request $request, int $prescription): StreamedResponse
    {
        $record = $this->customer($request)->prescriptions()->findOrFail($prescription);

        abort_unless($record->image_path && Storage::disk('local')->exists($record->image_path), 404);

        return Storage::disk('local')->response($record->image_path, null, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * @param  array<string, mixed>  $eye
     * @return array{sph: float, cyl: float|null, axis: int|null, add: float|null}
     */
    private function eye(array $eye): array
    {
        return [
            'sph' => (float) $eye['sph'],
            'cyl' => isset($eye['cyl']) ? (float) $eye['cyl'] : null,
            'axis' => isset($eye['axis']) ? (int) $eye['axis'] : null,
            'add' => isset($eye['add']) ? (float) $eye['add'] : null,
        ];
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
