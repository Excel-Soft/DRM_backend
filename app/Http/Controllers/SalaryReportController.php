<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SalaryReportController extends Controller
{
    public function deleteRecord($id)
    {
        try {
            DB::table('webxl_tem_salary_ship')->where('id', $id)->delete();
            return response()->json(['success' => true, 'message' => 'Record deleted successfully']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Failed to delete record']);
        }
    }

    public function getReport(Request $request)
    {
        try {
            $month = $request->input('month');
        $year = $request->input('year');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $startMonth = $request->input('start_month');
        $startYear = $request->input('start_year');
        $endMonth = $request->input('end_month');
        $endYear = $request->input('end_year');
        
        $userId = $request->input('user_id');

        $queryStart = null;
        $queryEnd = null;
        
        // Priority 1: Exact Start / End Dates (from Month Wise DatePickers)
        if ($startDate && $endDate) {
            // startDate might be "2026-06", endDate might be "2026-07"
            if (strlen($startDate) === 7) $startDate .= '-01';
            if (strlen($endDate) === 7) $endDate = Carbon::parse($endDate . '-01')->endOfMonth()->format('Y-m-d');
            
            $queryStart = $startDate;
            $queryEnd = $endDate;
        } 
        // Priority 2: Start/End Month & Year Dropdowns (from View Report)
        else if ($startMonth && $startYear && $endMonth && $endYear) {
            $queryStart = Carbon::create($startYear, $startMonth, 1)->startOfMonth()->format('Y-m-d');
            $queryEnd = Carbon::create($endYear, $endMonth, 1)->endOfMonth()->format('Y-m-d');
        } 
        // Priority 3: Single Month/Year Dropdown
        else if ($month && $year) {
            $queryStart = Carbon::create($year, $month, 1)->startOfMonth()->format('Y-m-d');
            $queryEnd = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d');
        }
        // Fallback: Latest month available in DB
        else {
            $latest = DB::table('webxl_tem_salary_ship')
                ->selectRaw('MONTH(create_date) as month, YEAR(create_date) as year')
                ->orderBy('year', 'desc')
                ->orderBy('month', 'desc')
                ->first();
                
            if ($latest) {
                $month = $latest->month;
                $year = $latest->year;
            } else {
                $currentDate = Carbon::now();
                $month = $currentDate->month;
                $year = $currentDate->year;
            }
            $queryStart = Carbon::create($year, $month, 1)->startOfMonth()->format('Y-m-d');
            $queryEnd = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d');
        }
        $query = DB::table('webxl_tem_salary_ship')
            ->join('webxl_user', 'webxl_tem_salary_ship.user_id', '=', 'webxl_user.user_id')
            ->select('webxl_tem_salary_ship.*', 'webxl_user.name', 'webxl_user.att_id', 'webxl_user.gender', 'webxl_user.branch')
            ->whereDate('webxl_tem_salary_ship.create_date', '>=', $queryStart)
            ->whereDate('webxl_tem_salary_ship.create_date', '<=', $queryEnd);

        if ($userId && $userId !== 'All') {
            $query->where('webxl_tem_salary_ship.user_id', $userId);
        }

        $salaries = $query->orderBy('webxl_user.att_id', 'asc')->get();

        $male = $salaries->where('gender', 'Male')->values();
        $female = $salaries->where('gender', 'Female')->values();
        $both = $salaries->values();
        
        $onlySalary = $male; // Male data without bonus columns in UI
        $onlySalaryLahore = $salaries->where('gender', 'Male')->where('branch', 'Lahore')->values();

        // Donations
        $donations = DB::table('webxl_donation')
            ->orderBy('id', 'desc')
            ->get();
        $totalDonations = $donations->sum('amount');

        // Penalties (legacy logic uses previous month)
        $currentDate = Carbon::create($year, $month, 1);
        $previousMonthDate = $currentDate->copy()->subMonth();
        $penalties = DB::table('webxl_penalty')
            ->join('webxl_user', 'webxl_penalty.user_id', '=', 'webxl_user.user_id')
            ->select('webxl_penalty.*', 'webxl_user.name')
            ->whereMonth('date', $previousMonthDate->month)
            ->whereYear('date', $previousMonthDate->year)
            ->orderBy('webxl_penalty.id', 'desc')
            ->get();
        $totalPenalties = $penalties->sum('amount');

        // Monthly Head Summaries
        $sialkotMale = $salaries->where('branch', 'Sialkot')->where('gender', 'Male')->sum('totalSalary');
        $sialkotFemale = $salaries->where('branch', 'Sialkot')->where('gender', 'Female')->sum('totalSalary');
        $lahoreAll = $salaries->where('branch', 'Lahore')->sum('totalSalary');
        $karachiAll = $salaries->where('branch', 'Karachi')->sum('totalSalary');

        $monthlyHead = [
            ['head' => 'Male Salary Sialkot', 'amount' => round($sialkotMale, 0)],
            ['head' => 'Female Salary Sialkot', 'amount' => round($sialkotFemale, 0)],
            ['head' => 'Lahore Male/Female Salary', 'amount' => round($lahoreAll, 0)],
            ['head' => 'Karachi Male/Female Salary', 'amount' => round($karachiAll, 0)],
            ['head' => 'Donations', 'amount' => $totalDonations],
            ['head' => 'Penalties', 'amount' => $totalPenalties],
            ['head' => 'Total', 'amount' => round($sialkotMale + $sialkotFemale + $lahoreAll + $karachiAll + $totalDonations + $totalPenalties, 0)]
        ];

        $availableMonths = DB::table('webxl_attendance_month')
            ->select('month', 'year')
            ->distinct()
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get();

        $roles = DB::table('webxl_role')->get();
        $users = DB::table('webxl_user')->where('roleId', '!=', 54)->get();

        \Illuminate\Support\Facades\Log::info('SalaryReport success with query params', $request->all());
        return response()->json([
            'success' => true,
            'data' => [
                'currentMonth' => ['month' => $month, 'year' => $year],
                'availableMonths' => $availableMonths,
                'roles' => $roles,
                'users' => $users,
                'male' => $male,
                'female' => $female,
                'both' => $both,
                'onlySalary' => $onlySalary,
                'onlySalaryLahore' => $onlySalaryLahore,
                'donations' => [
                    'records' => $donations,
                    'total' => $totalDonations
                ],
                'penalties' => [
                    'records' => $penalties,
                    'total' => $totalPenalties
                ],
                'monthlyHead' => $monthlyHead
            ]
        ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('SalaryReport exception: ' . $e->getMessage() . ' on line ' . $e->getLine());
            return response()->json([
                'success' => false,
                'message' => 'Exception: ' . $e->getMessage() . ' on line ' . $e->getLine()
            ], 500);
        }
    }

    public function printSlip(Request $request)
    {
        $gender = $request->input('gender');
        $monthStr = $request->input('month');

        if (!$gender || !$monthStr) {
            return response('Missing parameters', 400);
        }

        try {
            $date = Carbon::parse($monthStr . '-01');
            $month = $date->month;
            $year = $date->year;

            $c_m = date('n');
            $c_y = date('Y');
            $last_month = date('m', strtotime("last month"));
            $last_m_d = cal_days_in_month(CAL_GREGORIAN, $last_month, $c_y);

            $users = DB::table('webxl_user')
                ->where('gender', $gender)
                ->get();

            $slipNo = 0;
            $roles = DB::table('webxl_role')->pluck('name', 'id');
            $logoPath = '/Users/apple/drm_update/drmold/assets/images/logoo.jpg';

            $mpdf = new \Mpdf\Mpdf([
                'tempDir' => storage_path('app')
            ]);
            $mpdf->setFooter('|{PAGENO} of {nbpg}|');
            $mpdf->WriteHTML('<style>th { text-align: left; padding-left:5px;}</style>');

            foreach ($users as $userData) {
                $salary = DB::table('webxl_tem_salary_ship')
                    ->where('user_id', $userData->user_id)
                    ->whereMonth('create_date', $month)
                    ->whereYear('create_date', $year)
                    ->first();

                if ($salary) {
                    $unpaidleave = 0;
                    $paidleave = 0;
                    $cutSalary = 0;
                    $leaveCut = 0;

                    $netSalary = $userData->netSalary;
                    $perDaySalary = $netSalary / 30;
                    $perHourSalary = $perDaySalary / 8;
                    $perMinSalary = $perHourSalary / 60;

                    $remainAdvance = DB::table('webxl_addvance_salary')
                        ->where('user_id', $userData->user_id)
                        ->where('status', 'Pending')
                        ->where('manager', 'Approved')
                        ->where('hod', 'Approved')
                        ->sum('remaning');

                    $role = $roles[$userData->roleId] ?? '';
                    $newDate = $userData->joinDate ? date("m-d-Y", strtotime($userData->joinDate)) : '';

                    $cuting = $salary->cuttingMin;
                    $late = number_format((float)$userData->relaxationMin + $cuting);
                    $leave = $salary->leave;

                    if ($leave > 1) {
                        $paidleave = 1;
                        $unpaidleave = $leave - 1;
                        $leaveCut = $perDaySalary * $unpaidleave;
                        $cutSalary = $cutSalary + $leaveCut;
                    }

                    $slipNo++;
                    $tableChunk = '<span align="center" style="font-size:14px; text-align: center;">' . $slipNo . '</span>
                    <table border="1" class="table table-bordered border border-dark mx-auto" style="font-size:11px; margin-bottom:14px; width:1150px; page-break-inside:avoid">
                      <tbody>
                        <tr>
                        <th rowspan="3" colspan="2"><img src="' . $logoPath . '" class="mt-3" alt=""></th>
                          <th colspan="2" align="center">Salary/Wages Advise For the Month</th>
                          <th colspan="2" align="center">Attendence / Leave</th>
                          <th></th>
                          <th align="center">Total Gross Income</th>
                        </tr>
                        <tr>
                          <th>Monthly of Salary</th>
                          <th>' . str_pad($month, 2, '0', STR_PAD_LEFT) . '-05-' . $year . '</th>
                          <th>Days of This Month</th>
                          <th>' . $last_m_d . '</th>
                          <th></th>
                          <th rowspan="2" align="center" style="font-size:12pt;">' . $salary->totalSalary . '</th>
                        </tr>
                        <tr>
                          <th>Date of Salary</th>
                          <th>' . $c_m . '-05-' . $c_y . '</th>
                          <th>Present Days</th>
                          <th>' . $salary->present . '</th>
                          <th></th>
                        </tr>
                        <tr>
                          <th colspan="4">Suit# Third Floor Paris Road OPST SSCI, Sialkot Pakistan</th>
                          <th>Previlee</th>
                          <th>24</th>
                          <th></th>
                          <th align="center">Total Net Salary Wages</th>
                        </tr>
                        <tr>
                          <th>Employee Name</th>
                          <th>' . $userData->name . '</th>
                          <th>Employee Code</th>
                          <th>WXL-' . $userData->att_id . '</th>
                          <th>Casual Leave</th>
                          <th>' . $salary->leave . '</th>
                          <th></th>
                          <th rowspan="2" align="center" style="font-size:12pt;">' . $salary->basicCutting . '</th>
                        </tr>
                        <tr>
                          <th>F/H Name</th>
                          <th>' . $userData->fname . '</th>
                          <th>Designation</th>
                          <th>' . $role . '</th>
                          <th>Sick Leave</th>
                          <th>31</th>
                          <th></th>
                        </tr>
                        <tr>
                          <th>Date Of Joining</th>
                          <th>' . $newDate . '</th>
                          <th>Relasation Mint</th>
                          <th>' . $userData->relaxationMin . '</th>
                          <th>Total Pending Leave</th>
                          <th>' . $salary->pendingLeave . '</th>
                          <th></th>
                          <th rowspan="12" align="center" class="align-middle" style="font-size:12pt;"> Sign.of.Emp</th>
                        </tr>
                        <tr>
                          <th>Rate of Salary/Wages (Per Month)</th>
                          <th>Earning</th>
                          <th colspan="1">Deduction</th>
                          <th colspan="3" align="center">(Commissions.)</th>
                          <th></th>
                        </tr>
                        <tr>
                          <th>Basic Salary</th>
                          <th>' . $userData->basicSalary . '</th>
                          <th>0</th>
                          <th>Late Coming Mins</th>
                          <th>' . $late . '</th>
                          <th>V.A.S</th>
                          <th>' . $salary->vas . '</th>
                        </tr>
                        <tr>
                          <th>Daily Allowance</th>
                          <th>' . $userData->dailyAll . '</th>
                          <th>0</th>
                          <th>Cutting Mins</th>
                          <th>' . $salary->cuttingMin . '</th>
                          <th>3 Month Alibaba</th>
                          <th>' . $salary->alibaba . '</th>
                        </tr>
                        <tr>
                          <th>Conveyance Allowance</th>
                          <th>' . $userData->conveyanceAll . '</th>
                          <th>0</th>
                          <th>Absent</th>
                          <th>' . $salary->leave . '</th>
                          <th>Alibaba Award</th>
                          <th>' . $salary->alibaba . '</th>
                        </tr>
                        <tr>
                          <th>Punctuality Allowance</th>
                          <th>0</th>
                          <th>0</th>
                          <th>Absent RS.</th>
                          <th>' . round($leaveCut, 2) . '</th>
                          <th>P.Com</th>
                          <th>' . $salary->projectCommission . ' + ' . $salary->commission3 . '</th>
                        </tr>
                        <tr>
                          <th>Time Allowance</th>
                          <th>0</th>
                          <th>0</th>
                          <th>Advance Rmaining(S)</th>
                          <th>' . $remainAdvance . '</th>
                          <th>Award</th>
                          <th>' . $salary->reward . '</th>
                        </tr>
                        <tr>
                          <th>Mobile Allowance</th>
                          <th>' . $userData->mobileAll . '</th>
                          <th>0</th>
                          <th>Planty</th>
                          <th>' . $salary->penalty . '</th>
                          <th>P.P.P.Com</th>
                          <th>' . $salary->pppcommission . '</th>
                        </tr>
                        <tr>
                          <th>Admin Allowance</th>
                          <th>' . $userData->adminAll . '</th>
                          <th>0</th>
                          <th>Paid Holidays</th>
                          <th>' . $salary->cus_paid_leave . '</th>
                          <th>P.Com</th>
                          <th>' . $salary->postingCommission . '</th>
                        </tr>
                        <tr>
                          <th>Gross Salary</th>
                          <th>' . $salary->grossSalary . '</th>
                          <th>0</th>
                          <th>Unpaid Holidays</th>
                          <th>' . $salary->cus_unpaid_leave . '</th>
                          <th>Over Time</th>
                          <th>' . $salary->overtimemin . '</th>
                        </tr>
                        <tr>
                          <th>Total Gross Income</th>
                          <th>' . $salary->totalSalary . '</th>
                          <th>0</th>
                          <th>Total Deduction</th>
                          <th>' . $salary->tcutting . '</th>
                          <th>Over Time Rs.</th>
                          <th>' . $salary->overtimers . '</th>
                        </tr>
                      </tbody>
                    </table> ';
                    $mpdf->WriteHTML($tableChunk);
                }
            }

            if ($slipNo === 0) {
                return response('No records found for the selected gender and month.', 404);
            }

            $file = $gender . '_Month_' . str_pad($month, 2, '0', STR_PAD_LEFT) . '_slip.pdf';
            
            return response($mpdf->Output($file, 'S'))
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="' . $file . '"');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Print Slip Error: ' . $e->getMessage());
            return response('Error generating PDF: ' . $e->getMessage(), 500);
        }
    }
}
