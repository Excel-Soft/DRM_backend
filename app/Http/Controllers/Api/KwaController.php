<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Kwa;
use App\Models\KwaHistory;
use App\Models\Role;
use App\Models\UserProfile;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KwaController extends Controller
{
    /**
     * Get data required for the Add KWA Form
     */
    public function getFormData()
    {
        $roles = Role::all();
        $users = UserProfile::all();
        
        $usersByRole = [];
        foreach ($roles as $role) {
            $usersByRole[$role->id] = [
                'role_id' => $role->id,
                'role_name' => $role->name,
                'users' => []
            ];
        }

        foreach ($users as $user) {
            $roleIds = array_filter(explode(',', $user->roleId));
            foreach ($roleIds as $rId) {
                if (isset($usersByRole[$rId])) {
                    $usersByRole[$rId]['users'][] = [
                        'user_id' => $user->user_id,
                        'name' => $user->name,
                    ];
                }
            }
        }

        // Just mocked types based on the old system's static list logic. In a full rewrite, this could pull from `webxl_attribute`.
        $types = ['Basic', 'Premium', 'Custom', 'Other']; 

        return response()->json([
            'status' => 'success',
            'data' => [
                'roles' => array_values($usersByRole),
                'types' => $types
            ]
        ]);
    }

    /**
     * Search companies for the select2-ajax equivalent
     */
    public function searchCompanies(Request $request)
    {
        $query = $request->get('q', '');
        
        // This query matches what `func.php` had for `comDomainRegistration`
        $companies = DB::table('webxl_company')
            ->where('cname', 'LIKE', $query . '%')
            ->orWhere('com_id', 'LIKE', $query . '%')
            ->limit(10)
            ->get();

        $formatted = $companies->map(function ($c) {
            return [
                'id' => $c->id,
                'text' => $c->cname
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $formatted
        ]);
    }

    /**
     * Display a listing of all KWA records.
     */
    public function index()
    {
        // Join with UserProfile to get the user name and webxl_company for company name
        $kwas = DB::table('webxl_kwa as k')
            ->leftJoin('webxl_user as u', 'k.user_id', '=', 'u.user_id')
            ->leftJoin('webxl_company as c', 'k.com_id', '=', 'c.id')
            ->select('k.*', 'u.name as user_name', 'c.cname as company_name')
            ->orderBy('k.id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $kwas
        ]);
    }

    /**
     * Store a newly created KWA record.
     */
    public function store(Request $request)
    {
        $request->validate([
            'com_id' => 'required|integer',
            'kwa' => 'required|numeric',
            'type' => 'required|string',
            'user_id' => 'required|integer',
            'detail' => 'nullable|string'
        ]);

        $kwa = Kwa::create([
            'com_id' => $request->com_id,
            'kwa' => $request->kwa,
            'remaning' => $request->kwa, // Initial remaining is the total KWA
            'type' => $request->type,
            'user_id' => $request->user_id,
            'detail' => $request->detail,
            'create_at' => Carbon::now()->toDateTimeString()
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Kwa Successfully Added',
            'data' => $kwa
        ], 201);
    }

    /**
     * Use (Pay) KWA
     */
    public function pay(Request $request)
    {
        $request->validate([
            'id' => 'required|integer', // The KWA ID
            'kwa_amount_pay' => 'required|numeric',
            'kwa_user_pay' => 'required|integer',
            'type' => 'required|string',
            'kwa_detail_pay' => 'nullable|string'
        ]);

        $kwa = Kwa::find($request->id);

        if (!$kwa) {
            return response()->json(['status' => 'error', 'message' => 'KWA Record not found'], 404);
        }

        if ($request->kwa_amount_pay > $kwa->remaning) {
            return response()->json(['status' => 'error', 'message' => 'Payment amount exceeds remaining KWA'], 400);
        }

        $minus_remainingKwa = $kwa->remaning - $request->kwa_amount_pay;
        $kwa->remaning = $minus_remainingKwa;
        $kwa->save();

        KwaHistory::create([
            'com_id' => $kwa->com_id,
            'kwa_id' => $kwa->id,
            'user_id' => $request->kwa_user_pay,
            'pay' => $request->kwa_amount_pay,
            'type' => $request->type,
            'kwa_detail_pay' => $request->kwa_detail_pay,
            'pay_date' => Carbon::now()->toDateTimeString()
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Kwa Paid Successfully'
        ]);
    }

    /**
     * Get KWA History (for kwa-history page)
     */
    public function history(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
        ]);

        $userId = $request->user_id;
        $startDate = Carbon::parse($request->start_date)->startOfDay();
        $endDate = Carbon::parse($request->end_date)->endOfDay();

        $history = DB::table('webxl_kwa_history as kh')
            ->leftJoin('webxl_kwa as k', 'kh.kwa_id', '=', 'k.id')
            ->leftJoin('webxl_company as c', 'kh.com_id', '=', 'c.id')
            ->leftJoin('webxl_user as u', 'kh.user_id', '=', 'u.user_id')
            ->where('kh.user_id', $userId)
            ->whereBetween('kh.pay_date', [$startDate, $endDate])
            ->select(
                'kh.id',
                'c.cname as company_name',
                'u.name as user_name',
                'kh.pay',
                'k.remaning',
                'kh.kwa_detail_pay as detail',
                'kh.pay_date'
            )
            ->orderBy('kh.id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $history
        ]);
    }
}
