<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BotController extends Controller
{
    private function username($userId)
    {
        $user = DB::table('webxl_user')->where('user_id', $userId)->first();
        return $user ? $user->name : 'Unknown';
    }

    public function legacyMessage(Request $request)
    {
        $inputData = $request->input('txt');
        $comDetailidSpe = explode("#", $inputData);
        
        if (count($comDetailidSpe) > 1) {
            $input = $comDetailidSpe[0];
            $inputSearch = $comDetailidSpe[1] ?? null;
            $inputSearch2 = $comDetailidSpe[2] ?? null;
            $inputSearch3 = $comDetailidSpe[3] ?? null;
        } else {
            $input = $inputData;
            $inputSearch = null;
            $inputSearch2 = null;
            $inputSearch3 = null;
        }

        if ($input === 'Start Chat Bot') {
            $data = '';
            $hints = DB::table('webxl_bot_hints')->orderBy('id', 'asc')->get();
            foreach ($hints as $rowu) {
                $data .= '<b>Command No</b> : ' . $rowu->id . '<br>';
                $data .= '<b>Commands Input</b> : ' . $rowu->questions . '<br>';
                $data .= '<b>Commands Detail</b> : ' . $rowu->detail . '<br><p class="text-center mx-auto mb-0">***</p>';
            }
            return response()->json(['message' => $data]);
        }

        $hint = DB::table('webxl_bot_hints')
            ->where('questions', 'LIKE', '%' . $input . '%')
            ->orWhere('id', 'LIKE', '%' . $input . '%')
            ->first();

        if ($hint) {
            $answers = $hint->answers;
            $dataAll = '';
            $n = 0;

            switch ($answers) {
                case 'Active Users':
                    if ($inputSearch) {
                        $user = DB::table('webxl_user')->where('officeNumber', $inputSearch)->first();
                        if ($user) {
                            $dataAll .= '<b>User Id</b> : ' . $user->user_id . '<br>';
                            $dataAll .= '<b>Att Id</b> : ' . $user->att_id . '<br>';
                            $dataAll .= '<b>Name</b> : ' . $user->name . '<br>';
                            $dataAll .= '<b>Mobile</b> : ' . $user->officeNumber . '<br>';
                            $dataAll .= '<b>Join Date</b> : ' . $user->joinDate . '<br>';
                            $dataAll .= '<b>Net Salary</b> : ' . $user->netSalary . '<br>';
                            $dataAll .= '<b>Email</b> : ' . $user->email . '<br><br>';
                        }
                    } else {
                        $users = DB::table('webxl_user')->where('roleId', '!=', '54')->orderBy('gender', 'asc')->get();
                        foreach ($users as $user) {
                            $n++;
                            $dataAll .= '<b>No</b> : ' . $n . '<br>';
                            $dataAll .= '<b>User Id</b> : ' . $user->user_id . '<br>';
                            $dataAll .= '<b>Att Id</b> : ' . $user->att_id . '<br>';
                            $dataAll .= '<b>Name</b> : ' . $user->name . '<br>';
                            $dataAll .= '<b>Mobile</b> : ' . $user->officeNumber . '<br>';
                            $dataAll .= '<b>Join Date</b> : ' . $user->joinDate . '<br>';
                            $dataAll .= '<b>Net Salary</b> : ' . $user->netSalary . '<br>';
                            $dataAll .= '<b>Email</b> : ' . $user->email . '<br><br>';
                        }
                        $dataAll .= 'Get unique data through : <span class="text-emerald-500">' . $answers . '#mobile number</span><br><br>';
                    }
                    return response()->json(['message' => $dataAll]);

                case 'Show Password':
                    if ($inputSearch) {
                        $login = DB::table('webxl_login')->where('username', $inputSearch)->first();
                        if ($login) {
                            $dataAll .= '<b>User Id</b> : ' . $login->user_id . '<br>';
                            $dataAll .= '<b>Name</b> : ' . $this->username($login->user_id) . '<br>';
                            $dataAll .= '<b>Username</b> : ' . $login->username . '<br>';
                            $dataAll .= '<b>Password</b> : ' . $login->password . '<br>';
                            $dataAll .= '<b>Last Login</b> : ' . $login->last_login . '<br><br>';
                        }
                    } else {
                        $logins = DB::table('webxl_login')->whereNotNull('last_login')->orderBy('id', 'asc')->get();
                        foreach ($logins as $login) {
                            $n++;
                            $dataAll .= '<b>No</b> : ' . $n . '<br>';
                            $dataAll .= '<b>User Id</b> : ' . $login->user_id . '<br>';
                            $dataAll .= '<b>Name</b> : ' . $this->username($login->user_id) . '<br>';
                            $dataAll .= '<b>Username</b> : ' . $login->username . '<br>';
                            $dataAll .= '<b>Password</b> : ' . $login->password . '<br>';
                            $dataAll .= '<b>Last Login</b> : ' . $login->last_login . '<br><br>';
                        }
                        $dataAll .= 'Get unique data through : <span class="text-emerald-500">' . $answers . '#mobile number</span><br><br>';
                    }
                    return response()->json(['message' => $dataAll]);

                case 'Due Payment':
                    if ($inputSearch) {
                        $invoices = DB::table('webxl_invoice')->where('cname', $inputSearch)->whereRaw('grand_total > pay')->orderBy('invoice_id', 'asc')->get();
                    } else {
                        $invoices = DB::table('webxl_invoice')->whereRaw('grand_total > pay')->orderBy('invoice_id', 'asc')->get();
                    }
                    
                    foreach ($invoices as $invoice) {
                        $n++;
                        $dataAll .= '<b>No</b> : ' . $n . '<br>';
                        $dataAll .= '<b>Invoice Id</b> : ' . $invoice->invoice_id . '<br>';
                        $dataAll .= '<b>Com Id</b> : ' . $invoice->com_id . '<br>';
                        $dataAll .= '<b>Company</b> : ' . $invoice->cname . '<br>';
                        $dataAll .= '<b>Person</b> : ' . $this->username($invoice->user_id) . '<br>';
                        $dataAll .= '<b>Sub Total</b> : ' . $invoice->sub_total . '<br>';
                        $dataAll .= '<b>Discount</b> : ' . $invoice->discount . '<br>';
                        $dataAll .= '<b>Grand Total</b> : ' . $invoice->grand_total . '<br>';
                        $dataAll .= '<b>Pay</b> : ' . $invoice->pay . '<br>';
                        $dataAll .= '<b>Due</b> : ' . round(($invoice->grand_total - $invoice->pay), 0) . '<br>';
                        $dataAll .= '<b>Create Date</b> : ' . $invoice->create_date . '<br><br>';
                    }
                    
                    if (!$inputSearch) {
                        $dataAll .= 'Get unique data through : <span class="text-emerald-500">' . $answers . '#company name</span><br><br>';
                    }
                    return response()->json(['message' => $dataAll]);

                case 'User Yearly Leaves':
                    $totalLeaves = 0;
                    if ($inputSearch) {
                        $leaves = DB::table('webxl_attendance_month')
                            ->where('user_id', $inputSearch)
                            ->whereRaw("STR_TO_DATE(CONCAT(`year`, '-', `month`, '-01'), '%Y-%m-%d') BETWEEN ? AND ?", ["{$inputSearch2}-01", "{$inputSearch3}-01"])
                            ->get();
                            
                        foreach ($leaves as $leave) {
                            $n++;
                            $totalLeaves += $leave->leaves;
                            $dataAll .= '<b>No</b> : ' . $n . '<br>';
                            $dataAll .= '<b>Date</b> : ' . $leave->month . '-' . $leave->year . '<br>';
                            $dataAll .= '<b>Leaves</b> : ' . $leave->leaves . '<br>';
                        }
                        $dataAll .= '<b>Person</b> : ' . $this->username($inputSearch) . '<br>';
                        $dataAll .= '<b>Total Leaves</b> : ' . $totalLeaves . '<br>';
                        $dataAll .= '<b>Pending Leaves</b> : ' . (24 - $totalLeaves) . '<br>';
                    } else {
                        $currentMonthYear = date('Y-n');
                        $lastMonthYear = date('Y-n', strtotime('-1 year'));
                        $leaves = DB::table('webxl_attendance_month')
                            ->selectRaw('Sum(leaves) As totalLeaves, month, year, user_id')
                            ->whereRaw("CONCAT(`year`, '-', `month`) BETWEEN ? AND ?", [$lastMonthYear, $currentMonthYear])
                            ->groupBy('user_id', 'month', 'year')
                            ->get();
                            
                        foreach ($leaves as $leave) {
                            $n++;
                            $dataAll .= '<b>No</b> : ' . $n . '<br>';
                            $dataAll .= '<b>User Id</b> : ' . $leave->user_id . '<br>';
                            $dataAll .= '<b>Person</b> : ' . $this->username($leave->user_id) . '<br>';
                            $dataAll .= '<b>Date</b> : ' . $lastMonthYear . '-' . $currentMonthYear . '<br>';
                            $dataAll .= '<b>Leaves</b> : ' . $leave->totalLeaves . '<br>';
                            $dataAll .= '<b>Pending Leaves</b> : ' . (24 - $leave->totalLeaves) . '<br>';
                        }
                        $dataAll .= 'Get unique data through : <span class="text-emerald-500">' . $answers . '#user id#start(Year-Month)#endDate(Year-Month)</span><br><br>';
                    }
                    return response()->json(['message' => $dataAll]);

                case 'User Penalties':
                    $totalAmount = 0;
                    if ($inputSearch) {
                        $inputSearch2 = date('Y-m', strtotime($inputSearch2));
                        $inputSearch3 = date('Y-m', strtotime($inputSearch3));
                        $penalties = DB::table('webxl_penalty')
                            ->where('user_id', $inputSearch)
                            ->whereRaw("DATE_FORMAT(date, '%Y-%m') >= ?", [$inputSearch2])
                            ->whereRaw("DATE_FORMAT(date, '%Y-%m') <= ?", [$inputSearch3])
                            ->get();
                            
                        foreach ($penalties as $penalty) {
                            $n++;
                            $totalAmount += $penalty->amount;
                            $dataAll .= '<b>No</b> : ' . $n . '<br>';
                            $dataAll .= '<b>Date</b> : ' . $penalty->date . '<br>';
                            $dataAll .= '<b>Head</b> : ' . $penalty->head . '<br>';
                            $dataAll .= '<b>Amount</b> : ' . $penalty->amount . '<br>';
                            $dataAll .= '<b>Confirm</b> : ' . $penalty->Confirm . '<br>';
                        }
                        $dataAll .= '<b>Person</b> : ' . $this->username($inputSearch) . '<br>';
                        $dataAll .= '<b>Total Amount</b> : ' . $totalAmount . '<br>';
                    } else {
                        $penalties = DB::table('webxl_penalty')
                            ->selectRaw('SUM(amount) AS totalamount, YEAR(date) AS year, MONTH(date) AS month')
                            ->groupByRaw('YEAR(date), MONTH(date)')
                            ->get();
                            
                        foreach ($penalties as $penalty) {
                            $n++;
                            $totalAmount += $penalty->totalamount;
                            $dataAll .= '<b>No</b> : ' . $n . '<br>';
                            $dataAll .= '<b>Date</b> : ' . $penalty->year . '-' . $penalty->month . '<br>';
                            $dataAll .= '<b>Amount</b> : ' . $penalty->totalamount . '<br>';
                        }
                        $dataAll .= '<b>Total Amount</b> : ' . $totalAmount . '<br>';
                        $dataAll .= 'Get unique data through : <span class="text-emerald-500">' . $answers . '#user id#start(Year-Month-Day)#endDate(Year-Month-Day)</span><br><br>';
                    }
                    return response()->json(['message' => $dataAll]);

                case 'User Current Increment':
                    // This is basically a copy of User Yearly Leaves in the old code
                    return response()->json(['message' => "Increment module logic is similar to Yearly Leaves. Check your history."]);

                default:
                    return response()->json(['message' => 'No data in this command?']);
            }
        } else {
            return response()->json(['message' => "<b>'{$inputData}'</b> Sorry there is no data against this input?"]);
        }
    }

    public function aiChat(Request $request)
    {
        $message = strtolower($request->input('message'));
        $reply = "";

        // Keyword-based rule system for DRM related logic
        if (strpos($message, 'hello') !== false || strpos($message, 'hi') !== false) {
            $reply = "Hello! I am your DRM Chatbot. I can help you understand the DRM logic, such as how leaves are calculated, what PMS projects are, or how to manage related customers. What would you like to know?";
        } elseif (strpos($message, 'leave') !== false) {
            $reply = "<b>Leaves Logic:</b> Each user receives 24 leaves per year. The 'User Yearly Leaves' command in the main Bot System shows how many leaves have been taken and how many are pending. HODs can approve or reject leaves.";
        } elseif (strpos($message, 'pms') !== false || strpos($message, 'project') !== false) {
            $reply = "<b>PMS (Project Management System):</b> The Assign PMS Project module allows distributing projects to managers within a department using specific ratios (like 16:9). Projects can be Tracked as Running, Pending, or Delayed.";
        } elseif (strpos($message, 'penalty') !== false || strpos($message, 'penalties') !== false) {
            $reply = "<b>Penalties:</b> Penalties are tracked monthly. If a user arrives late or violates a rule, a penalty amount is recorded. You can view user penalties in the main Bot System.";
        } elseif (strpos($message, 'customer') !== false) {
            $reply = "<b>Related Customers:</b> You can manage related customers and assign GMs in the Related Customers module. It allows searching, adding GM details, and disabling companies from the pool.";
        } elseif (strpos($message, 'invoice') !== false || strpos($message, 'due') !== false) {
            $reply = "<b>Due Payments:</b> The system calculates Due Payments by subtracting the Paid Amount from the Grand Total. You can search for due payments using the 'Due Payment' command.";
        } elseif (strpos($message, 'promotion') !== false) {
            $reply = "<b>Promotions:</b> The Promotions module manages promotional packages and ranks. Items can be toggled active/deactive and their ranks can be updated instantly.";
        } else {
            $reply = "I'm sorry, I don't have information on that yet. I am currently a keyword-based bot. Try asking about <b>leaves, pms projects, penalties, customers, invoices,</b> or <b>promotions</b>.";
        }

        return response()->json(['message' => $reply]);
    }
}
