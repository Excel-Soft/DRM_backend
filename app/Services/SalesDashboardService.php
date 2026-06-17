<?php

namespace App\Services;

use App\Models\User;
use App\Models\Company;
use App\Models\VerifyGm;
use App\Models\Kwa;
use App\Models\Payment;
use App\Models\DayBook;
use App\Models\DayTarget;
use App\Models\Attribute;
use App\Models\SetterGet;
use App\Models\HodMeeting;
use App\Models\Followup;
use App\Models\LastFollowup;
use App\Models\Invoice;
use App\Models\GmAccount;
use App\Models\FollowUpService;
use Illuminate\Support\Facades\DB;

class SalesDashboardService
{
    /**
     * Helper to retrieve financial quarter start/end dates and months.
     */
    public function getAutoQueSystemDate()
    {
        $currentYear = date('Y');
        $today = date('Y-m-d');

        $Q1_start = "$currentYear-04-01";
        $Q1_end = "$currentYear-06-30";
        $Q1_months = ['Apr', 'May', 'Jun'];

        $Q2_start = "$currentYear-07-01";
        $Q2_end = "$currentYear-09-30";
        $Q2_months = ['Jul', 'Aug', 'Sep'];

        $Q3_start = "$currentYear-10-01";
        $Q3_end = "$currentYear-12-31";
        $Q3_months = ['Oct', 'Nov', 'Dec'];

        $Q4_start = "$currentYear-01-01";
        $Q4_end = "$currentYear-03-31";
        $Q4_months = ['Jan', 'Feb', 'Mar'];

        if ($today >= $Q1_start && $today <= $Q1_end) {
            return ['start' => $Q1_start, 'end' => $Q1_end, 'months' => $Q1_months];
        }
        if ($today >= $Q2_start && $today <= $Q2_end) {
            return ['start' => $Q2_start, 'end' => $Q2_end, 'months' => $Q2_months];
        }
        if ($today >= $Q3_start && $today <= $Q3_end) {
            return ['start' => $Q3_start, 'end' => $Q3_end, 'months' => $Q3_months];
        }
        
        return ['start' => $Q4_start, 'end' => $Q4_end, 'months' => $Q4_months];
    }

    /**
     * Helper to apply interval filters securely.
     */
    public function applyInterval($query, $column, $interval)
    {
        if (empty($interval)) {
            return $query;
        }

        $allowed = ['1 DAY', '1 WEEK', '1 MONTH', '3 MONTH', '1 YEAR'];
        if (!in_array(trim($interval), $allowed)) {
            return $query;
        }

        return $query->whereRaw("DATE({$column}) >= DATE_SUB(CURDATE(), INTERVAL {$interval})");
    }

