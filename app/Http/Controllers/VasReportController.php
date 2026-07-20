<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\VasReportService;
use Carbon\Carbon;

class VasReportController extends Controller
{
    protected $vasService;

    public function __construct(VasReportService $vasService)
    {
        $this->vasService = $vasService;
    }

    /**
     * Get all users grouped by their roles for the HOD dropdown.
     */
    public function getUsers()
    {
        // 14, 32, 48 are typically admin/HOD roles in the old system.
        // We'll return all users grouped by role name.
        $roles = DB::table('webxl_role')->get();
        $users = DB::table('webxl_user')->get();

        $groupedUsers = [];
        foreach ($roles as $role) {
            $roleUsers = [];
            foreach ($users as $user) {
                if ($user->roleId) {
                    $userRoles = explode(',', $user->roleId);
                    if (in_array($role->id, $userRoles)) {
                        $roleUsers[] = [
                            'user_id' => $user->user_id,
                            'name' => $user->name,
                        ];
                    }
                }
            }
            if (!empty($roleUsers)) {
                $groupedUsers[] = [
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                    'users' => $roleUsers
                ];
            }
        }

        return response()->json($groupedUsers);
    }

    /**
     * Main endpoint to generate the VAS Report based on input criteria.
     */
    public function getReport(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date',
        ]);

        $userId = $request->input('user_id');
        $isMonthWise = filter_var($request->input('month_wise', false), FILTER_VALIDATE_BOOLEAN);
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if ($userId === 'All') {
            return $this->renderAllUsers($startDate, $endDate);
        } elseif ($isMonthWise && $userId) {
            return $this->renderMonthWise($userId, $startDate, $endDate);
        } elseif ($userId) {
            return $this->renderSingleUser($userId, $startDate, $endDate);
        }

        return response()->json(['success' => false, 'message' => 'Invalid parameters'], 400);
    }

    private function renderAllUsers($startDate, $endDate)
    {
        // Fetch all distinct users
        $users = DB::table('webxl_user')->select('user_id', 'roleId', 'name')->groupBy('user_id')->get();
        $records = [];
        $totals = [
            'totalAmount' => 0,
            'perReward' => 0,
            'comm' => 0,
            'finalComm' => 0,
        ];

        foreach ($users as $u) {
            $totalAmount = $this->vasService->getUserMonthlyVas($u->user_id, $startDate, $endDate);
            if ($totalAmount <= 0) continue;

            $targets = $this->vasService->getUserVasTargets($u->user_id, $startDate, $endDate);
            
            foreach ($targets as $list) {
                if ($totalAmount >= $list->price) {
                    $comm = round(($list->conversion / 100) * $totalAmount, 0);
                    $finalcomm = $list->reward + $comm;

                    $totals['totalAmount'] += $totalAmount;
                    $totals['perReward'] += $list->reward;
                    $totals['comm'] += $comm;
                    $totals['finalComm'] += $finalcomm;

                    // Team logic
                    $teamUsers = $this->vasService->getTeamVas($u->user_id, $startDate, $endDate);
                    $teamTotalAmount = 0;
                    foreach ($teamUsers as $tu) {
                        $teamTotalAmount += $tu->total_amount;
                    }
                    $conversionTeam = 5;
                    $commTeam = round(($conversionTeam / 100) * $teamTotalAmount, 0);

                    // Check if verified
                    $vasMonth = Carbon::parse($startDate)->format('m');
                    $vasYear = Carbon::parse($startDate)->format('Y');

                    $isVasVerified = DB::table('webxl_vas_comm_final')
                        ->where('user_id', $u->user_id)
                        ->where('comm_type', 'Vas')
                        ->where('comm_month', $vasMonth)
                        ->where('comm_year', $vasYear)
                        ->where('hod_status', 'Approved')
                        ->exists();

                    $isTeamVerified = DB::table('webxl_vas_comm_final')
                        ->where('user_id', $u->user_id)
                        ->where('comm_type', 'Team-Vas')
                        ->where('comm_month', $vasMonth)
                        ->where('comm_year', $vasYear)
                        ->where('hod_status', 'Approved')
                        ->exists();

                    // Invoice Details
                    $invoices = DB::table('webxl_payments as p')
                        ->leftJoin('webxl_invoice as i', function ($join) {
                            $join->on('p.com_id', '=', 'i.com_id')
                                 ->on('p.invoice_id', '=', 'i.invoice_id');
                        })
                        ->leftJoin('webxl_invoice_item_pay as ip', 'p.invoice_id', '=', 'ip.invoice_id')
                        ->where('i.user_id', $u->user_id)
                        ->whereDate('p.create_date', '>=', $startDate)
                        ->whereDate('p.create_date', '<=', $endDate)
                        ->orderBy('p.create_date', 'desc')
                        ->select('p.invoice_id', 'p.com_id', 'i.cname', 'p.amount', 'ip.item', 'ip.pay', 'ip.method', 'p.create_date')
                        ->get();

                    // Duplicate logic (simplified for frontend to render)
                    $duplicates = DB::table('webxl_vas_comm_final as w')
                        ->join(DB::raw('(SELECT user_id, comm_month, comm_year FROM webxl_vas_comm_final GROUP BY user_id, comm_month, comm_year HAVING COUNT(*) > 1) as dup'), function($join) {
                            $join->on('w.user_id', '=', 'dup.user_id')
                                 ->on('w.comm_month', '=', 'dup.comm_month')
                                 ->on('w.comm_year', '=', 'dup.comm_year');
                        })
                        ->where('w.user_id', $u->user_id)
                        ->get();

                    $records[] = [
                        'user_id' => $u->user_id,
                        'name' => $u->name,
                        'totalAmount' => $totalAmount,
                        'conversion' => $list->conversion,
                        'reward' => $list->reward,
                        'comm' => $comm,
                        'finalComm' => $finalcomm,
                        'team' => [
                            'users' => $teamUsers,
                            'totalAmount' => $teamTotalAmount,
                            'conversion' => $conversionTeam,
                            'comm' => $commTeam,
                            'isVerified' => $isTeamVerified
                        ],
                        'invoices' => $invoices,
                        'duplicates' => $duplicates,
                        'isVerified' => $isVasVerified,
                        'vasMonth' => $vasMonth,
                        'vasYear' => $vasYear
                    ];
                    break;
                }
            }
        }

        return response()->json([
            'success' => true,
            'view_type' => 'All',
            'records' => $records,
            'totals' => $totals
        ]);
    }

    private function renderMonthWise($userId, $startDate, $endDate)
    {
        $months = $this->vasService->getMonthsBetweenDates($startDate, $endDate);
        $records = [];
        $totals = [
            'totalAmount' => 0,
            'perReward' => 0,
            'comm' => 0,
            'finalComm' => 0,
        ];

        $startDay = Carbon::parse($startDate)->format('d');
        $endDay = Carbon::parse($endDate)->format('d');
        $user = DB::table('webxl_user')->where('user_id', $userId)->first();
        $userName = $user ? $user->name : 'Unknown';

        foreach ($months as $month) {
            $monthStart = $month . '-' . $startDay;
            $monthEnd = $month . '-' . $endDay;

            $totalAmount = $this->vasService->getUserMonthlyVas($userId, $monthStart, $monthEnd);
            if ($totalAmount <= 0) continue;

            $targets = $this->vasService->getUserVasTargets($userId, $monthStart, $monthEnd);
            
            foreach ($targets as $list) {
                if ($totalAmount >= $list->price && $totalAmount <= $list->max_amount) {
                    $comm = round(($list->conversion / 100) * $totalAmount, 0);
                    $finalcomm = $list->reward + $comm;

                    $totals['totalAmount'] += $totalAmount;
                    $totals['perReward'] += $list->reward;
                    $totals['comm'] += $comm;
                    $totals['finalComm'] += $finalcomm;

                    $records[] = [
                        'dateRange' => $monthStart . ' To ' . $monthEnd,
                        'name' => $userName,
                        'totalAmount' => $totalAmount,
                        'conversion' => $list->conversion,
                        'reward' => $list->reward,
                        'comm' => $comm,
                        'finalComm' => $finalcomm,
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'view_type' => 'MonthWise',
            'records' => $records,
            'totals' => $totals,
            // You can add AllDuePaymentsPendingByUserByDate logic if needed
            'due_pending' => 0 
        ]);
    }

    private function renderSingleUser($userId, $startDate, $endDate)
    {
        $payments = DB::table('webxl_payments as p')
            ->join('webxl_invoice as i', function($join) {
                $join->on('p.com_id', '=', 'i.com_id')
                     ->on('p.invoice_id', '=', 'i.invoice_id');
            })
            ->where('i.user_id', $userId)
            ->whereDate('p.create_date', '>=', $startDate)
            ->whereDate('p.create_date', '<=', $endDate)
            ->orderBy('p.id', 'desc')
            ->select('p.id', 'i.cname as company_name', 'p.amount', 'p.method', 'i.domain_renewal', 'p.create_date')
            ->get();

        $records = [];
        $totalAmount = 0;
        foreach ($payments as $pay) {
            $domain_renewal = $pay->domain_renewal == 0 ? 'New' : 'Renewal';
            $amount = $pay->domain_renewal == 0 ? $pay->amount : 0;
            
            $totalAmount += $amount;
            $records[] = [
                'company_name' => $pay->company_name,
                'amount' => $amount,
                'method' => $pay->method,
                'status' => $domain_renewal,
                'date' => $pay->create_date,
            ];
        }

        // Slab calculation
        $vasMonth = Carbon::parse($startDate)->format('m');
        $vasYear = Carbon::parse($startDate)->format('Y');

        $existingComm = DB::table('webxl_vas_comm_final')
            ->where('user_id', $userId)
            ->where('comm_type', 'Vas')
            ->where('comm_month', $vasMonth)
            ->where('comm_year', $vasYear)
            ->orderBy('id', 'desc')
            ->first();

        $conversion = 0;
        $reward = 0;
        $comm = 0;
        $finalcomm = 0;
        $statusMsg = '';

        if ($existingComm) {
            $totalAmount = $existingComm->total_amount;
            $conversion = $existingComm->per;
            $comm = $existingComm->comm;
            $reward = $existingComm->reward;
            $finalcomm = $existingComm->final_pay_amount;

            if ($existingComm->hod_status == 'Approved' && $existingComm->user_status == 'Pending') {
                $statusMsg = 'Needs Verification';
            } elseif ($existingComm->hod_status == 'Approved' && $existingComm->user_status == 'Verified') {
                $statusMsg = 'Already Created';
            } else {
                $statusMsg = 'Not Created By Hod';
            }
        } else {
            $targets = $this->vasService->getUserVasTargets($userId, $startDate, $endDate);
            $matched = null;
            foreach ($targets as $list) {
                if ($totalAmount >= $list->price && $totalAmount <= $list->max_amount) {
                    $matched = $list;
                    break;
                }
            }
            if ($matched) {
                $conversion = $matched->conversion;
                $reward = $matched->reward;
                $comm = round(($conversion / 100) * $totalAmount, 0);
                $finalcomm = $reward + $comm;
                $statusMsg = 'Not Created By Hod';
            } else {
                $statusMsg = 'No slab matched';
            }
        }

        // Team Calculation
        $teamUsers = $this->vasService->getTeamVas($userId, $startDate, $endDate);
        $teamTotalAmount = 0;
        foreach ($teamUsers as $tu) {
            $teamTotalAmount += $tu->total_amount;
        }
        $conversionTeam = 3;
        $commTeam = round(($conversionTeam / 100) * $teamTotalAmount, 0);

        $teamCommStatus = '';
        $existingTeamComm = DB::table('webxl_vas_comm_final')
            ->where('user_id', $userId)
            ->where('comm_type', 'Team-Vas')
            ->where('comm_month', $vasMonth)
            ->where('comm_year', $vasYear)
            ->orderBy('id', 'desc')
            ->first();

        if ($existingTeamComm && $existingTeamComm->hod_status == 'Approved' && $existingTeamComm->user_status == 'Pending') {
            $teamCommStatus = 'Needs Verification';
        } elseif ($existingTeamComm && $existingTeamComm->hod_status == 'Approved' && $existingTeamComm->user_status == 'Verified') {
            $teamCommStatus = 'Already Created';
        } else {
            $teamCommStatus = 'Not Created By Hod';
        }

        return response()->json([
            'success' => true,
            'view_type' => 'Single',
            'records' => $records,
            'summary' => [
                'totalAmount' => $totalAmount,
                'conversion' => $conversion,
                'reward' => $reward,
                'comm' => $comm,
                'finalcomm' => $finalcomm,
                'statusMsg' => $statusMsg,
                'vasMonth' => $vasMonth,
                'vasYear' => $vasYear
            ],
            'team' => [
                'users' => $teamUsers,
                'totalAmount' => $teamTotalAmount,
                'conversion' => $conversionTeam,
                'comm' => $commTeam,
                'statusMsg' => $teamCommStatus
            ]
        ]);
    }

    public function verifyCommission(Request $request)
    {
        $request->validate([
            'user_id' => 'required',
            'comm_type' => 'required|in:Vas,Team-Vas',
            'totalAmount' => 'required|numeric',
            'perValue' => 'required|numeric',
            'comm' => 'required|numeric',
            'reward' => 'required|numeric',
            'finalComm' => 'required|numeric',
            'month' => 'required|numeric',
            'year' => 'required|numeric',
        ]);

        $userId = $request->input('user_id');
        $commType = $request->input('comm_type');
        $datetime = Carbon::now();

        // This assumes the API is hit by an HOD/Admin (Roles 14, 32, 48 in old system)
        // In the old system it inserts a new row if HOD, or updates if it's the user verifying it.
        // We will mimic the "Create and Approve by HOD" flow since this is the HOD dashboard.

        DB::table('webxl_vas_comm_final')->insert([
            'user_id' => $userId,
            'comm_type' => $commType,
            'total_amount' => $request->input('totalAmount'),
            'per' => $request->input('perValue'),
            'comm' => $request->input('comm'),
            'reward' => $request->input('reward'),
            'final_pay_amount' => $request->input('finalComm'),
            'user_status' => 'Pending', // Awaiting user to verify their end maybe?
            'manager_approve' => 'Approved', // Since HOD is making it
            'comm_month' => str_pad($request->input('month'), 2, '0', STR_PAD_LEFT),
            'comm_year' => $request->input('year'),
            'hod_status' => 'Approved',
            'hod_satatus_date' => $datetime,
            'account_pay_status' => 'Pending'
        ]);

        return response()->json(['success' => true, 'message' => 'Commission verified and saved successfully.']);
    }
}
