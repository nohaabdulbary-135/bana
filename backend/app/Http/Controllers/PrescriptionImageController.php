<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Prescription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Prescription photo for a staff reviewer. Only the assigned doctor or a reviewer of everything may open it,
 * and every opening is written to the audit log (SRS §4).
 */
class PrescriptionImageController extends Controller
{
    public function __invoke(Request $request, Prescription $prescription): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user && $user->canReviewPrescription($prescription), 403);
        abort_unless($prescription->image_path && Storage::disk('local')->exists($prescription->image_path), 404);

        AuditLog::record('prescription.image_viewed', $prescription, $user);

        return Storage::disk('local')->response($prescription->image_path, null, ['Cache-Control' => 'private, no-store']);
    }
}
