<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\ZktAttendanceService;

class ZktAttendanceController extends Controller
{
    protected $attendanceService;

    public function __construct(ZktAttendanceService $attendanceService)
    {
        $this->attendanceService = $attendanceService;
    }

    public function getIndex(Request $request)
    {
        try {
            $data = $this->attendanceService->getGroupedAttendanceData();
            return response()->json([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error fetching attendance data: ' . $e->getMessage()
            ], 500);
        }
    }

    public function toggleAutoSetting(Request $request)
    {
        try {
            $status = $request->input('status', 0);
            $message = $this->attendanceService->toggleAutoSetting($status);
            
            return response()->json([
                'success' => true,
                'message' => $message
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error toggling setting: ' . $e->getMessage()
            ], 500);
        }
    }

    public function processAttendance(Request $request)
    {
        try {
            $result = $this->attendanceService->processAttendance();
            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Processing failed: ' . $e->getMessage()
            ], 500);
        }
    }
}
