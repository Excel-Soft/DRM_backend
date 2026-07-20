<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Department;
use App\Models\User;

class DelayProjectController extends Controller
{
    public function getFilters()
    {
        $departments = Department::select('id', 'name')->get();
        // Users for sale_person, where roleId != 54
        $salePersons = User::where('roleId', '!=', 54)->select('user_id', 'name')->get();
        // Cities from webxl_attribute where refId = '10'
        $cities = DB::table('webxl_attribute')->where('refId', '10')->select('name')->get();

        return response()->json([
            'status' => 'success',
            'departments' => $departments,
            'sale_persons' => $salePersons,
            'cities' => $cities,
        ]);
    }

    public function index(Request $request)
    {
        $filter = $request->input('filter', 'Ab-Doc');
        $departmentId = $request->input('dep_delay_project_report');
        $cityFilter = $request->input('city_fillter');
        $salePerson = $request->input('sale_person');
        $startDate = $request->input('startData');
        $endDate = $request->input('endData');

        $query = DB::table('webxl_create_project')
            ->join('webxl_company', 'webxl_create_project.com_id', '=', 'webxl_company.id')
            ->leftJoin('webxl_user', 'webxl_create_project.user_id', '=', 'webxl_user.user_id')
            ->select(
                'webxl_create_project.pro_id',
                'webxl_create_project.user_id',
                'webxl_create_project.com_id',
                'webxl_create_project.project',
                'webxl_create_project.create_data',
                'webxl_company.cname as company_name',
                'webxl_user.name as user_name'
            )
            ->whereDate('webxl_create_project.create_data', '>', now()->subMonths(3));
            
        if ($salePerson && $salePerson !== 'All') {
            $query->where('webxl_create_project.user_id', $salePerson);
        }

        $projects = $query->get();
        $results = [];

        $counts = [
            'Ab-Doc' => 0,
            'Vas-Doc' => 0,
            'Vas-Doc-Dep' => 0,
            'Hod' => 0,
            'Dep-Not-Assign' => 0,
            'Not-Start' => 0,
            'Qa-Dep' => 0,
            'Vf-Dep' => 0,
        ];

        foreach ($projects as $company) {
            $pro_id = $company->pro_id;
            $com_id = $company->com_id;
            $project_name = $company->project;
            $create_data = $company->create_data;
            
            if (in_array(trim($project_name), ['Domain Registration', 'Domain  Registration', 'Hosting Plan', 'SSL Certificate', '1 Year'])) {
                continue;
            }

            $qs = DB::table('webxl_quotation_services')->where('name', 'LIKE', $project_name)->first();
            $min_day = $qs ? $qs->min_day : 0;
            
            $new_end_date = date('d-m-Y', strtotime($create_data . '+' . $min_day . ' days'));
            $daysleft = 0;
            if ($new_end_date != '01-01-1970') {
                $future = strtotime($new_end_date);
                $timefromdb = strtotime(date('d-m-Y'));
                $timeleft = $future - $timefromdb;
                $daysleft = round((($timeleft/24)/60)/60);
            }

            $delayProject = '';
            $delayFinish = '';
            $delayCreate = '';
            $include = false;

            if ($filter == 'Ab-Doc') {
                $gmdoc = DB::table('webxl_verify_gm')
                    ->where('com_id', $com_id)
                    ->whereNotIn('com_id', function($q) {
                        $q->select('com_id')->from('webxl_gm_doc');
                    })->first();
                    
                if ($gmdoc) {
                    $nextDay = date('Y-m-d', strtotime($gmdoc->create_date . '+ 2 days'));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Ab-Doc';
                        $delayFinish = date('d-m-Y', strtotime($nextDay));
                        $delayCreate = date('d-m-Y', strtotime($gmdoc->create_date));
                        $include = true;
                    }
                }
            } 
            elseif ($filter == 'Vas-Doc') {
                $vasdoc = DB::table('webxl_project_status')
                    ->where('com_id', $com_id)->where('pro_id', $pro_id)
                    ->where('status', 'Documents Panding')
                    ->select('pro_update', DB::raw('DATE_ADD(pro_update, INTERVAL 1 DAY) as laterDate'))
                    ->first();
                if ($vasdoc) {
                    $nextDay = date('Y-m-d', strtotime($vasdoc->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Doc Pending';
                        $delayFinish = date('d-m-Y', strtotime($vasdoc->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($vasdoc->pro_update));
                        $comPro = DB::table('webxl_create_project')->where('pro_id', $pro_id)->first();
                        if ($comPro) {
                            $u = DB::table('webxl_user')->where('user_id', $comPro->user_id)->first();
                            $company->user_name = $u ? $u->name : $company->user_name;
                        }
                        $include = true;
                    }
                }
            }
            elseif ($filter == 'Vas-Doc-Dep') {
                $vasdoc = DB::table('webxl_project_status')
                    ->where('com_id', $com_id)->where('pro_id', $pro_id)
                    ->where('status', 'verify Data')->where('mag_verify', '0')
                    ->select('pro_update', DB::raw('DATE_ADD(pro_update, INTERVAL 1 DAY) as laterDate'))
                    ->first();
                if ($vasdoc) {
                    $nextDay = date('Y-m-d', strtotime($vasdoc->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Vas-Doc-Dep';
                        $delayFinish = date('d-m-Y', strtotime($vasdoc->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($vasdoc->pro_update));
                        $include = true;
                    }
                }
            }
            elseif ($filter == 'Hod') {
                $hod = DB::table('webxl_status_hod')
                    ->where('com_id', $com_id)->where('hod_status', '0')
                    ->select('update_date', DB::raw('DATE_ADD(update_date, INTERVAL 1 DAY) as laterDate'))
                    ->first();
                if ($hod) {
                    $nextDay = date('Y-m-d', strtotime($hod->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Hod';
                        $delayFinish = date('d-m-Y', strtotime($hod->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($hod->update_date));
                        $include = true;
                    }
                }
            }
            elseif ($filter == 'Dep-Not-Assign') {
                $dep = DB::table('webxl_project_status')
                    ->where('com_id', $com_id)->where('pro_id', $pro_id)
                    ->where('status', 'Start Work')->where('mag_verify', '1')
                    ->whereNotIn('pro_id', function($q) {
                        $q->select('pro_id')->from('webxl_task_assign');
                    })
                    ->select('pro_update', DB::raw('DATE_ADD(pro_update, INTERVAL 2 DAY) as laterDate'))
                    ->first();
                if ($dep) {
                    $nextDay = date('Y-m-d', strtotime($dep->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Dep Not Assign';
                        $delayFinish = date('d-m-Y', strtotime($dep->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($dep->pro_update));
                        $include = true;
                    }
                }
            }
            elseif ($filter == 'Not-Start') {
                $notstart = DB::table('webxl_task_assign')
                    ->where('pro_id', $pro_id)->where('stauts', 'panding')
                    ->select('user_id', 'assign_date', DB::raw('DATE_ADD(assign_date, INTERVAL 1 DAY) as laterDate'))
                    ->first();
                if ($notstart) {
                    $nextDay = date('Y-m-d', strtotime($notstart->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Not Start';
                        $delayFinish = date('d-m-Y', strtotime($notstart->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($notstart->assign_date));
                        $u = DB::table('webxl_user')->where('user_id', $notstart->user_id)->first();
                        $company->user_name = $u ? $u->name : $company->user_name;
                        $include = true;
                    }
                }
            }
            elseif ($filter == 'Qa-Dep') {
                $qa = DB::table('webxl_task_assign')
                    ->where('pro_id', $pro_id)->where('mng_status', 'complete')->whereNull('qa_status')
                    ->select('mng_date', DB::raw('DATE_ADD(mng_date, INTERVAL 1 DAY) as laterDate'))
                    ->first();
                if ($qa) {
                    $nextDay = date('Y-m-d', strtotime($qa->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Qa-Dep';
                        $delayFinish = date('d-m-Y', strtotime($qa->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($qa->mng_date));
                        $include = true;
                    }
                }
            }
            elseif ($filter == 'Vf-Dep') {
                $vf = DB::table('webxl_task_assign')
                    ->where('pro_id', $pro_id)->where('qa_status', '1')->whereNull('fy_status')
                    ->select('qa_date', DB::raw('DATE_ADD(qa_date, INTERVAL 1 DAY) as laterDate'))
                    ->first();
                if ($vf) {
                    $nextDay = date('Y-m-d', strtotime($vf->laterDate));
                    if ($nextDay <= date('Y-m-d')) {
                        $delayProject = 'Vf-Dep';
                        $delayFinish = date('d-m-Y', strtotime($vf->laterDate));
                        $delayCreate = date('d-m-Y', strtotime($vf->qa_date));
                        $include = true;
                    }
                }
            }

            if ($include) {
                if ($startDate && $endDate) {
                    $cDate = date('Y-m-d', strtotime($delayCreate));
                    if ($cDate < $startDate || $cDate > $endDate) {
                        continue;
                    }
                }

                // If department filter is active
                if ($departmentId) {
                    // Check if department matches. Wait, where is department assigned?
                    // Usually task_assign or project_status, but we don't have department easily here.
                    // For now, assume if not matching we continue. But actually, old code didn't filter by dep_delay_project_report in the query.
                    // Actually old code just POSTs but doesn't seem to use `dep_delay_project_report` in the specific delay queries, or it was handled via JS? No, the view had the select but the queries in `func.php` don't use it! We'll just ignore it like old code.
                }

                $results[] = [
                    'id' => uniqid(),
                    'company' => $company->company_name ?? 'Unknown',
                    'project' => $project_name,
                    'person' => $company->user_name ?? 'Unknown',
                    'delay' => $delayProject,
                    'create_date' => $delayCreate,
                    'finish_date' => $delayFinish,
                    'days_left' => $daysleft,
                ];
                $counts[$filter]++;
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $results,
            'counts' => $counts,
            'active_filter' => $filter
        ]);
    }
}