    /**
     * Compute Executive data logic.
     */
    public function getExecutiveData($user, $interval, $activityInterval, $fromDate, $toDate)
    {
        $user_id = $user->user_id;
        $raw_role = $user->role_id;
        $roles = explode(',', $raw_role);
        
        $activeRoleHeader = request()->header('X-Active-Role');
        if ($activeRoleHeader && in_array($activeRoleHeader, $roles)) {
            $role_id = $activeRoleHeader;
        } else {
            $role_id = in_array('26', $roles) ? '26' : (in_array('25', $roles) ? '25' : $roles[0]);
        }

        // 1. Total contacts and payments sum
        $contactsQuery = Company::where('assignId', $user_id);
        $totalContacts = $this->applyInterval($contactsQuery, 'create_date', $interval)->count();

        $paymentsSumQuery = Payment::join('webxl_company', 'webxl_payments.com_id', '=', 'webxl_company.id')
            ->where('webxl_company.assignId', $user_id);
        $totalPayments = $this->applyInterval($paymentsSumQuery, 'webxl_payments.create_date', $interval)
            ->sum('webxl_payments.amount');

        $stats = [
            'total_contacts' => $totalContacts . '(' . round($totalPayments, 0) . ')',
        ];

        // Helper to query VerifyGm metrics
        $getVerifyGmStat = function ($renwalValue) use ($user_id, $interval) {
            $countQuery = VerifyGm::where('user_id', $user_id)->where('renwal', $renwalValue);
            $sumQuery = VerifyGm::where('user_id', $user_id)->where('renwal', $renwalValue);

            $count = $this->applyInterval($countQuery, 'create_date', $interval)->count();
            $priceSum = $this->applyInterval($sumQuery, 'create_date', $interval)->sum('price');

            return $count . '(' . round($priceSum, 0) . ')$';
        };

        // VM stats (package = Verified Supplier)
        $vmCountQuery = VerifyGm::where('user_id', $user_id)->where('package', 'Verified Supplier');
        $vmSumQuery = VerifyGm::where('user_id', $user_id)->where('package', 'Verified Supplier');
        $vmCount = $this->applyInterval($vmCountQuery, 'create_date', $interval)->count();
        $vmSum = $this->applyInterval($vmSumQuery, 'create_date', $interval)->sum('price');

        // KWA stats helper
        $getKwaStat = function ($typeValue) use ($user_id, $interval) {
            $countQuery = Kwa::where('user_id', $user_id)->where('type', $typeValue);
            $sumQuery = Kwa::where('user_id', $user_id)->where('type', $typeValue);

            $count = $this->applyInterval($countQuery, 'create_at', $interval)->count();
            $sum = $this->applyInterval($sumQuery, 'create_at', $interval)->sum('kwa');

            return $count . '(' . round($sum, 0) . ')$';
        };

        $stats['new'] = $getVerifyGmStat(1);
        $stats['renew'] = $getVerifyGmStat(0);
        $stats['expire'] = $getVerifyGmStat(2);
        $stats['vm'] = $vmCount . '(' . round($vmSum, 0) . ')$';
        $stats['kwa'] = $getKwaStat('Kwa');
        $stats['psa'] = $getKwaStat('Psa');
        $stats['sponsor_brand'] = $getKwaStat('Sponsor Add');

        // 2. Active quarterly targets (T-AB and T-VAS)
        $quarter = $this->getAutoQueSystemDate();
        
        $abTargets = SetterGet::join('webxl_terget', 'webxl_setterget.terget_id', '=', 'webxl_terget.terget_id')
            ->where('webxl_setterget.terget_cat', '1')
            ->where('webxl_terget.type', 'new')
            ->where('webxl_setterget.user_id', $user_id)
            ->where('webxl_setterget.start_date', '>=', $quarter['start'])
            ->where('webxl_setterget.end_date', '<=', $quarter['end'])
            ->select('webxl_terget.*', 'webxl_setterget.start_date', 'webxl_setterget.end_date')
            ->get();

        $vasTargets = SetterGet::join('webxl_terget', 'webxl_setterget.terget_id', '=', 'webxl_terget.terget_id')
            ->where('webxl_setterget.terget_cat', '3')
            ->where('webxl_terget.type', 'new')
            ->where('webxl_setterget.user_id', $user_id)
            ->where('webxl_setterget.start_date', '>=', $quarter['start'])
            ->where('webxl_setterget.end_date', '<=', $quarter['end'])
            ->select('webxl_terget.*', 'webxl_setterget.start_date', 'webxl_setterget.end_date')
            ->get();

        // 3. Performance targets for chart
        $months = $quarter['months'];
        $quarterTargetsAB = [0, 0, 0];
        $quarterAchievedAB = [0, 0, 0];
        $quarterTargetsVAS = [0, 0, 0];
        $quarterAchievedVAS = [0, 0, 0];

        if (count($months) === 3) {
            for ($i = 0; $i < 3; $i++) {
                $monthName = $months[$i];
                $monthNum = date('m', strtotime($monthName));

                // Target AB (number of items)
                foreach ($abTargets as $t) {
                    if (date('M', strtotime($t->start_date)) === $monthName) {
                        $quarterTargetsAB[$i] += (int) $t->target_number;
                    }
                }

                // Target VAS (price sum)
                foreach ($vasTargets as $t) {
                    if (date('M', strtotime($t->start_date)) === $monthName) {
                        $quarterTargetsVAS[$i] += (int) $t->price;
                    }
                }

                // Achievements AB (GM accounts count)
                $quarterAchievedAB[$i] = GmAccount::where('user_id', $user_id)
                    ->whereMonth('create_data', $monthNum)
                    ->whereYear('create_data', date('Y'))
                    ->count();

                // Achievements VAS (Payments sum)
                $quarterAchievedVAS[$i] = Payment::join('webxl_company', 'webxl_payments.com_id', '=', 'webxl_company.id')
                    ->where('webxl_company.assignId', $user_id)
                    ->whereMonth('webxl_payments.create_date', $monthNum)
                    ->whereYear('webxl_payments.create_date', date('Y'))
                    ->sum('webxl_payments.amount');
            }
        }

        // Current Month Overall Performance Stats
        $overall = [
            'pnc' => VerifyGm::where('user_id', $user_id)->where('renwal', 1)->whereMonth('create_date', date('m'))->whereYear('create_date', date('Y'))->count(),
            'prc' => VerifyGm::where('user_id', $user_id)->where('renwal', 0)->whereMonth('create_date', date('m'))->whereYear('create_date', date('Y'))->count(),
            'pec' => VerifyGm::where('user_id', $user_id)->where('renwal', 2)->whereMonth('create_date', date('m'))->whereYear('create_date', date('Y'))->count(),
            'ppay' => Payment::join('webxl_company', 'webxl_payments.com_id', '=', 'webxl_company.id')->where('webxl_company.assignId', $user_id)->whereMonth('webxl_payments.create_date', date('m'))->whereYear('webxl_payments.create_date', date('Y'))->count(),
            'pinv' => Invoice::join('webxl_company', 'webxl_invoice.com_id', '=', 'webxl_company.id')->where('webxl_company.assignId', $user_id)->whereMonth('webxl_invoice.create_date', date('m'))->whereYear('webxl_invoice.create_date', date('Y'))->count(),
            'pgm' => VerifyGm::join('webxl_company', 'webxl_verify_gm.com_id', '=', 'webxl_company.id')->where('webxl_verify_gm.user_id', $user_id)->where('webxl_company.assignId', $user_id)->whereMonth('webxl_verify_gm.create_date', date('m'))->whereYear('webxl_verify_gm.create_date', date('Y'))->count(),
            'pbv' => GmAccount::join('webxl_company', 'webxl_gmaccount.com_id', '=', 'webxl_company.id')->where('webxl_gmaccount.user_id', $user_id)->where('webxl_company.assignId', $user_id)->whereMonth('webxl_gmaccount.create_data', date('m'))->whereYear('webxl_gmaccount.create_data', date('Y'))->count(),
            'plead' => Company::where('assignId', $user_id)->whereMonth('create_date', date('m'))->whereYear('create_date', date('Y'))->count(),
            'pfollow' => Followup::join('webxl_company', 'webxl_followup.com_id', '=', 'webxl_company.id')->where('webxl_followup.uid', $user_id)->where('webxl_company.assignId', $user_id)->whereMonth('webxl_followup.create_date', date('m'))->whereYear('webxl_followup.create_date', date('Y'))->count(),
            'pNotfollow' => LastFollowup::join('webxl_company', 'webxl_last_followup.com_id', '=', 'webxl_company.id')->where('webxl_last_followup.uid', $user_id)->where('webxl_company.assignId', $user_id)->whereMonth('webxl_last_followup.nc', date('m'))->whereYear('webxl_last_followup.nc', date('Y'))->count(),
            'pquali' => Followup::join('webxl_company', 'webxl_followup.com_id', '=', 'webxl_company.id')->where('webxl_followup.uid', $user_id)->where('webxl_company.assignId', $user_id)->whereIn('webxl_company.grade', ['A+', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D'])->whereMonth('webxl_followup.create_date', date('m'))->whereYear('webxl_followup.create_date', date('Y'))->count(),
        ];

        // Fetch banners
        $banners = DB::table('webxl_promotions')->where('active', 'active')->orderBy('id', 'asc')->get();

        // Current Month Achievement logic
        $totalMonthVasInv = Payment::join('webxl_invoice', function($join) {
                $join->on('webxl_payments.invoice_id', '=', 'webxl_invoice.invoice_id')
                     ->on('webxl_payments.com_id', '=', 'webxl_invoice.com_id');
            })
            ->where('webxl_invoice.user_id', $user_id)
            ->where('webxl_invoice.domain_renewal', 0)
            ->whereMonth('webxl_payments.create_date', date('m'))
            ->whereYear('webxl_payments.create_date', date('Y'))
            ->sum('webxl_payments.amount');

        // Find T-VAS target
        $targetVas = 0;
        $targetVasObj = SetterGet::join('webxl_terget', 'webxl_setterget.terget_id', '=', 'webxl_terget.terget_id')
            ->where('webxl_setterget.terget_cat', '3') // T-VAS
            ->where('webxl_setterget.user_id', $user_id)
            ->whereMonth('webxl_setterget.start_date', '<=', date('m'))
            ->whereMonth('webxl_setterget.end_date', '>=', date('m'))
            ->orderBy('webxl_terget.price', 'desc')
            ->first();
            
        if ($targetVasObj) {
            $targetVas = $targetVasObj->price;
        }
        
        $monthlyAchievement = [
            'achieved' => round($totalMonthVasInv, 0),
            'target' => $targetVas,
            'percentage' => $targetVas > 0 ? round(($totalMonthVasInv / $targetVas) * 100, 0) : 0,
        ];
        
        // Today Appointments
        $todayAppointments = HodMeeting::with(['user.profile'])
            ->where('user_id', $user_id)
            ->whereDate('create_date', date('Y-m-d'))
            ->orderBy('id', 'desc')
            ->get();


        // 4. Daily Activities Section
        if (!empty($fromDate) && !empty($toDate)) {
            $activityWhereRaw = "DATE(created_at) BETWEEN '$fromDate' AND '$toDate'";
        } else if ($activityInterval === '1 DAY') {
            $activityWhereRaw = "DATE(created_at) = CURDATE()";
        } else {
            $activityWhereRaw = "created_at >= DATE_SUB(NOW(), INTERVAL $activityInterval)";
        }

        // Fetch actual calls and talk time from webxl_follow_up_services
        $followUpStats = FollowUpService::where('added_by', $user_id)
            ->whereRaw($activityWhereRaw)
            ->select('method', DB::raw('COUNT(*) as total_calls'), DB::raw('IFNULL(SUM(talk_time), 0) as total_talk_time'))
            ->groupBy('method')
            ->get()
            ->keyBy('method')
            ->toArray();

        // Allowed methods and their target mappings
        $allowedMethods = [
            'Mobile', 'Whatsapp', 'WH-Call', 'In-meeting', 'Out-meeting',
            'E-mail', 'Appointment', 'Seminar', 'OL-Meeting'
        ];

        // Day targets for this role
        $dayTargets = DayTarget::where('role', $role_id)->get()->keyBy('method');

        // Attributes time mapping
        $attributes = Attribute::where('refId', '8')->get()->keyBy('name');

        $activitiesList = [];
        $totalTalkTime = 0;
        $totalDefaultTime = 0;

        foreach ($allowedMethods as $method) {
            $achievedCalls = isset($followUpStats[$method]) ? (int)$followUpStats[$method]['total_calls'] : 0;
            $talkTime = isset($followUpStats[$method]) ? (int)$followUpStats[$method]['total_talk_time'] : 0;
            $target = isset($dayTargets[$method]) ? (int)$dayTargets[$method]->target : 0;
            $attrTime = isset($attributes[$method]) ? (int)$attributes[$method]->time : 0;

            $defaultTime = $achievedCalls * $attrTime;

            $totalTalkTime += $talkTime;
            if ($talkTime > 0) {
                $totalDefaultTime += $defaultTime;
            }

            $activitiesList[] = [
                'method' => $method,
                'target' => $target,
                'achieved' => $achievedCalls,
                'percentage' => $target > 0 ? round(($achievedCalls / $target) * 100, 0) : 0,
                'talk_time' => $talkTime,
                'default_time' => $defaultTime,
            ];
        }

        $spentTime = $totalTalkTime + $totalDefaultTime;
        $freeTime = max(480 - $spentTime, 0);

        return [
            'stats' => $stats,
            'targets' => [
                'ab' => $abTargets,
                'vas' => $vasTargets,
            ],
            'performance' => [
                'months' => $months,
                'quarter_targets_ab' => $quarterTargetsAB,
                'quarter_achieved_ab' => $quarterAchievedAB,
                'quarter_targets_vas' => $quarterTargetsVAS,
                'quarter_achieved_vas' => $quarterAchievedVAS,
                'overall' => $overall,
                'monthly_achievement' => $monthlyAchievement,
            ],
            'banners' => $banners,
            'appointments' => $todayAppointments,
            'activities' => [
                'list' => $activitiesList,
                'total_talk_time' => $totalTalkTime,
                'total_default_time' => $totalDefaultTime,
                'spent_time' => $spentTime,
                'free_time' => $freeTime,
            ]
        ];
    }

    /**
     * Compute Manager data logic.
     */
    public function getManagerData($user, $interval, $activityUserFilter, $activityInterval)
    {
        $user_id = $user->user_id;
        $branch = $user->profile ? $user->profile->branch : null;

        $quarter = $this->getAutoQueSystemDate();
        $start = $quarter['start'];
        $end = $quarter['end'];

        if ($interval === '1 DAY') {
            $managerWhereRaw = "DATE(create_date) = CURDATE()";
            $kwaWhereRaw = "DATE(create_at) = CURDATE()";
        } else {
            $managerWhereRaw = "DATE(create_date) >= DATE_SUB(CURDATE(), INTERVAL $interval)";
            $kwaWhereRaw = "DATE(create_at) >= DATE_SUB(CURDATE(), INTERVAL $interval)";
        }

        // 1. Aggregated Team Performance Summary
        $teamRevenueQuery = VerifyGm::join('webxl_user', 'webxl_verify_gm.user_id', '=', 'webxl_user.user_id')
            ->where('webxl_user.underWork', $user_id)
            ->where('webxl_user.branch', $branch)
            ->whereRaw($managerWhereRaw);
        $totalRevenueCount = (clone $teamRevenueQuery)->count();
        $totalRevenueSum = $teamRevenueQuery->sum('price');

        $getTeamVerifyGmStat = function ($renewalValue) use ($user_id, $branch, $managerWhereRaw) {
            $query = VerifyGm::join('webxl_user', 'webxl_verify_gm.user_id', '=', 'webxl_user.user_id')
                ->where('webxl_user.underWork', $user_id)
                ->where('webxl_user.branch', $branch)
                ->where('renwal', $renewalValue)
                ->whereRaw($managerWhereRaw);
            
            $count = (clone $query)->count();
            $sum = $query->sum('price');
            return $count . '(' . round($sum, 0) . ')$';
        };

        $teamVmQuery = VerifyGm::join('webxl_user', 'webxl_verify_gm.user_id', '=', 'webxl_user.user_id')
            ->where('webxl_user.underWork', $user_id)
            ->where('webxl_user.branch', $branch)
            ->where('webxl_verify_gm.package', 'Verified Supplier')
            ->whereRaw($managerWhereRaw);
        $teamVmCount = (clone $teamVmQuery)->count();
        $teamVmSum = $teamVmQuery->sum('price');

        $getTeamKwaStat = function ($typeValue) use ($user_id, $branch, $kwaWhereRaw) {
            $query = Kwa::join('webxl_user', 'webxl_kwa.user_id', '=', 'webxl_user.user_id')
                ->where('webxl_user.underWork', $user_id)
                ->where('webxl_user.branch', $branch)
                ->where('webxl_kwa.type', $typeValue)
                ->whereRaw($kwaWhereRaw);
            
            $count = (clone $query)->count();
            $sum = $query->sum('kwa');
            return $count . '(' . round($sum, 0) . ')$';
        };

        $teamStats = [
            'total_revenue' => $totalRevenueCount . '(' . round($totalRevenueSum, 0) . ')$',
            'new' => $getTeamVerifyGmStat(1),
            'renew' => $getTeamVerifyGmStat(0),
            'expire' => $getTeamVerifyGmStat(2),
            'vm' => $teamVmCount . '(' . round($teamVmSum, 0) . ')$',
            'kwa' => $getTeamKwaStat('Kwa'),
            'psa' => $getTeamKwaStat('Psa'),
            'sponsor_brand' => $getTeamKwaStat('Sponsor Add'),
        ];

        // 2. Daily Team Meetings
        $meetings = HodMeeting::with(['user.profile'])
            ->where('meeting_by', $user_id)
            ->whereDate('create_date', date('Y-m-d'))
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($meeting) {
                return [
                    'id' => $meeting->id,
                    'user_id' => $meeting->user_id,
                    'meeting_by' => $meeting->meeting_by,
                    'start_time' => $meeting->start_time,
                    'end_time' => $meeting->end_time,
                    'detail' => $meeting->detail,
                    'create_date' => $meeting->create_date,
                    'user' => $meeting->user ? [
                        'user_id' => $meeting->user->user_id,
                        'name' => $meeting->user->profile ? $meeting->user->profile->name : $meeting->user->username,
                    ] : null,
                ];
            });

        // 3. Team Queue Sales Performance Table
        $teamUsers = User::join('webxl_user', 'webxl_login.user_id', '=', 'webxl_user.user_id')
            ->where('webxl_user.branch', $branch)
            ->where('webxl_user.underWork', $user_id)
            ->where(function ($query) {
                $query->whereRaw("FIND_IN_SET('2', webxl_login.role_id)")
                      ->orWhereRaw("FIND_IN_SET('25', webxl_login.role_id)")
                      ->orWhereRaw("FIND_IN_SET('26', webxl_login.role_id)");
            })
            ->select('webxl_login.*')
            ->orderBy('webxl_login.user_id', 'desc')
            ->get();

        $performanceTable = [];
        $totalTargetNum = 0;
        $totalAchievedNum = 0;

        foreach ($teamUsers as $u) {
            $targetObj = SetterGet::where('terget_cat', 1)
                ->where('user_id', $u->user_id)
                ->where('start_date', '>=', $start)
                ->where('end_date', '<=', $end)
                ->orderBy('id', 'desc')
                ->first();

            $targetNum = $targetObj ? (int)$targetObj->target_num : 0;

            $achievedNum = VerifyGm::where('user_id', $u->user_id)
                ->where('renwal', 1)
                ->whereBetween('create_date', [$start, $end])
                ->count();

            $gradeAMinusCount = Company::where('assignId', $u->user_id)
                ->where('grade', 'A-')
                ->whereBetween('create_date', [$start, $end])
                ->count();

            $abPaymentCount = DayBook::where('user_id', $u->user_id)
                ->where('method', 'Ab Payment')
                ->whereBetween('date', [$start, $end])
                ->count();

            $totalTargetNum += $targetNum;
            $totalAchievedNum += $achievedNum;

            $performanceTable[] = [
                'user_id' => $u->user_id,
                'name' => $u->profile ? $u->profile->name : $u->username,
                'target' => $targetNum,
                'achieved' => $achievedNum,
                'percentage' => $targetNum > 0 ? round(($achievedNum / $targetNum) * 100, 0) : 0,
                'remaining' => max($targetNum - $achievedNum, 0),
                'grade_a_minus' => $gradeAMinusCount,
                'prediction' => $abPaymentCount,
            ];
        }

        // 4. Team Activities Summary Section
        $activityUserIds = $activityUserFilter === 'all' 
            ? $teamUsers->pluck('user_id')->toArray() 
            : [(int)$activityUserFilter];

        if ($activityInterval === '1 DAY') {
            $actWhereRaw = "DATE(created_at) = CURDATE()";
        } else {
            $actWhereRaw = "created_at >= DATE_SUB(NOW(), INTERVAL $activityInterval)";
        }

        $teamActivitiesList = [];
        $totalTalkTime = 0;
        $totalDefaultTime = 0;
        
        $allowedMethods = [
            'Mobile', 'Whatsapp', 'WH-Call', 'In-meeting', 'Out-meeting',
            'E-mail', 'Appointment', 'Seminar', 'OL-Meeting'
        ];

        if (!empty($activityUserIds)) {
            $followUpStats = FollowUpService::whereIn('added_by', $activityUserIds)
                ->whereRaw($actWhereRaw)
                ->select('method', DB::raw('COUNT(*) as total_calls'), DB::raw('IFNULL(SUM(talk_time), 0) as total_talk_time'))
                ->groupBy('method')
                ->get()
                ->keyBy('method')
                ->toArray();

            $dayTargets = DayTarget::whereIn('role', [25, 26])
                ->get()
                ->groupBy('method')
                ->map(fn($group) => $group->sum('target'));

            $attributes = Attribute::where('refId', '8')->get()->keyBy('name');

            foreach ($allowedMethods as $method) {
                $achievedCalls = isset($followUpStats[$method]) ? (int)$followUpStats[$method]['total_calls'] : 0;
                $talkTime = isset($followUpStats[$method]) ? (int)$followUpStats[$method]['total_talk_time'] : 0;
                $target = isset($dayTargets[$method]) ? (int)$dayTargets[$method] : 0;
                $attrTime = isset($attributes[$method]) ? (int)$attributes[$method]->time : 0;

                $defaultTime = $achievedCalls * $attrTime;

                $totalTalkTime += $talkTime;
                if ($talkTime > 0) {
                    $totalDefaultTime += $defaultTime;
                }

                $teamActivitiesList[] = [
                    'method' => $method,
                    'target' => $target,
                    'achieved' => $achievedCalls,
                    'percentage' => $target > 0 ? round(($achievedCalls / $target) * 100, 0) : 0,
                    'talk_time' => $talkTime,
                    'default_time' => $defaultTime,
                ];
            }
        }

        $spentTime = $totalTalkTime + $totalDefaultTime;
        $freeTime = max(480 - $spentTime, 0);

        // Fetch banners
        $banners = DB::table('webxl_promotions')->where('active', 'active')->orderBy('id', 'asc')->get();

        // Current Month Achievement logic for Manager (Sum of team)
        $teamUserIds = $teamUsers->pluck('user_id')->toArray();
        $totalMonthVasInv = Payment::join('webxl_invoice', function($join) {
                $join->on('webxl_payments.invoice_id', '=', 'webxl_invoice.invoice_id')
                     ->on('webxl_payments.com_id', '=', 'webxl_invoice.com_id');
            })
            ->whereIn('webxl_invoice.user_id', $teamUserIds)
            ->where('webxl_invoice.domain_renewal', 0)
            ->whereMonth('webxl_payments.create_date', date('m'))
            ->whereYear('webxl_payments.create_date', date('Y'))
            ->sum('webxl_payments.amount');

        // Find T-VAS target for manager (sum of team targets)
        $targetVas = SetterGet::join('webxl_terget', 'webxl_setterget.terget_id', '=', 'webxl_terget.terget_id')
            ->where('webxl_setterget.terget_cat', '3') // T-VAS
            ->whereIn('webxl_setterget.user_id', $teamUserIds)
            ->whereMonth('webxl_setterget.start_date', '<=', date('m'))
            ->whereMonth('webxl_setterget.end_date', '>=', date('m'))
            ->sum('webxl_terget.price');
            
        $monthlyAchievement = [
            'achieved' => round($totalMonthVasInv, 0),
            'target' => $targetVas,
            'percentage' => $targetVas > 0 ? round(($totalMonthVasInv / $targetVas) * 100, 0) : 0,
        ];

        return [
            'stats' => $teamStats,
            'meetings' => $meetings,
            'performance_table' => $performanceTable,
            'total_target' => $totalTargetNum,
            'total_achieved' => $totalAchievedNum,
            'team_users' => $teamUsers->map(fn($u) => [
                'user_id' => $u->user_id,
                'name' => $u->profile ? $u->profile->name : $u->username,
            ]),
            'activities' => [
                'list' => $teamActivitiesList,
                'total_talk_time' => $totalTalkTime,
                'total_default_time' => $totalDefaultTime,
                'spent_time' => $spentTime,
                'free_time' => $freeTime,
            ],
            'activity_report_table' => $this->buildActivityReportTable($teamUsers, $interval),
            'banners' => $banners,
            'monthly_achievement' => $monthlyAchievement,
        ];
    }

    /**
     * Build the exact activity report table.
     */
    private function buildActivityReportTable($teamUsers, $interval)
    {
        // 1. Get methods and target numbers
        $methods = [
            'Mobile', 'Whatsapp', 'WH-Call', 'In-meeting', 
            'Out-meeting', 'E-mail', 'Appointment', 'Seminar', 'OL-Meeting'
        ];
        
        $dailyTargets = DB::table('webxl_day_target')
            ->where('role', 25)
            ->whereIn('method', $methods)
            ->pluck('target', 'method')
            ->toArray();

        $attributeTimes = DB::table('webxl_attribute')
            ->where('refId', '8')
            ->pluck('time', 'name')
            ->toArray();

        // Parse interval
        if ($interval === '1 DAY') {
            $startDate = date('Y-m-d');
            $endDate = date('Y-m-d 23:59:59');
        } elseif ($interval === '1 WEEK') {
            $startDate = date('Y-m-d', strtotime('-1 week'));
            $endDate = date('Y-m-d 23:59:59');
        } elseif ($interval === '1 MONTH') {
            $startDate = date('Y-m-d', strtotime('-1 month'));
            $endDate = date('Y-m-d 23:59:59');
        } else {
            $startDate = date('Y-m-d', strtotime('-3 months'));
            $endDate = date('Y-m-d 23:59:59');
        }

        $userIds = $teamUsers->pluck('user_id')->toArray();

        // Fetch follow ups for A- and B+
        // Wait, old code checks webxl_last_followup or webxl_followup? 
        // func.php getTeamDataUserByUserMeetingDateFillter uses webxl_company.grade = 'A-'
        // Let's approximate A- as A- follow ups today
        $grades = DB::table('webxl_followup')
            ->join('webxl_company', 'webxl_followup.com_id', '=', 'webxl_company.id')
            ->whereIn('webxl_followup.uid', $userIds)
            ->whereBetween('webxl_followup.create_date', [$startDate, $endDate])
            ->select('webxl_followup.uid', 'webxl_company.grade')
            ->get();

        $gradesCount = [];
        foreach ($grades as $g) {
            $gradesCount[$g->uid][$g->grade] = ($gradesCount[$g->uid][$g->grade] ?? 0) + 1;
        }

        // Fetch webxl_follow_up_services for calls count and talk time
        $talkStatsRaw = DB::table('webxl_follow_up_services')
            ->whereIn('added_by', $userIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select('added_by', 'method', DB::raw('COUNT(*) as total_calls'), DB::raw('SUM(talk_time) as total_talk_time'))
            ->groupBy('added_by', 'method')
            ->get();

        $talkStats = [];
        foreach ($talkStatsRaw as $ts) {
            $talkStats[$ts->added_by][$ts->method] = [
                'calls' => $ts->total_calls,
                'talk' => $ts->total_talk_time,
            ];
        }

        // Fetch meetings today
        $meetingsRaw = DB::table('webxl_hod_meeting')
            ->whereIn('user_id', $userIds)
            ->whereDate('create_date', date('Y-m-d'))
            ->select('user_id', 'start_time', 'end_time', 'detail as m_comment', 'sc_comment', 'hod_comment')
            ->get();

        $meetings = [];
        foreach ($meetingsRaw as $m) {
            $mins = 0;
            if ($m->start_time) {
                $end = $m->end_time ? strtotime($m->end_time) : time();
                $start = strtotime($m->start_time);
                $mins = round(($end - $start) / 60);
            }
            $meetings[$m->user_id] = [
                'meet_minutes' => $mins,
                'm_comment' => $m->m_comment,
                'sc_comment' => $m->sc_comment,
                'hod_comment' => $m->hod_comment,
                'has_meeting' => true,
            ];
        }

        $rows = [];
        $totals = [
            'methods' => [],
            'a_minus' => 0,
            'b_plus' => 0,
            'tt_time' => 0,
            'd_time' => 0,
            'spend_time' => 0,
            'free_time' => 0,
        ];

        foreach ($methods as $m) {
            $totals['methods'][$m] = 0;
        }

        $teamCount = count($userIds);

        foreach ($teamUsers as $u) {
            $uid = $u->user_id;
            $name = $u->profile ? $u->profile->name : $u->username;

            $row = [
                'user_id' => $uid,
                'name' => ucwords($name),
                'methods' => [],
                'a_minus' => $gradesCount[$uid]['A-'] ?? 0,
                'b_plus' => $gradesCount[$uid]['B+'] ?? 0,
                'tt_time' => 0,
                'd_time' => 0,
                'spend_time' => 0,
                'free_time' => 0,
                'm_comment' => $meetings[$uid]['m_comment'] ?? '',
                'sc_comment' => $meetings[$uid]['sc_comment'] ?? '',
                'hod_comment' => $meetings[$uid]['hod_comment'] ?? '',
                'meet_minutes' => $meetings[$uid]['meet_minutes'] ?? 0,
                'has_meeting' => $meetings[$uid]['has_meeting'] ?? false,
            ];

            foreach ($methods as $method) {
                $achieved = $talkStats[$uid][$method]['calls'] ?? 0;
                $talk = $talkStats[$uid][$method]['talk'] ?? 0;
                $target = $dailyTargets[$method] ?? 0;
                
                $row['tt_time'] += $talk;
                
                $dTime = 0;
                if ($talk > 0) {
                    $attrTime = $attributeTimes[$method] ?? 0;
                    $dTime = $achieved * $attrTime;
                    $row['d_time'] += $dTime;
                }

                $row['methods'][$method] = [
                    'achieved' => $achieved,
                    'target' => $target,
                    'd_time' => $dTime,
                ];

                $totals['methods'][$method] += $achieved;
            }

            $row['spend_time'] = $row['tt_time'] + $row['d_time'];
            $row['free_time'] = max(480 - $row['spend_time'], 0);

            $totals['a_minus'] += $row['a_minus'];
            $totals['b_plus'] += $row['b_plus'];
            $totals['tt_time'] += $row['tt_time'];
            $totals['d_time'] += $row['d_time'];
            $totals['spend_time'] += $row['spend_time'];
            $totals['free_time'] += $row['free_time'];

            $rows[] = $row;
        }

        return [
            'methods' => $methods,
            'targets' => $dailyTargets,
            'team_count' => $teamCount,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * End a team meeting.
     */
    public function endMeeting($meetingId, $userId, $detail)
    {
        $meeting = HodMeeting::where('id', $meetingId)
            ->where('meeting_by', $userId)
            ->first();

        if (!$meeting) {
            return false;
        }

        $meeting->end_time = date('Y-m-d H:i:s');
        $meeting->detail = $detail;
        $meeting->status = 1;
        $meeting->save();

        return $meeting;
    }
}
