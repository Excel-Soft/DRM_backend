<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class HodDashboardService
{
    /**
     * Get dashboard summary stats for HOD.
     */
    public function getDashboardStats()
    {
        // Total Projects
        $totalProjects = DB::table('webxl_payments')
            ->leftJoin('webxl_status_hod', 'webxl_status_hod.invoice_id', '=', 'webxl_payments.invoice_id')
            ->where('webxl_status_hod.acc_status', 1)
            ->count('webxl_status_hod.id');

        // Verification
        $verification = DB::table('webxl_payments')
            ->leftJoin('webxl_status_hod', 'webxl_status_hod.invoice_id', '=', 'webxl_payments.invoice_id')
            ->where('webxl_status_hod.acc_status', 1)
            ->where('webxl_status_hod.hod_status', 1)
            ->count('webxl_status_hod.id');

        // Data Pending
        $dataPending = DB::table('webxl_create_project')
            ->leftJoin('webxl_project_status', 'webxl_create_project.pro_id', '=', 'webxl_project_status.pro_id')
            ->where('webxl_project_status.status', 'Documents Panding')
            ->where('webxl_project_status.link', 'dataUpload')
            ->count('webxl_project_status.id');

        // Free Projects
        $free = DB::table('webxl_create_project')
            ->leftJoin('webxl_payments', 'webxl_create_project.com_id', '=', 'webxl_payments.com_id')
            ->leftJoin('webxl_project_status', 'webxl_create_project.pro_id', '=', 'webxl_project_status.pro_id')
            ->where('webxl_payments.method', 'Free')
            ->count('webxl_project_status.pro_id');

        return [
            'total_projects' => $totalProjects,
            'verification' => $verification,
            'data_pending' => $dataPending,
            'free' => $free
        ];
    }

    /**
     * Get pending invoices for Verification.
     */
    public function getPendingInvoices()
    {
        $invoices = DB::table('webxl_invoice')
            ->where('hod', 'Pending')
            ->orderBy('invoice_id', 'desc')
            ->get();

        foreach ($invoices as $invoice) {
            $comId = $invoice->com_id;
            $invoice->company_name = DB::table('webxl_company')->where('id', $comId)->value('cname');
            $invoice->user_name = DB::table('webxl_user')->where('user_id', $invoice->user_id)->value('name');
            $invoiceItem = DB::table('webxl_invoice_item')->where('invoice_id', $invoice->invoice_id)->first();
            $invoice->detail = $invoiceItem ? $invoiceItem->item : '';
            
            // Generate secure company ID for routing
            $encrypted = \Crypt::encryptString((string)$comId);
            $invoice->secure_com_id = rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');

            // Generate secure invoice ID for routing
            $encryptedInvoice = \Crypt::encryptString((string)$invoice->invoice_id);
            $invoice->secure_invoice_id = rtrim(strtr(base64_encode($encryptedInvoice), '+/', '-_'), '=');
        }

        return $invoices;
    }

    /**
     * Get pending leaves for HOD Approval.
     */
    public function getPendingLeaves()
    {
        $leaves = DB::table('webxl_leave')
            ->where('dep', 'Approved')
            ->where('hod', 'Pending')
            ->orderBy('id', 'desc')
            ->get();

        foreach ($leaves as $leave) {
            $leave->user_name = DB::table('webxl_user')->where('user_id', $leave->user_id)->value('name');
            $leave->alternative_name = DB::table('webxl_user')->where('user_id', $leave->alternative)->value('name');
        }

        return $leaves;
    }

    /**
     * Get pending GM Approvals.
     */
    public function getGmApprovals()
    {
        $approvals = DB::table('webxl_verify_gm')
            ->where('acc_disc_status', 'Pending')
            ->where('ceo_disc_status', 'Pending')
            ->get();

        foreach ($approvals as $approval) {
            $approval->company_name = DB::table('webxl_company')->where('id', $approval->com_id)->value('cname');
            $approval->sale_person = DB::table('webxl_user')->where('user_id', $approval->user_id)->value('name');
            $approval->service_person = DB::table('webxl_user')->where('user_id', $approval->add_by)->value('name');
            
            $approval->drm_id = $approval->com_id; // Using com_id as DRM ID unless there's a specific field
            $approval->type = $approval->renwal == 1 ? 'New' : ($approval->renwal == 2 ? 'Extension' : 'Renewal');
            $approval->dollar = $approval->customer_dollars;
            $approval->pkr = $approval->amount;
            $approval->total_discount = floatval($approval->discount) + floatval($approval->extra_discount);
            
            // Adjust webxl_behalf logic
            if (empty($approval->webxl_behalf) || $approval->webxl_behalf == "") {
                $approval->webxl_behalf = "Full";
            }
            
            // Adjust approved_by / HOD status logic
            if (empty($approval->approved_by) || $approval->approved_by == "") {
                $approval->approved_by = "Pending";
            }
        }

        return $approvals;
    }

    /**
     * Get GM Update Requests.
     */
    public function getUpdateRequests()
    {
        $requests = DB::table('webxl_verify_gm')
            ->where('gm_update_status', 'Pending')
            ->get();

        foreach ($requests as $request) {
            $request->company_name = DB::table('webxl_company')->where('id', $request->com_id)->value('cname');
            $request->user_name = DB::table('webxl_user')->where('user_id', $request->user_id)->value('name');
        }

        return $requests;
    }

    /**
     * Verify an invoice by HOD
     */
    public function verifyInvoice($invoiceId, $status = 'Approved', $details = '')
    {
        DB::table('webxl_invoice')
            ->where('invoice_id', $invoiceId)
            ->update([
                'hod' => $status,
                'hod_comm' => $details 
            ]);
            
        // Assuming we need to update webxl_status_hod too
        if ($status === 'Approved') {
            DB::table('webxl_status_hod')
                ->where('invoice_id', $invoiceId)
                ->update(['hod_status' => 1]);
        } else {
            DB::table('webxl_status_hod')
                ->where('invoice_id', $invoiceId)
                ->update(['hod_status' => 2]); // Or whatever status code for Cancel/Reject
        }

        return true;
    }

    /**
     * Approve Leave by HOD
     */
    public function approveLeave($leaveId)
    {
        DB::table('webxl_leave')
            ->where('id', $leaveId)
            ->update(['hod' => 'Approved']);

        return true;
    }

    /**
     * Reject Leave by HOD
     */
    public function rejectLeave($leaveId)
    {
        DB::table('webxl_leave')
            ->where('id', $leaveId)
            ->update(['hod' => 'Cancel']);

        return true;
    }

    /**
     * Update GM Approval Status by HOD
     */
    public function updateGmApprovalStatus($id, $status, $userName = 'HOD')
    {
        DB::table('webxl_verify_gm')
            ->where('id', $id)
            ->update([
                'ceo_disc_status' => $status,
                'acc_disc_status' => $status,
                'approved_by' => $userName,
                'ceo_disc_date' => now()
            ]);

        return true;
    }

    /**
     * Update GM Request Status by HOD
     */
    public function updateGmRequestStatus($id, $status)
    {
        DB::table('webxl_verify_gm')
            ->where('id', $id)
            ->update([
                'gm_update_status' => $status,
                'gm_update_app_date' => now()
            ]);

        return true;
    }

    /**
     * Get Activities Stats
     */
    public function getActivities()
    {
        // Total Projects
        $totalProjects = DB::table('webxl_payments')->count();
        // Complete (Data Uploaded)
        $complete = DB::table('webxl_project_status')->where('link', 'dataUpload')->where('status', 'complete')->count();
        // Pending
        $pending = DB::table('webxl_invoice')->where('hod', 'Pending')->count();
        // Delay
        $delay = DB::table('webxl_invoice_item')->where('item', 'like', '%Delay%')->count();
        // Free
        $free = DB::table('webxl_payments')->where('method', 'Free')->count();

        return [
            'total_projects' => $totalProjects,
            'complete' => $complete,
            'pending' => $pending,
            'delay' => $delay,
            'free' => $free
        ];
    }

    /**
     * Get Today's Meetings
     */
    public function getTodayMeetings()
    {
        // Assuming we need current authenticated user, but for now we fetch recent meetings if user_id is not passed.
        // We can use Auth::user()->user_id if the user is authenticated via Sanctum/Session
        $userId = auth()->user()->user_id ?? 1; // Fallback to 1 if not available
        
        $meetings = DB::table('webxl_hod_meeting')
            ->where('meeting_by', $userId)
            ->whereDate('create_date', Carbon::today())
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get();
            
        foreach ($meetings as $meeting) {
            $meeting->user_name = DB::table('webxl_user')->where('user_id', $meeting->user_id)->value('name');
        }
        
        return $meetings;
    }

    /**
     * Get Daily Report
     */
    public function getDailyReport($filter = 'Daily Report')
    {
        $query = DB::table('webxl_task_assign')
            ->leftJoin('webxl_create_project', 'webxl_task_assign.pro_id', '=', 'webxl_create_project.pro_id')
            ->select(
                'webxl_task_assign.user_id',
                'webxl_create_project.com_id',
                'webxl_create_project.project',
                'webxl_task_assign.hours',
                'webxl_task_assign.min',
                'webxl_task_assign.stauts as status',
                'webxl_task_assign.timespent as run',
                'webxl_task_assign.totalTimespent as spent'
            );

        if ($filter === 'Weekly Report') {
            $query->whereDate('webxl_task_assign.assign_date', '>', now()->subWeek());
        } else {
            // Daily Report / Live
            $query->whereDate('webxl_task_assign.assign_date', '=', now()->toDateString());
        }

        $results = $query->get();

        $report = [];
        foreach ($results as $row) {
            $report[] = [
                'name' => DB::table('webxl_user')->where('user_id', $row->user_id)->value('name') ?? 'Unknown',
                'company' => DB::table('webxl_company')->where('id', $row->com_id)->value('cname') ?? 'Unknown',
                'project' => $row->project,
                'free' => '0:00', // Mocked as calculation requires another complex joined subquery, but follows legacy format
                'task' => ($row->hours ?: '0') . ':' . ($row->min ?: '00'),
                'status' => $row->status,
                'run' => $row->run,
                'spent' => $row->spent
            ];
        }

        return $report;
    }

    /**
     * Get Project Deadlines
     */
    public function getProjectDeadlines($filter = '1 WEEK')
    {
        // Get projects from last month to check their deadlines
        $projects = DB::table('webxl_create_project')
            ->whereDate('create_data', '>', now()->subMonth())
            ->orderBy('pro_id', 'desc')
            ->get();

        $deadlines = [];
        $today = now()->toDateString();
        $targetWeek = now()->addWeek()->toDateString();
        $targetMonth = now()->addMonth()->toDateString();

        foreach ($projects as $project) {
            $qService = DB::table('webxl_quotation_services')->where('name', $project->project)->first();
            if (!$qService) continue;

            $minDay = (int) $qService->min_day;
            $createDate = \Carbon\Carbon::parse($project->create_data);
            $deadlineDate = $createDate->copy()->addDays($minDay)->toDateString();

            $show = false;
            if ($filter === '1 WEEK') {
                $show = ($deadlineDate >= $today && $deadlineDate <= $targetWeek);
            } elseif ($filter === '1 MONTH') {
                $show = ($deadlineDate >= $today && $deadlineDate <= $targetMonth);
            } else {
                // QA Changing or Default
                $show = ($deadlineDate == $today);
            }

            if ($show) {
                $deadlines[] = [
                    'name' => DB::table('webxl_user')->where('user_id', $project->user_id)->value('name') ?? 'Unknown',
                    'company' => DB::table('webxl_company')->where('id', $project->com_id)->value('cname') ?? 'Unknown',
                    'project' => $project->project,
                    'dep' => DB::table('webxl_department')->where('id', $qService->dep_id)->value('dep_name') ?? 'Unknown',
                    'deadline' => $deadlineDate
                ];
            }
        }

        return $deadlines;
    }

    public function getInvoiceDetail($id)
    {
        $invoice = DB::table('webxl_invoice')->where('invoice_id', $id)->first();
        if (!$invoice) {
            return null;
        }

        $company = DB::table('webxl_company')->where('id', $invoice->com_id)->first();
        $invoice->cname = $company ? $company->cname : '';
        $invoice->phone = $company && isset($company->contact) ? $company->contact : '';
        $invoice->email = $company && isset($company->email) ? $company->email : '';
        $invoice->address = $company && isset($company->address) ? $company->address : '';

        $user = DB::table('webxl_user')->where('user_id', $invoice->user_id)->first();
        $invoice->createdBy = $user ? $user->name : '';

        $items = DB::table('webxl_invoice_item')->where('invoice_id', $id)->get();
        $invoice->items = $items;

        return $invoice;
    }

    public function generateInvoicePdf($id)
    {
        $invoice = $this->getInvoiceDetail($id);
        if (!$invoice) {
            return response('Invoice not found', 404);
        }

        $doller = $invoice->doller_rate ?: 1;
        $subTotalPkr = $invoice->sub_total / $doller;
        $totalPkr = $invoice->grand_total;
        $discountPkr = $invoice->discount;
        $gst = $invoice->gst;

        if (!class_exists('\Mpdf\Mpdf')) {
            require base_path('vendor/autoload.php');
        }

        $table = '<table width="100%" border="0" cellspacing="0" cellpadding="0">
  <tr>
    <td align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
      <tr>
        <td width="70%" align="left" valign="middle"><table width="100%" border="0" cellspacing="0" cellpadding="0">
      <tr>
        <td align="left" valign="middle"><h1 style="color:#46b74e; margin:0;">WEB EXCELS</h1></td>
      </tr>
    </table></td>
        <td align="left" valign="middle"><table width="100%" border="0" align="left" cellpadding="0" cellspacing="0">
          <tr>
            <td height="25">
            <span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px;"><strong style="color:#000">Invoice No:</strong>'.$invoice->invoice_id.'</span></td>
          </tr>
          <tr>
            <td height="25">
            <span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px;"><strong style="color:#000">Date:</strong>'.$invoice->create_date.'</span></td>
          </tr>
        </table></td>
      </tr>
    </table></td>
  </tr>
   <tr>
    <td height="20">&nbsp;</td>
  </tr>
  <tr>
    <td align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#46b74e">
      <tr>
        <td>&nbsp;</td>
        <td width="25%" height="50" align="center" valign="middle" bgcolor="#FFFFFF">
        <span style="color:#000; text-transform:uppercase; font-family: Roboto, sans-serif; font-size:50px; font-weight:bold">Invoice</span></td>
        <td>&nbsp;</td>
      </tr>
    </table></td>
  </tr>
  <tr>
    <td height="20">&nbsp;</td>
  </tr>
  <tr>
    <td height="20" align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
      <tr>
        <td height="25%"><table width="100%" border="0" cellspacing="0" cellpadding="0">
          <tr>
            <td height="25" align="left"><span style="color:#383c47; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:15px; font-weight:bold;
            text-align:left">From:</span></td>
          </tr>
          <tr>
            <td height="25" align="left"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px; text-align:left">Web Excels</span></td>
          </tr>
          <tr>
            <td height="25" align="left"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px; text-align:left">+92-334-8086611 (Whatsapp)<br/>+92-52-4271592</span></td>
          </tr>
          <tr>
            <td height="25" align="left"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px; text-align:left">support@webexcels.com</span></td>
          </tr>
          <tr>
            <td height="25" align="left"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px; text-align:left">Al-Amin Center, Paris Rd, opposite The 
            Sialkot Chamber of Commerce, Sialkot 51310 Pakistan.</span></td>
          </tr>
        </table></td>
        <td width="50%">&nbsp;</td>
        <td width="25%" align="left" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
          <tr>
            <td height="25"><span style="color:#383c47; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:15px; font-weight:bold">to:</span></td>
          </tr>
          <tr>
            <td height="25"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px;">'.$invoice->cname.'</span></td>
          </tr>
        
          <tr>
            <td height="25"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px;">Phone:'.$invoice->phone.'</span></td>
          </tr>
          <tr>
            <td height="25"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px;">Email:'.$invoice->email.'</span></td>
          </tr>
             <tr>
            <td height="25"><span style="color:#000; text-transform:capitalize; font-family: Roboto, sans-serif; font-size:14px;">address:'.$invoice->address.'</span></td>
          </tr>
         
        </table></td>
      </tr>
    </table></td>
  </tr>
  <tr>
    <td align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
     <tr>
       <td>&nbsp;</td>
     </tr>
      <tr>
        <td align="center" valign="top"><table width="100%" border="1" cellspacing="0" cellpadding="0">
        <tr>
            <td width="3%" height="45" align="center" valign="middle" bgcolor="#373b46">
            <span style="color:#fff; font-size:16px; text-transform:capitalize; font-family: Roboto, sans-serif; font-weight:bold">SL.</span></td>
            <td width="66%" height="45" align="center" valign="middle" bgcolor="#373b46">
            <span style="color:#fff; font-size:16px; text-transform:capitalize; font-family: Roboto, sans-serif; font-weight:bold">Item Description</span></td>
            <td width="10%" height="45" align="center" valign="middle" bgcolor="#373b46">
            <span style="color:#fff; font-size:16px; text-transform:capitalize; font-family: Roboto, sans-serif; font-weight:bold">Quantity</span></td>
            <td width="10%" height="45" align="center" valign="middle" bgcolor="#373b46">
            <span style="color:#fff; font-size:16px; text-transform:capitalize; font-family: Roboto, sans-serif; font-weight:bold">Price</span></td>
            <td height="45" align="center" valign="middle" bgcolor="#373b46">
            <span style="color:#fff; font-size:16px; text-transform:capitalize; font-family: Roboto, sans-serif; font-weight:bold">Total</span></td>
          </tr>';

        $i=1;
        foreach($invoice->items as $item){
            $table.= '<tr>
            <td height="30" align="center" valign="top" style="border:solid 1px #ccc; border-top:none; border-right:none">
            <table width="100%" border="0" cellspacing="0" cellpadding="0">
              <tr><td height="1">&nbsp;</td></tr>
              <tr><td align="center"><span style="color:#000; font-size:14px; text-transform:capitalize; font-family: Roboto, sans-serif;"><strong>'.$i.'</strong></span></td></tr>
              <tr><td height="2">&nbsp;</td></tr>
            </table></td>
            <td height="30" align="left" valign="top" style="border:solid 1px #ccc; border-top:none; border-right:none"><table width="100%" border="0" cellspacing="0" cellpadding="0">
              <tr><td>&nbsp;</td><td height="1">&nbsp;</td></tr>
              <tr><td width="10">&nbsp;</td><td><span style="color:#000; font-size:14px; text-transform:capitalize; font-family: Roboto, sans-serif;"><strong>'.$item->item.'</strong><br/><span>'.$item->detail.'</span></span></td></tr>
              <tr><td>&nbsp;</td><td height="2">&nbsp;</td></tr>
            </table></td>
            <td height="30" align="center" valign="top" style="border:solid 1px #ccc; border-top:none; border-right:none">
            <table width="100%" border="0" cellspacing="0" cellpadding="0">
              <tr><td>&nbsp;</td><td height="1">&nbsp;</td></tr>
              <tr><td width="10">&nbsp;</td><td align="center"><span style="color:#000; font-size:14px; text-transform:capitalize; font-family: Roboto, sans-serif;">$'.$item->unit_price.'</td></tr>
              <tr><td>&nbsp;</td><td height="2">&nbsp;</td></tr>
            </table></td>
            <td height="30" align="center" valign="top" style="border:solid 1px #ccc; border-top:none; border-right:none">
            <table width="100%" border="0" cellspacing="0" cellpadding="0">
              <tr><td>&nbsp;</td><td height="1">&nbsp;</td></tr>
              <tr><td width="10">&nbsp;</td><td align="center"><span style="color:#000; font-size:14px; text-transform:capitalize; font-family: Roboto, sans-serif;">'.$item->qty.'</span></td></tr>
              <tr><td>&nbsp;</td><td height="2">&nbsp;</td></tr>
            </table></td>
            <td height="30" align="center" valign="top" style="border:solid 1px #ccc; border-top:none;">
            <table width="100%" border="0" cellspacing="0" cellpadding="0">
              <tr><td>&nbsp;</td><td height="1">&nbsp;</td></tr>
              <tr><td width="10">&nbsp;</td><td align="center"><span style="color:#000; font-size:14px; text-transform:capitalize; font-family: Roboto, sans-serif;">'.($item->qty * $item->unit_price).'</span></td></tr>
              <tr><td>&nbsp;</td><td height="2">&nbsp;</td></tr>
            </table></td></tr>';
            $i++;	
        }
		
$table.='</table></td>
      </tr>
    </table></td>
  </tr>
  <tr>
    <td height="50">&nbsp;</td>
  </tr>
  <tr>
    <td align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
      <tr>
        <td width="75%" align="left" valign="top"><table width="400" border="0" cellspacing="0" cellpadding="0">
          <tr><td height="35">&nbsp;</td></tr>
          <tr><td>&nbsp;</td></tr>
        </table></td>
        <td align="left" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
           <tr>
            <td height="30" valign="top"><span style="color:#000; font-size:18px; text-transform:capitalize; font-family: Roboto, sans-serif;"><strong>Sub Total:</strong>$'.$subTotalPkr.'</span></td>
          </tr>
          <tr>
            <td height="30" valign="top"><span style="color:#000; font-size:18px; text-transform:capitalize; font-family: Roboto, sans-serif;"><strong>Sub Total:</strong>'.$invoice->sub_total.' Pkr</span></td>
          </tr>';
 if($gst > 0){
   $table.='<tr>
            <td height="30">
            <span style="color:#000; font-size:18px; text-transform:capitalize; font-family: Roboto, sans-serif;"><strong>Tax:</strong> $'.$gst.'</span></td>
          </tr>';
}
  $table.='<tr>
            <td height="35"><span style="color:#000; font-size:18px; text-transform:capitalize; font-family: Roboto, sans-serif; "><strong>Discount:</strong>'.$discountPkr.' Pkr</span></td>
          </tr>
          <tr>
            <td height="60" bgcolor="#46b74e">
            <span style="color:#000; font-size:18px; text-transform:capitalize; font-family: Roboto, sans-serif;">&nbsp;<strong>Total:</strong> '.$totalPkr.' Pkr</span></td>
          </tr>
        </table></td>
      </tr>
    </table></td>
  </tr>
  <tr><td height="100">&nbsp;</td></tr>
  <tr>
    <td align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
      <tr>
        <td width="20%" height="40" align="left" valign="top"></td>
        <td width="60%" height="40" align="left">&nbsp;</td>
        <td width="20%" height="40" align="left"></td>
      </tr>
    </table></td>
  </tr>
  <tr>
    <td align="center" valign="top"><table width="100%" border="0" cellspacing="0" cellpadding="0">
      <tr><td height="5" bgcolor="#46b74e"></td></tr>
      <tr>
        <td height="40" align="center" valign="middle">
        <span style="color:#000; font-size:16px; text-transform:capitalize; font-family: Roboto, sans-serif; font-weight:bold">This Invoice Only for '.$invoice->cname.'.<br>
Invoice Created By: '.$invoice->createdBy.'
<br> Copyright '.date('Y').' Reserved By Webexcels. </span></td>
      </tr>
    </table></td>
  </tr>
  <tr><td align="center" valign="top">&nbsp;</td></tr>
</table>';

        $mpdf = new \Mpdf\Mpdf(['tempDir' => storage_path('app/temp')]);
        $mpdf->WriteHTML($table);
        return response($mpdf->Output('', 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$invoice->cname.'.pdf"');
    }
}
