<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\ReportService;

class ReportController extends Controller
{
    protected $reportService;

    public function __construct(ReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    public function getVasReport(Request $request)
    {
        $userId = $request->input('user_id', 'All');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $monthWise = $request->input('month_wise', false);

        $report = $this->reportService->getVasReport($userId, $startDate, $endDate, $monthWise);

        return response()->json([
            'status' => 'success',
            'data' => $report
        ]);
    }

    public function getGmReport(Request $request)
    {
        $userId = $request->input('user_id', 'All');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $typeFilter = $request->input('type_filter', 'All');
        $cityFilter = $request->input('city_filter', 'All');
        $packageFilter = $request->input('package_filter', 'All');
        $qWise = $request->input('q_wise', false);
        $abDate = $request->input('ab_date', false);

        $report = $this->reportService->getGmReport($userId, $startDate, $endDate, $typeFilter, $cityFilter, $packageFilter, $qWise, $abDate);

        return response()->json([
            'status' => 'success',
            'data' => $report
        ]);
    }

    public function getBvReport(Request $request)
    {
        $userId = $request->input('user_id', 'All');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $typeFilter = $request->input('type_filter', 'All');

        $report = $this->reportService->getBvReport($userId, $startDate, $endDate, $typeFilter);

        return response()->json([
            'status' => 'success',
            'data' => $report
        ]);
    }
}
