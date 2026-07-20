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

    public function verifyBvReport(Request $request)
    {
        $userId = $request->input('user_id');
        $reward = $request->input('reward', 0);
        $rewardComment = $request->input('rewardcomment', '');
        $commType = $request->input('comm_type', 'Ab');
        $month = $request->input('comm_month');
        $year = $request->input('comm_year');
        $finalPayAmount = $request->input('final_pay_amount', 0);
        
        $data = [
            'user_id' => $userId,
            'comm_type' => $commType,
            'target' => $request->input('target', 0),
            'total_amount' => $request->input('total_amount', 0),
            'per' => $request->input('per', 0),
            'comm' => $request->input('comm', 0),
            'reward' => $reward,
            'team_reward' => $request->input('team_reward', 0),
            'final_pay_amount' => $finalPayAmount,
            'user_status' => 'Pending',
            'hod_status' => 'Approved',
            'comm_month' => $month,
            'comm_year' => $year,
            'rewardcomment' => $rewardComment,
            'create_at' => date('Y-m-d H:i:s')
        ];

        \DB::table('webxl_vas_comm_final')->insert($data);

        return response()->json([
            'status' => 'success',
            'message' => 'Commission verified successfully'
        ]);
    }
}
