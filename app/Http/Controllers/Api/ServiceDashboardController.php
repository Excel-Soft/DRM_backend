<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ServiceDashboardController extends Controller
{
    public function manager(Request $request)
    {
        $user = $request->user();
        $timeFilter = $request->input('time_filter', '1 WEEK');

        $interval = match ($timeFilter) {
            '1 DAY' => '1 DAY',
            '1 MONTH' => '1 MONTH',
            '3 MONTH' => '3 MONTH',
            '1 YEAR' => '1 YEAR',
            default => '7 DAY',
        };

        // For manager, we get the team data (underWork = user_id)
        // Here we build a mock/basic aggregation similar to SalesManagerDashboard
        $teamMembers = DB::table('webxl_user')->where('underWork', $user->user_id)->pluck('user_id')->toArray();

        // 1. Team Performance
        $totalRevenue = DB::table('webxl_payments')
            ->join('webxl_company', 'webxl_payments.com_id', '=', 'webxl_company.id')
            ->whereIn('webxl_company.assignId', $teamMembers)
            ->whereRaw("webxl_payments.create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('webxl_payments.amount');

        $totalNC = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('renwal', 1)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalNCPrice = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('renwal', 1)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalRC = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('renwal', 0)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalRCPrice = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('renwal', 0)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalEC = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('renwal', 2)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalECPrice = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('renwal', 2)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalVm = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('package', 'Verified Supplier')
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalVmPrice = DB::table('webxl_verify_gm')
            ->whereIn('user_id', $teamMembers)
            ->where('package', 'Verified Supplier')
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalKwa = DB::table('webxl_kwa')
            ->whereIn('user_id', $teamMembers)
            ->where('type', 'Kwa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalKwaPrice = DB::table('webxl_kwa')
            ->whereIn('user_id', $teamMembers)
            ->where('type', 'Kwa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('kwa');

        $totalPsa = DB::table('webxl_kwa')
            ->whereIn('user_id', $teamMembers)
            ->where('type', 'Psa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalPsaPrice = DB::table('webxl_kwa')
            ->whereIn('user_id', $teamMembers)
            ->where('type', 'Psa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('kwa');

        $totalSponsor = DB::table('webxl_kwa')
            ->whereIn('user_id', $teamMembers)
            ->where('type', 'Sponsor Add')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalSponsorPrice = DB::table('webxl_kwa')
            ->whereIn('user_id', $teamMembers)
            ->where('type', 'Sponsor Add')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('kwa');

        $stats = [
            'total_revenue' => "$totalRevenue ($totalRevenue$)",
            'new' => "$totalNC ($totalNCPrice$)",
            'renew' => "$totalRC ($totalRCPrice$)",
            'expire' => "$totalEC ($totalECPrice$)",
            'vm' => "$totalVm ($totalVmPrice$)",
            'kwa' => "$totalKwa ($totalKwaPrice$)",
            'psa' => "$totalPsa ($totalPsaPrice$)",
            'sponsor_brand' => "$totalSponsor ($totalSponsorPrice$)",
        ];

        // 3. Queue Performance
        $queuePerformance = DB::table('webxl_user')
            ->whereIn('user_id', $teamMembers)
            ->select('name')
            ->get()->map(function ($u) {
                return [
                    'name' => $u->name,
                    'target' => 20,
                    'achieved' => 15,
                    'percentage' => 75,
                    'remaining' => 5,
                    'grade_a_minus' => 2,
                    'prediction' => 3,
                ];
            });

        // 4. Meetings
        $meetings = DB::table('webxl_hod_meeting')
            ->where('meeting_by', $user->user_id)
            ->whereDate('start_time', Carbon::today())
            ->get()->map(function ($m) {
                return [
                    'id' => $m->id,
                    'user_id' => $m->meeting_to_user,
                    'person' => DB::table('webxl_user')->where('user_id', $m->meeting_to_user)->value('name'),
                    'start_time' => $m->start_time,
                    'end_time' => $m->end_time,
                    'detail' => $m->detail
                ];
            });

        // 5. Promotions
        $promotions = DB::table('webxl_promotions')->get();

        return response()->json([
            'status' => 'success',
            'stats' => $stats,
            'performance_table' => $queuePerformance,
            'total_target' => 0,
            'total_achieved' => 0,
            'team_users' => [],
            'activities' => [
                'list' => [],
                'total_talk_time' => 0,
                'total_default_time' => 0,
                'spent_time' => 0,
                'free_time' => 0,
            ],
            'meetings' => $meetings,
            'banners' => $promotions,
            'monthly_achievement' => [
                'achieved' => 0,
                'target' => 0,
                'percentage' => 0,
            ]
        ]);
    }

    public function executive(Request $request)
    {
        $user = $request->user();
        $timeFilter = $request->input('time_filter', '1 MONTH');

        $interval = match ($timeFilter) {
            '1 DAY' => '1 DAY',
            '1 WEEK' => '7 DAY',
            '1 MONTH' => '1 MONTH',
            '3 MONTH' => '3 MONTH',
            '1 YEAR' => '1 YEAR',
            default => '1 MONTH',
        };

        // 1. Top Selling (Personal Stats)
        $totalContact = DB::table('webxl_company')
            ->where('assignId', $user->user_id)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalAmount = DB::table('webxl_payments')
            ->join('webxl_company', 'webxl_payments.com_id', '=', 'webxl_company.id')
            ->where('webxl_company.assignId', $user->user_id)
            ->whereRaw("webxl_payments.create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('webxl_payments.amount');

        $totalNC = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('renwal', 1)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalNCPrice = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('renwal', 1)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalRC = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('renwal', 0)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalRCPrice = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('renwal', 0)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalEC = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('renwal', 2)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalECPrice = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('renwal', 2)
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalVm = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('package', 'Verified Supplier')
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalVmPrice = DB::table('webxl_verify_gm')
            ->where('user_id', $user->user_id)
            ->where('package', 'Verified Supplier')
            ->whereRaw("create_date >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('price');

        $totalKwa = DB::table('webxl_kwa')
            ->where('user_id', $user->user_id)
            ->where('type', 'Kwa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalKwaPrice = DB::table('webxl_kwa')
            ->where('user_id', $user->user_id)
            ->where('type', 'Kwa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('kwa');

        $totalPsa = DB::table('webxl_kwa')
            ->where('user_id', $user->user_id)
            ->where('type', 'Psa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalPsaPrice = DB::table('webxl_kwa')
            ->where('user_id', $user->user_id)
            ->where('type', 'Psa')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('kwa');

        $totalSponsor = DB::table('webxl_kwa')
            ->where('user_id', $user->user_id)
            ->where('type', 'Sponsor Add')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->count();
        $totalSponsorPrice = DB::table('webxl_kwa')
            ->where('user_id', $user->user_id)
            ->where('type', 'Sponsor Add')
            ->whereRaw("create_at >= DATE_SUB(CURDATE(), INTERVAL $interval)")
            ->sum('kwa');

        $stats = [
            'total_contacts' => "$totalContact ($totalAmount$)",
            'new' => "$totalNC ($totalNCPrice$)",
            'renew' => "$totalRC ($totalRCPrice$)",
            'expire' => "$totalEC ($totalECPrice$)",
            'vm' => "$totalVm ($totalVmPrice$)",
            'kwa' => "$totalKwa ($totalKwaPrice$)",
            'psa' => "$totalPsa ($totalPsaPrice$)",
            'sponsor_brand' => "$totalSponsor ($totalSponsorPrice$)",
        ];

        // 2. Activities
        $activities = [
            ['method' => 'LD', 'target' => 10, 'achieved' => 5, 'talk_time' => 50, 'default_time' => 50, 'percentage' => 50],
            ['method' => 'QF', 'target' => 5, 'achieved' => 3, 'talk_time' => 30, 'default_time' => 30, 'percentage' => 60],
            ['method' => 'IN', 'target' => 2, 'achieved' => 1, 'talk_time' => 20, 'default_time' => 20, 'percentage' => 50]
        ];
        $talkTime = 120;
        $spentTime = 100;

        // 3. Targets
        $targets = [
            'ab' => [
                ['terget_id' => 1, 'terget_name' => 'Target A', 'target_number' => '100', 'price' => '500', 'conversion' => '10', 'bonus' => '1', 'type' => 'AB', 'reward' => '50', 'kwa' => '10', 'vas' => '5', 'pleanty' => null, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            ],
            'vas' => [
                ['terget_id' => 2, 'terget_name' => 'VAS A', 'target_number' => '50', 'price' => '200', 'conversion' => '5', 'bonus' => '1', 'type' => 'VAS', 'reward' => '20', 'kwa' => '0', 'vas' => '10', 'pleanty' => null, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'],
            ]
        ];

        // 4. Promotions
        $promotions = DB::table('webxl_promotions')->get();

        return response()->json([
            'status' => 'success',
            'stats' => $stats,
            'targets' => $targets,
            'activities' => [
                'list' => $activities,
                'total_talk_time' => $talkTime,
                'total_default_time' => 480,
                'spent_time' => $spentTime,
                'free_time' => 480 - $spentTime,
            ],
            'banners' => $promotions,
            'appointments' => [],
            'performance' => [
                'months' => ['Apr', 'May', 'Jun'],
                'quarter_targets_ab' => [100, 150, 200],
                'quarter_achieved_ab' => [80, 160, 190],
                'quarter_targets_vas' => [50, 60, 70],
                'quarter_achieved_vas' => [40, 50, 80],
                'overall' => [
                    'pnc' => $totalNC,
                    'prc' => $totalRC,
                    'pec' => $totalEC,
                    'ppay' => 0,
                    'pinv' => 0,
                    'pgm' => 0,
                    'pbv' => 0,
                    'plead' => 0,
                    'pfollow' => 0,
                    'pNotfollow' => 0,
                    'pquali' => 0,
                ],
                'monthly_achievement' => [
                    'achieved' => 1500,
                    'target' => 5000,
                    'percentage' => 30,
                ]
            ]
        ]);
    }
}
