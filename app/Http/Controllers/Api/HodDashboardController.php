<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\HodDashboardService;

class HodDashboardController extends Controller
{
    protected $hodService;

    public function __construct(HodDashboardService $hodService)
    {
        $this->hodService = $hodService;
    }

    public function stats(Request $request)
    {
        // Enforce role authorization (Role 48 = HOD)
        $user = $request->user();
        $roles = explode(',', $user->role_id);
        if (!in_array('48', $roles) && $user->role_id !== '48') {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized. HOD only.'], 403);
        }

        $stats = $this->hodService->getDashboardStats();
        $banners = \DB::table('webxl_promotions')->get();
        return response()->json([
            'status' => 'success',
            'data' => $stats,
            'banners' => $banners
        ]);
    }

    public function pendingInvoices(Request $request)
    {
        $invoices = $this->hodService->getPendingInvoices();
        return response()->json([
            'status' => 'success',
            'invoices' => $invoices
        ]);
    }

    public function pendingLeaves(Request $request)
    {
        $leaves = $this->hodService->getPendingLeaves();
        return response()->json([
            'status' => 'success',
            'leaves' => $leaves
        ]);
    }

    public function gmApprovals(Request $request)
    {
        $approvals = $this->hodService->getGmApprovals();
        return response()->json([
            'status' => 'success',
            'approvals' => $approvals
        ]);
    }

    public function updateRequests(Request $request)
    {
        $requests = $this->hodService->getUpdateRequests();
        return response()->json([
            'status' => 'success',
            'requests' => $requests
        ]);
    }

    public function verifyInvoice(Request $request, $id)
    {
        $status = $request->input('status', 'Approved');
        $details = $request->input('details', '');
        
        $this->hodService->verifyInvoice($id, $status, $details);
        return response()->json([
            'status' => 'success',
            'message' => 'Invoice ' . strtolower($status) . ' successfully.'
        ]);
    }

    public function approveLeave(Request $request, $id)
    {
        $action = $request->input('action'); // 'Approve' or 'Cancel'
        
        if ($action === 'Approve') {
            $this->hodService->approveLeave($id);
        } else {
            $this->hodService->rejectLeave($id);
        }
        
        return response()->json([
            'status' => 'success',
            'message' => "Leave {$action}d successfully."
        ]);
    }

    public function approveGmApproval(Request $request, $id)
    {
        $status = $request->input('status'); // 'Approved' or 'Cancel'
        $userName = $request->user()->name; // Get the currently logged-in user's name
        
        $this->hodService->updateGmApprovalStatus($id, $status, $userName);
        
        return response()->json([
            'status' => 'success',
            'message' => "GM Approval status updated successfully."
        ]);
    }

    public function processUpdateRequest(Request $request, $id)
    {
        $status = $request->input('status'); // 'Approved' or 'Cancel'
        $this->hodService->updateGmRequestStatus($id, $status);
        
        return response()->json([
            'status' => 'success',
            'message' => "Update request processed successfully."
        ]);
    }

    public function activities(Request $request)
    {
        $activities = $this->hodService->getActivities();
        return response()->json([
            'status' => 'success',
            'activities' => $activities
        ]);
    }

    public function todayMeetings(Request $request)
    {
        $meetings = $this->hodService->getTodayMeetings();
        return response()->json([
            'status' => 'success',
            'meetings' => $meetings
        ]);
    }

    public function storeMeeting(Request $request)
    {
        $request->validate([
            'user_id' => 'required',
            'detail' => 'nullable|string'
        ]);

        $userId = $request->input('user_id');
        $detail = $request->input('detail');
        $meetingBy = $request->user()->user_id ?? 1;

        \DB::table('webxl_hod_meeting')->insert([
            'user_id' => $userId,
            'meeting_by' => $meetingBy,
            'detail' => $detail,
            'create_date' => now()
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Meeting added successfully'
        ]);
    }

    public function usersForMeeting(Request $request)
    {
        $roles = \DB::table('webxl_role')->get();
        $users = \DB::table('webxl_user')->get();

        $groupedUsers = [];
        foreach ($roles as $role) {
            $roleUsers = [];
            foreach ($users as $user) {
                $userRoles = explode(',', $user->roleId);
                if (in_array($role->id, $userRoles)) {
                    $roleUsers[] = [
                        'id' => $user->user_id,
                        'name' => $user->name
                    ];
                }
            }
            if (!empty($roleUsers)) {
                $groupedUsers[] = [
                    'role' => $role->name,
                    'users' => $roleUsers
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $groupedUsers
        ]);
    }

    public function dailyReport(Request $request)
    {
        $filter = $request->input('filter', 'Daily Report');
        $report = $this->hodService->getDailyReport($filter);
        return response()->json([
            'status' => 'success',
            'report' => $report
        ]);
    }

    public function projectDeadlines(Request $request)
    {
        $filter = $request->input('filter', '1 WEEK');
        $deadlines = $this->hodService->getProjectDeadlines($filter);
        return response()->json([
            'status' => 'success',
            'deadlines' => $deadlines
        ]);
    }

    private function decryptIdIfNeeded($id)
    {
        if (is_numeric($id)) return $id;
        try {
            // Restore base64 padding and standard chars
            $padded = str_pad(strtr($id, '-_', '+/'), strlen($id) % 4, '=', STR_PAD_RIGHT);
            $decoded = base64_decode($padded);
            return \Crypt::decryptString($decoded);
        } catch (\Exception $e) {
            return $id;
        }
    }

    public function invoiceDetail($id)
    {
        $realId = $this->decryptIdIfNeeded($id);
        $invoice = $this->hodService->getInvoiceDetail($realId);
        if (!$invoice) {
            return response()->json(['status' => 'error', 'message' => 'Invoice not found'], 404);
        }
        return response()->json(['status' => 'success', 'invoice' => $invoice]);
    }

    public function downloadInvoicePdf($id)
    {
        $realId = $this->decryptIdIfNeeded($id);
        return $this->hodService->generateInvoicePdf($realId);
    }
}
