<?php

namespace App\Http\Controllers;

use App\Models\HospitalSetting;
use App\Models\User;
use App\Services\LabSearchConsoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LabSearchController extends Controller
{
    public function __construct(
        protected LabSearchConsoleService $searchService
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeLabAccess();
        $hospital = HospitalSetting::current();

        $query = (string) $request->query('q', '');
        $division = (string) $request->query('division', LabSearchConsoleService::DIVISION_QC);
        $qcFocus = (string) $request->query('qc_focus', 'std_readings');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $initialPayload = $this->searchService->search(
            $query,
            $division,
            $dateFrom ? (string) $dateFrom : null,
            $dateTo ? (string) $dateTo : null,
            $qcFocus
        );

        return view('lab.search.index', [
            'hospital' => $hospital,
            'initialPayload' => $initialPayload,
        ]);
    }

    public function query(Request $request): JsonResponse
    {
        $this->authorizeLabAccess();

        $query = (string) $request->query('q', '');
        $division = (string) $request->query('division', LabSearchConsoleService::DIVISION_QC);
        $qcFocus = (string) $request->query('qc_focus', 'std_readings');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $payload = $this->searchService->search(
            $query,
            $division,
            $dateFrom ? (string) $dateFrom : null,
            $dateTo ? (string) $dateTo : null,
            $qcFocus
        );

        return response()->json($payload);
    }

    private function authorizeLabAccess(): User
    {
        /** @var User $user */
        $user = Auth::user();
        if (! $user->canAccessDepartment('laboratory')) {
            abort(403, 'You do not have permission to access the Laboratory Department Search Console.');
        }

        return $user;
    }
}
