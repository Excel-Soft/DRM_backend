<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ProjectStatus;
use App\Models\CreateProject;
use App\Models\TaskAssign;
use App\Models\TasksList;
use App\Models\WorkSpace;
use App\Models\TaskGroup;
use App\Models\TaskLinks;
use App\Models\Company;
use App\Models\Invoice;

class PMSController extends Controller
{
    // 1. Projects List Activity
    public function getProjectsList(Request $request)
    {
        // Equivalent to allPmsSettingCompines() and allPmsDepProjects()
        // Here we just fetch the data. The frontend will filter it based on roles/departments.
        $projects = DB::table('webxl_project_status')
            ->where('mag_verify', 1)
            ->orderBy('pro_id', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20);
            
        // Assuming we need to enrich this with CreateProject and Company details
        foreach ($projects->items() as $project) {
            $proData = CreateProject::where('pro_id', $project->pro_id)->first();
            if ($proData) {
                $project->project_name = $proData->project;
                $project->user_id = $proData->user_id;
            }
            $comData = Company::find($project->com_id);
            if ($comData) {
                $project->company_name = $comData->cname;
            }
        }
        
        return response()->json([
            'projects' => $projects->items(),
            'pagination' => [
                'total' => $projects->total(),
                'current_page' => $projects->currentPage(),
                'last_page' => $projects->lastPage(),
                'per_page' => $projects->perPage(),
            ]
        ]);
    }

    // 2. Running Projects
    public function getRunningProjects(Request $request)
    {
        $userId = $request->user()->user_id;
        
        $query = DB::table('webxl_create_project')
            ->leftJoin('webxl_project_status', 'webxl_create_project.pro_id', '=', 'webxl_project_status.pro_id')
            ->leftJoin('webxl_invoice', 'webxl_create_project.com_id', '=', 'webxl_invoice.com_id')
            ->select(
                'webxl_create_project.pro_id',
                'webxl_create_project.project',
                'webxl_create_project.manager',
                'webxl_create_project.user_id',
                'webxl_create_project.com_id',
                'webxl_project_status.status',
                'webxl_project_status.pro_update',
                'webxl_invoice.invoice_id',
                'webxl_invoice.grand_total',
                'webxl_invoice.pay'
            )
            ->where('webxl_create_project.user_id', $userId)
            ->groupBy('webxl_project_status.pro_id')
            ->orderBy('webxl_invoice.com_id', 'desc');

        $projects = $query->paginate(15);
        
        return response()->json($projects);
    }

    // 3. Pending Projects
    public function getPendingProjects(Request $request)
    {
        $userId = $request->user()->user_id;
        
        $query = DB::table('webxl_project_status')
            ->leftJoin('webxl_create_project', 'webxl_project_status.pro_id', '=', 'webxl_create_project.pro_id')
            ->leftJoin('webxl_status_hod', 'webxl_project_status.com_id', '=', 'webxl_status_hod.com_id')
            ->select(
                'webxl_project_status.pro_id',
                'webxl_project_status.product',
                'webxl_project_status.assign_user',
                'webxl_project_status.status',
                'webxl_project_status.com_id',
                'webxl_project_status.link',
                'webxl_project_status.pro_update',
                'webxl_project_status.mag_verify',
                'webxl_create_project.project',
                'webxl_create_project.user_id',
                'webxl_status_hod.hod_status'
            )
            ->where('webxl_project_status.assign_user', $userId)
            ->groupBy('webxl_project_status.pro_id')
            ->orderBy('webxl_project_status.pro_id', 'desc');

        $projects = $query->paginate(15);
        
        return response()->json($projects);
    }

    // 4. Task History
    public function getProjectTasksHistory(Request $request)
    {
        $userId = $request->user()->user_id;

        $query = DB::table('webxl_task_assign')
            ->leftJoin('webxl_create_project', 'webxl_task_assign.pro_id', '=', 'webxl_create_project.pro_id')
            ->leftJoin('webxl_task_links', function($join) {
                $join->on('webxl_task_assign.pro_id', '=', 'webxl_task_links.pro_id')
                     ->on('webxl_task_assign.id', '=', 'webxl_task_links.task_id');
            })
            ->select(
                'webxl_task_assign.id',
                'webxl_task_assign.user_id',
                'webxl_task_assign.task_id',
                'webxl_task_assign.pro_id',
                'webxl_task_assign.hours',
                'webxl_task_assign.min',
                'webxl_task_assign.links',
                'webxl_task_assign.assign_date',
                'webxl_task_assign.stauts',
                'webxl_task_assign.timespent',
                'webxl_task_assign.totalTimespent',
                'webxl_create_project.com_id',
                'webxl_create_project.project',
                'webxl_task_links.id AS link_id',
                'webxl_task_links.link AS total_links'
            )
            ->where('webxl_task_assign.user_id', $userId)
            ->orderBy('webxl_task_assign.task_id', 'desc');

        $history = $query->paginate(15);
        
        return response()->json($history);
    }

    // 5. Workspaces
    public function getWorkspaces(Request $request)
    {
        // Workspaces have ref_id = 0, Channels have ref_id = workspace_id
        $workspaces = WorkSpace::where('ref_id', 0)->orderBy('id', 'desc')->get();
        
        foreach ($workspaces as $ws) {
            $channels = WorkSpace::where('ref_id', $ws->id)->orderBy('id', 'desc')->get();
            $ws->channels = $channels;
        }

        return response()->json(['workspaces' => $workspaces]);
    }

    public function createWorkspace(Request $request)
    {
        $request->validate(['name' => 'required|string']);
        
        $workspace = WorkSpace::create([
            'name' => $request->name,
            'ref_id' => 0,
        ]);
        
        return response()->json(['message' => 'Workspace created successfully', 'workspace' => $workspace]);
    }

    public function createChannel(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'workspace_id' => 'required|integer'
        ]);
        
        $channel = WorkSpace::create([
            'name' => $request->name,
            'ref_id' => $request->workspace_id,
        ]);
        
        return response()->json(['message' => 'Channel created successfully', 'channel' => $channel]);
    }

    // 6. Project Data Upload
    public function uploadProjectData(Request $request, $id)
    {
        $request->validate([
            'package' => 'required|string',
            'phone' => 'required|string',
            'mobile' => 'required|string',
            'files.*' => 'file|mimes:jpeg,png,jpg,pdf,doc,docx|max:10240'
        ]);
        
        // Handling file upload locally
        $uploadedFiles = [];
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('project_data', 'local');
                $uploadedFiles[] = $path;
            }
        }
        
        // Assuming we save this somewhere, for now just returning success
        // E.g. $proData = CreateProject::find($id); // update pro data
        
        return response()->json([
            'message' => 'Data uploaded successfully',
            'files' => $uploadedFiles
        ]);
    }
}
